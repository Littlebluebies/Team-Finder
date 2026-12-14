<?php

namespace app\models;

use yii\base\Model;

class ResetPasswordForm extends Model
{
    public $email;
    public $code;
    public $password;

    public function attributeLabels()
    {
        return [
            'email' => 'อีเมล',
            'code' => 'รหัส',
            'password' => 'รหัสผ่านใหม่',
        ];
    }

    public function rules()
    {
        return [
            ['email', 'filter', 'filter' => static fn($value) => is_string($value) ? mb_strtolower(trim($value)) : $value],
            ['code', 'filter', 'filter' => static fn($value) => is_string($value) ? trim($value) : $value],
            [['email', 'code', 'password'], 'required'],
            ['email', 'email'],
            ['code', 'match', 'pattern' => '/^\d{6}$/', 'message' => 'รหัสต้องเป็นตัวเลข 6 หลัก'],
            // Same limits as RegisterForm.
            ['password', 'string', 'min' => 8, 'max' => 72],
        ];
    }
}
