<?php

namespace app\models;

use Yii;
use yii\base\Model;

class RegisterForm extends Model
{
    use SkillIdsTrait;

    public $email;
    public $password;
    public $display_name;
    public $faculty;
    public $major;
    public $year;
    public $line_id;
    public $skill_ids = [];

    public function attributeLabels()
    {
        return [
            'email' => 'อีเมล',
            'password' => 'รหัสผ่าน',
            'display_name' => 'ชื่อที่แสดง',
            'faculty' => 'คณะ',
            'major' => 'สาขา',
            'year' => 'ชั้นปี',
            'line_id' => 'LINE ID',
            'skill_ids' => 'ทักษะ',
        ];
    }

    public function rules()
    {
        $trim = static fn($value) => is_string($value) ? trim($value) : $value;

        return [
            ['email', 'filter', 'filter' => static fn($value) => is_string($value) ? mb_strtolower(trim($value)) : $value],
            [['display_name', 'faculty', 'major', 'line_id'], 'filter', 'filter' => $trim],
            [[
                'email', 'password', 'display_name', 'faculty', 'major',
                'line_id', 'skill_ids',
            ], 'required'],
            ['year', 'required', 'when' => fn() => $this->faculty !== User::OUTSIDER],
            ['email', 'email'],
            ['email', 'string', 'max' => 190],
            ['email', 'unique', 'targetClass' => User::class, 'targetAttribute' => 'email'],
            ['password', 'string', 'min' => 8, 'max' => 72],
            ['display_name', 'string', 'max' => 100],
            ['faculty', 'in', 'range' => require Yii::getAlias('@app/config/faculties.php'), 'message' => 'เลือกคณะจากรายการ'],
            ['major', 'string', 'max' => 150],
            // 5 = ปี 5 ขึ้นไป
            ['year', 'integer', 'min' => 1, 'max' => 5, 'when' => fn() => $this->faculty !== User::OUTSIDER],
            ['line_id', 'string', 'max' => 50],
            ['line_id', 'unique', 'targetClass' => User::class, 'targetAttribute' => 'line_id', 'message' => 'LINE ID นี้มีบัญชีอื่นใช้อยู่แล้ว'],
            ['skill_ids', 'validateSkills', 'skipOnEmpty' => false],
        ];
    }

    public function register()
    {
        if (!$this->validate()) {
            return null;
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $user = new User();
            $user->email = $this->email;
            $user->display_name = $this->display_name;
            $user->faculty = $this->faculty;
            $user->major = $this->major;
            $user->year = $this->faculty === User::OUTSIDER ? null : (int)$this->year;
            $user->line_id = $this->line_id;
            $user->password_hash = Yii::$app->security->generatePasswordHash($this->password);
            $token = $user->issueAccessToken();

            if (!$user->save(false)) {
                throw new \RuntimeException('Could not create user.');
            }

            $rows = array_map(static fn($skillId) => [$user->id, $skillId], $this->skill_ids);
            Yii::$app->db->createCommand()
                ->batchInsert('user_skill', ['user_id', 'skill_id'], $rows)
                ->execute();

            $transaction->commit();
            return ['token' => $token, 'user' => $user->toAuthArray()];
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }
}
