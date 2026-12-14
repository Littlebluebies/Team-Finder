<?php

namespace app\models;

use yii\db\ActiveRecord;

class Post extends ActiveRecord
{
    public static function tableName()
    {
        return 'post';
    }

    public function getOwner()
    {
        return $this->hasOne(User::class, ['id' => 'owner_id']);
    }

    public function getSkills()
    {
        return $this->hasMany(Skill::class, ['id' => 'skill_id'])
            ->viaTable('post_skill', ['post_id' => 'id'])
            ->orderBy(['skill.id' => SORT_ASC]);
    }

    // Eager-loadable so feeds count per post without one COUNT query per post.
    public function getAcceptedApplications()
    {
        return $this->hasMany(Application::class, ['post_id' => 'id'])
            ->andOnCondition(['application.status' => 'accepted']);
    }

    public function getPendingApplications()
    {
        return $this->hasMany(Application::class, ['post_id' => 'id'])
            ->andOnCondition(['application.status' => 'pending']);
    }

    /** Locks the row until the transaction ends, so slot counts cannot change underneath. */
    public static function findForUpdate($id)
    {
        return static::findBySql('SELECT * FROM {{%post}} WHERE id = :id FOR UPDATE', [':id' => (int)$id])->one();
    }

    public function acceptedCount()
    {
        return (int)Application::find()->where(['post_id' => $this->id, 'status' => 'accepted'])->count();
    }

    /**
     * No one else can join, so answer everyone still waiting instead of leaving them pending.
     * Call inside a transaction; dispatch the rejected notifications after commit.
     * @return Application[] the applications that were rejected
     */
    public function closeAndRejectPending()
    {
        $this->status = 'closed';
        $this->save(false, ['status']);
        return $this->rejectPending();
    }

    /** @return Application[] */
    public function rejectPending()
    {
        $pending = Application::find()->where(['post_id' => $this->id, 'status' => 'pending'])->all();
        foreach ($pending as $application) {
            $application->status = 'rejected';
            $application->save(false, ['status']);
        }
        return $pending;
    }

    public function toApiArray($viewer = null, $includeApplication = false)
    {
        $viewerId = $viewer === null ? null : (int)$viewer->id;
        $isOwner = $viewerId !== null && (int)$this->owner_id === $viewerId;

        $application = null;
        if ($includeApplication && $viewerId !== null && !$isOwner) {
            $application = Application::find()
                ->where(['post_id' => $this->id, 'user_id' => $viewerId])
                ->one();
        }

        $owner = [
            'id' => (int)$this->owner->id,
            'display_name' => $this->owner->display_name,
        ];
        if ($application !== null && $application->status === 'accepted') {
            $owner['line_id'] = $this->owner->line_id;
        }

        $status = $this->status;
        if ($status === 'open' && $this->deadline < date('Y-m-d')) {
            $status = 'closed';
        }

        return [
            'id' => (int)$this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'slots' => (int)$this->slots,
            'accepted_count' => count($this->acceptedApplications),
            'deadline' => $this->deadline,
            'status' => $status,
            'created_at' => $this->created_at,
            'is_owner' => $isOwner,
            'viewer_application' => $application === null ? null : [
                'id' => (int)$application->id,
                'status' => $application->status,
            ],
            'owner' => $owner,
            'skills' => array_map(static function ($skill) {
                return ['id' => (int)$skill->id, 'name' => $skill->name];
            }, $this->skills),
        ];
    }
}
