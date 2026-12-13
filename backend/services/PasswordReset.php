<?php

namespace app\services;

use app\models\User;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\HttpException;

/**
 * Forgot-password by a 6-digit email code. Same rules as EmailVerification.
 * Requests for unknown emails look exactly like real ones, so the endpoint
 * cannot be used to find out who has an account.
 */
class PasswordReset
{
    public static function sendCode($email)
    {
        $user = User::findByEmail($email);
        if ($user === null) {
            return;
        }
        // Inside the resend window: answer as if sent, keep the code already mailed.
        if ($user->reset_code_sent_at !== null
            && strtotime($user->reset_code_sent_at) > time() - EmailVerification::RESEND_AFTER) {
            return;
        }

        $code = sprintf('%06d', random_int(0, 999999));
        $user->reset_code_hash = hash('sha256', $code);
        $user->reset_code_expires_at = date('Y-m-d H:i:s', time() + EmailVerification::CODE_TTL);
        $user->reset_code_sent_at = date('Y-m-d H:i:s');
        $user->reset_code_attempts = 0;
        $user->save(false, ['reset_code_hash', 'reset_code_expires_at', 'reset_code_sent_at', 'reset_code_attempts']);

        try {
            CodeMailer::send(
                $user->email,
                "รหัสตั้งรหัสผ่านใหม่ Team Finder: {$code}",
                "รหัสสำหรับตั้งรหัสผ่านใหม่ของคุณคือ {$code}\nรหัสใช้ได้ 15 นาที ถ้าคุณไม่ได้ขอเปลี่ยนรหัสผ่าน ไม่ต้องทำอะไร รหัสผ่านเดิมยังใช้ได้",
                "Reset code for user {$user->id}: {$code}"
            );
        } catch (HttpException $exception) {
            $user->reset_code_sent_at = null;
            $user->save(false, ['reset_code_sent_at']);
            throw $exception;
        }
    }

    /** Sets the new password, signs out every session and marks the email verified. */
    public static function reset($email, $code, $password)
    {
        $invalid = 'The code is incorrect or has expired. Request a new one.';
        $user = User::findByEmail($email);
        if ($user === null
            || $user->reset_code_hash === null
            || strtotime($user->reset_code_expires_at) < time()
            || (int)$user->reset_code_attempts >= EmailVerification::MAX_ATTEMPTS) {
            throw new BadRequestHttpException($invalid);
        }
        if (!hash_equals($user->reset_code_hash, hash('sha256', $code))) {
            $user->reset_code_attempts = (int)$user->reset_code_attempts + 1;
            $user->save(false, ['reset_code_attempts']);
            throw new BadRequestHttpException($invalid);
        }

        $user->password_hash = Yii::$app->security->generatePasswordHash($password);
        $user->access_token_hash = null;
        $user->access_token_expires_at = null;
        // The code reached this inbox, which is what email verification proves.
        $user->email_verified_at = $user->email_verified_at ?? date('Y-m-d H:i:s');
        $user->reset_code_hash = null;
        $user->reset_code_expires_at = null;
        $user->reset_code_attempts = 0;
        $user->save(false, [
            'password_hash', 'access_token_hash', 'access_token_expires_at', 'email_verified_at',
            'reset_code_hash', 'reset_code_expires_at', 'reset_code_attempts',
        ]);
    }
}
