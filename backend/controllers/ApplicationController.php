<?php

namespace app\controllers;

use Yii;
use app\services\EmailVerification;
use app\models\Application;
use app\models\Notification;
use app\services\NotificationService;
use app\models\Post;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\VerbFilter;
use yii\rest\Controller;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

class ApplicationController extends Controller
{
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
                'create' => ['POST'],
                'index' => ['GET'],
                'update' => ['PATCH'],
            ],
        ];
        return $behaviors;
    }

    public function actionCreate($id)
    {
        $post = $this->findPost($id);
        $user = Yii::$app->user->getIdentity();
        EmailVerification::requireVerified($user);

        $application = new Application();
        $application->post_id = $post->id;
        $application->user_id = $user->id;
        $application->status = 'pending';

        $body = Yii::$app->request->getBodyParams();
        $application->message = is_array($body) && isset($body['message']) ? $body['message'] : null;

        if ((int)$post->owner_id === (int)$user->id) {
            $application->addError('post_id', 'สมัครโพสต์ของตัวเองไม่ได้');
            return $application;
        }
        if ($post->status !== 'open' || $post->deadline < date('Y-m-d')) {
            $application->addError('post_id', 'โพสต์นี้ปิดรับสมัครแล้ว');
            return $application;
        }
        if (Application::find()->where(['post_id' => $post->id, 'user_id' => $user->id])->exists()) {
            throw new ConflictHttpException('You already applied to this post.');
        }
        if (!$application->validate()) {
            return $application;
        }

        $application->save(false);
        NotificationService::dispatch($application, Notification::TYPE_RECEIVED);
        Yii::$app->response->statusCode = 201;
        return $application->toApiArray(false);
    }

    public function actionIndex($id)
    {
        $post = $this->findPost($id);
        if ((int)$post->owner_id !== (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException('Only the post owner can view applications.');
        }

        return array_map(static function ($application) {
            return $application->toApiArray($application->status === 'accepted');
        }, Application::find()
            ->with('applicant.skills')
            ->where(['post_id' => $post->id])
            ->orderBy(['application.id' => SORT_ASC])
            ->all());
    }

    public function actionUpdate($id)
    {
        $application = Application::find()
            ->with(['post', 'applicant'])
            ->where(['id' => (int)$id])
            ->one();
        if ($application === null) {
            throw new NotFoundHttpException();
        }
        if ((int)$application->post->owner_id !== (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException('Only the post owner can update applications.');
        }

        $body = Yii::$app->request->getBodyParams();
        $status = is_array($body) && isset($body['status']) ? $body['status'] : null;
        if (!in_array($status, ['accepted', 'rejected'], true)) {
            $application->addError('status', 'status ต้องเป็น accepted หรือ rejected');
            return $application;
        }

        $autoRejected = [];
        $transaction = Yii::$app->db->beginTransaction();
        try {
            // Lock the post row so two accepts for the same post run one after the other.
            $post = Post::findForUpdate($application->post_id);
            $application->refresh();
            // The owner may change their mind about a rejection, but an acceptance is final:
            // both sides have already seen each other's LINE ID.
            $reconsider = $application->status === 'rejected' && $status === 'accepted';
            if ($application->status !== 'pending' && !$reconsider) {
                throw new ConflictHttpException('Application has already been processed.');
            }

            if ($status === 'accepted') {
                $accepted = $post->acceptedCount();
                if ($accepted >= (int)$post->slots) {
                    throw new ConflictHttpException('All slots for this post are already filled.');
                }
            }

            $application->status = $status;
            $application->save(false);

            if ($status === 'accepted' && $accepted + 1 >= (int)$post->slots) {
                $autoRejected = $post->closeAndRejectPending();
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        NotificationService::dispatch(
            $application,
            $status === 'accepted' ? Notification::TYPE_ACCEPTED : Notification::TYPE_REJECTED
        );
        foreach ($autoRejected as $other) {
            NotificationService::dispatch($other, Notification::TYPE_REJECTED);
        }

        return $application->toApiArray($status === 'accepted');
    }

    private function findPost($id)
    {
        $post = Post::find()->where(['id' => (int)$id])->one();
        if ($post === null) {
            throw new NotFoundHttpException();
        }
        return $post;
    }
}
