<?php

namespace app\models;

use Yii;
use yii\base\Model;

class ProfileForm extends Model
{
    use SkillIdsTrait;

    public $display_name;
    public $faculty;
    public $major;
    public $year;
    public $line_id;
    public $bio;
    public $skill_ids = [];
    /** Set by update() so the LINE ID check skips the user's own row. */
    public $userId;

    public function attributeLabels()
    {
        return [
            'display_name' => 'ชื่อที่แสดง',
            'faculty' => 'คณะ',
            'major' => 'สาขา',
            'year' => 'ชั้นปี',
            'line_id' => 'LINE ID',
            'skill_ids' => 'ทักษะ',
            'bio' => 'แนะนำตัว',
        ];
    }

    public function rules()
    {
        $trim = static fn($value) => is_string($value) ? trim($value) : $value;

        return [
            [['display_name', 'faculty', 'major', 'line_id'], 'filter', 'filter' => $trim],
            [['display_name', 'faculty', 'major', 'line_id', 'skill_ids'], 'required'],
            ['year', 'required', 'when' => fn() => $this->faculty !== User::OUTSIDER],
            ['display_name', 'string', 'max' => 100],
            ['faculty', 'in', 'range' => require Yii::getAlias('@app/config/faculties.php'), 'message' => 'เลือกคณะจากรายการ'],
            ['major', 'string', 'max' => 150],
            // 5 = ปี 5 ขึ้นไป
            ['year', 'integer', 'min' => 1, 'max' => 5, 'when' => fn() => $this->faculty !== User::OUTSIDER],
            ['line_id', 'string', 'max' => 50],
            ['line_id', 'unique', 'targetClass' => User::class, 'targetAttribute' => 'line_id',
                'filter' => fn($query) => $query->andWhere(['<>', 'id', (int)$this->userId]), 'message' => 'LINE ID นี้มีบัญชีอื่นใช้อยู่แล้ว'],
            ['bio', 'string', 'max' => 2000],
            ['skill_ids', 'validateSkills', 'skipOnEmpty' => false],
        ];
    }

    public function update(User $user)
    {
        $this->userId = $user->id;
        if (!$this->validate()) {
            return null;
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $user->display_name = $this->display_name;
            $user->faculty = $this->faculty;
            $user->major = $this->major;
            $user->year = $this->faculty === User::OUTSIDER ? null : (int)$this->year;
            $user->line_id = $this->line_id;
            $user->bio = $this->bio === '' ? null : $this->bio;

            if (!$user->save(false)) {
                throw new \RuntimeException('Could not update profile.');
            }

            Yii::$app->db->createCommand()->delete('user_skill', ['user_id' => $user->id])->execute();
            $rows = array_map(static fn($skillId) => [$user->id, $skillId], $this->skill_ids);
            Yii::$app->db->createCommand()
                ->batchInsert('user_skill', ['user_id', 'skill_id'], $rows)
                ->execute();

            $transaction->commit();
            return $user;
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }
}
