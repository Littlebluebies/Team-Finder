<?php

namespace app\controllers;

use Yii;
use app\services\EmailVerification;
use app\models\Post;
use app\models\Application;
use app\models\Notification;
use app\models\PostForm;
use app\services\NotificationService;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\VerbFilter;
use yii\rest\Controller;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

class PostController extends Controller
{
    public const PAGE_SIZE = 20;

    public $enableCsrfValidation = false;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['authenticator'] = [
            'class' => HttpBearerAuth::class,
        ];
        $behaviors['verbs'] = [
            'class' => VerbFilter::class,
            'actions' => [
                'index' => ['GET'],
                'view' => ['GET'],
                'create' => ['POST'],
                'update' => ['PUT'],
                'status' => ['PATCH'],
                'delete' => ['DELETE'],
            ],
        ];
        return $behaviors;
    }

    public function actionIndex()
    {
        $request = Yii::$app->request;
        $query = Post::find()->with(['owner', 'skills', 'acceptedApplications']);

        $category = (string)$request->getQueryParam('category', '');
        if (in_array($category, ['course', 'contest', 'personal'], true)) {
            $query->andWhere(['post.category' => $category]);
        }

        $keyword = trim((string)$request->getQueryParam('q', ''));
        if ($keyword !== '') {
            $query->andWhere(['or',
                ['like', 'post.title', $keyword],
                ['like', 'post.description', $keyword],
            ]);
        }

        $skillIds = $this->querySkillIds();
        if ($skillIds !== []) {
            $query->innerJoin('post_skill ps', 'ps.post_id = post.id')
                ->andWhere(['ps.skill_id' => $skillIds])
                ->distinct();
        }

        if ($request->getQueryParam('include_closed') !== '1') {
            $query->andWhere(['post.status' => 'open'])
                ->andWhere(['>=', 'post.deadline', date('Y-m-d')]);
        }

        $viewer = Yii::$app->user->getIdentity();
        // ponytail: offset paging; switch to keyset (id < last seen id) if the feed reaches thousands of posts.
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $posts = $query->orderBy(['post.id' => SORT_DESC])
            ->limit(self::PAGE_SIZE)
            ->offset(($page - 1) * self::PAGE_SIZE)
            ->all();

        return array_map(static function ($post) use ($viewer) {
            return $post->toApiArray($viewer);
        }, $posts);
    }

    private function querySkillIds()
    {
        $ids = [];
        $param = Yii::$app->request->getQueryParam('skill');
        if (is_array($param)) {
            $ids = $param;
        } elseif (is_string($param) && $param !== '') {
            $ids = explode(',', $param);
        }

        // ponytail: support repeated ?skill=1&skill=2 which PHP collapses to the last value.
        preg_match_all('/(?:^|&)skill(?:\[\])?=([^&]*)/', Yii::$app->request->getQueryString(), $matches);
        foreach ($matches[1] as $value) {
            $ids[] = urldecode($value);
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn($id) => $id > 0
        )));
    }

    public function actionView($id)
    {
        $post = Post::find()
            ->with(['owner', 'skills'])
            ->where(['post.id' => (int)$id])
            ->one();
        if ($post === null) {
            throw new NotFoundHttpException();
        }
        return $post->toApiArray(Yii::$app->user->getIdentity(), true);
    }

    public function actionCreate()
    {
        $form = new PostForm();
        $form->load(Yii::$app->request->getBodyParams(), '');
        EmailVerification::requireVerified(Yii::$app->user->getIdentity());
        $post = $form->create(Yii::$app->user->getIdentity());
        if ($post === null) {
            return $form;
        }

        Yii::$app->response->statusCode = 201;
        return $post->toApiArray(Yii::$app->user->getIdentity());
    }

    public function actionUpdate($id)
    {
        $post = $this->findOwnPost($id);
        $form = new PostForm();
        $form->load(Yii::$app->request->getBodyParams(), '');
        if ($form->update($post) === null) {
            return $form;
        }

        $this->notifyRejected($form->autoRejected);
        return $this->reload($post);
    }

    /** `{"status": "closed"}` stops new applications; `{"status": "open"}` takes them again. */
    public function actionStatus($id)
    {
        $post = $this->findOwnPost($id);
        $body = Yii::$app->request->getBodyParams();
        $status = is_array($body) && isset($body['status']) ? $body['status'] : null;
        if (!in_array($status, ['open', 'closed'], true)) {
            $post->addError('status', 'Status must be open or closed.');
            return $post;
        }

        if ($status === 'open') {
            $transaction = Yii::$app->db->beginTransaction();
            $post = Post::findForUpdate($post->id);
            if ($post->acceptedCount() >= (int)$post->slots) {
                $transaction->rollBack();
                throw new ConflictHttpException('This post is full. Raise the number of people first.');
            }
            if ($post->deadline < date('Y-m-d')) {
                $transaction->rollBack();
                $post->addError('deadline', 'The deadline has passed. Edit the post to set a new one first.');
                return $post;
            }
            $post->status = 'open';
            $post->save(false, ['status']);
            $transaction->commit();
        } else {
            $post->status = 'closed';
            $post->save(false, ['status']);
        }
        return $this->reload($post);
    }

    /** Only while nobody has been accepted: once a team formed, close the post instead. */
    public function actionDelete($id)
    {
        $post = $this->findOwnPost($id);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $post = Post::findForUpdate($post->id);
            if ($post->acceptedCount() > 0) {
                throw new ConflictHttpException('People have already joined this post. Close it instead of deleting.');
            }
            $rejected = $post->rejectPending();
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        // Tell waiting applicants (email/LINE go out now) before their rows disappear with the post.
        $this->notifyRejected($rejected);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            // application -> post is ON DELETE RESTRICT; notifications go with their applications.
            Application::deleteAll(['post_id' => $post->id]);
            $post->delete();
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
        return ['deleted' => true];
    }

    private function findOwnPost($id)
    {
        $post = Post::findOne((int)$id);
        if ($post === null) {
            throw new NotFoundHttpException();
        }
        if ((int)$post->owner_id !== (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException('Only the post owner can change this post.');
        }
        return $post;
    }

    private function reload(Post $post)
    {
        return Post::find()->with(['owner', 'skills', 'acceptedApplications'])
            ->where(['id' => $post->id])->one()
            ->toApiArray(Yii::$app->user->getIdentity());
    }

    private function notifyRejected(array $applications)
    {
        foreach ($applications as $application) {
            NotificationService::dispatch($application, Notification::TYPE_REJECTED);
        }
    }
}
