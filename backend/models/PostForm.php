<?php

namespace app\models;

use Yii;
use yii\base\Model;

class PostForm extends Model
{
    use SkillIdsTrait;

    public $title;
    public $description;
    public $category;
    public $slots;
    public $deadline;
    public $skill_ids = [];
    /** @var Application[] set by update() when shrinking slots filled the post */
    public $autoRejected = [];

    public function attributeLabels()
    {
        return [
            'title' => 'ชื่อโพสต์',
            'description' => 'รายละเอียด',
            'category' => 'ประเภท',
            'slots' => 'จำนวนที่รับ',
            'deadline' => 'วันปิดรับ',
            'skill_ids' => 'ทักษะ',
        ];
    }

    public function rules()
    {
        return [
            [['title', 'description', 'category', 'slots', 'deadline', 'skill_ids'], 'required'],
            ['title', 'filter', 'filter' => static fn($value) => is_string($value) ? trim($value) : $value],
            ['title', 'string', 'min' => 1, 'max' => 200],
            ['description', 'string', 'min' => 1, 'max' => 5000],
            ['category', 'in', 'range' => ['course', 'contest', 'personal']],
            ['slots', 'integer', 'min' => 1, 'max' => 99],
            ['deadline', 'date', 'format' => 'php:Y-m-d'],
            // Y-m-d strings compare correctly as strings.
            ['deadline', 'compare', 'compareValue' => date('Y-m-d'), 'operator' => '>=', 'type' => 'string',
                'message' => 'วันปิดรับต้องไม่ย้อนหลัง'],
            ['skill_ids', 'validateSkills', 'skipOnEmpty' => false],
        ];
    }

    public function create(User $owner)
    {
        if (!$this->validate()) {
            return null;
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $post = new Post();
            $post->owner_id = $owner->id;
            $post->status = 'open';
            $this->fill($post);
            $this->insertSkills($post);

            $transaction->commit();
            return $post;
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    /** Replaces every field. Returns null with errors set, or the saved post. */
    public function update(Post $post)
    {
        if (!$this->validate()) {
            return null;
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $post = Post::findForUpdate($post->id);
            $accepted = $post->acceptedCount();
            if ((int)$this->slots < $accepted) {
                $this->addError('slots', "จำนวนที่รับต้องไม่น้อยกว่า {$accepted} คนที่ตอบรับไปแล้ว");
                $transaction->rollBack();
                return null;
            }

            $this->fill($post);
            Yii::$app->db->createCommand()->delete('post_skill', ['post_id' => $post->id])->execute();
            $this->insertSkills($post);
            if ($post->status === 'open' && $accepted >= (int)$post->slots) {
                $this->autoRejected = $post->closeAndRejectPending();
            }

            $transaction->commit();
            return $post;
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    private function fill(Post $post)
    {
        $post->title = $this->title;
        $post->description = $this->description;
        $post->category = $this->category;
        $post->slots = (int)$this->slots;
        $post->deadline = $this->deadline;
        if (!$post->save(false)) {
            throw new \RuntimeException('Could not save post.');
        }
    }

    private function insertSkills(Post $post)
    {
        $rows = array_map(static fn($skillId) => [$post->id, $skillId], $this->skill_ids);
        Yii::$app->db->createCommand()
            ->batchInsert('post_skill', ['post_id', 'skill_id'], $rows)
            ->execute();
    }
}
