<?php

namespace app\services;

use app\models\User;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\TooManyRequestsHttpException;

class EmailVerification
{
    public const CODE_TTL = 900;       // 15 minutes
    public const RESEND_AFTER = 60;    // seconds between sends
    public const MAX_ATTEMPTS = 5;     // wrong guesses per code

    /** Posting and applying reach other users, so they need a verified email. */
    public static function requireVerified(User $user)
    {
        if ($user->email_verified_at === null) {
            throw new ForbiddenHttpException('Verify your email before posting or applying.');
        }
    }

    public static function sendCode(User $user)
    {
        if ($user->email_verified_at !== null) {
            throw new ConflictHttpException('Email is already verified.');
        }
        if ($user->email_code_sent_at !== null && strtotime($user->email_code_sent_at) > time() - self::RESEND_AFTER) {
            throw new TooManyRequestsHttpException('Wait a minute before requesting another code.');
        }

        $code = sprintf('%06d', random_int(0, 999999));
        $user->email_code_hash = hash('sha256', $code);
        $user->email_code_expires_at = date('Y-m-d H:i:s', time() + self::CODE_TTL);
        $user->email_code_sent_at = date('Y-m-d H:i:s');
        $user->email_code_attempts = 0;
        $user->save(false, ['email_code_hash', 'email_code_expires_at', 'email_code_sent_at', 'email_code_attempts']);

        $config = Yii::$app->params['notifications'] ?? [];
        if (!empty($config['dry_run'])) {
            // Dev only: there is no mail server, so the code goes to runtime/logs/app.log.
            Yii::info("Email code for user {$user->id}: {$code}", 'email-verification');
            return;
        }
        if (($config['mail']['dsn'] ?? '') === '') {
            // Yii has no 503 exception class of its own.
            throw new HttpException(503, 'Email sending is not configured.');
        }

        try {
            $sent = NotificationService::sendWithTimeout(Yii::$app->mailer->compose()
                ->setFrom([$config['mail']['from'] => $config['mail']['from_name']])
                ->setTo($user->email)
                ->setSubject("รหัสยืนยันอีเมล Team Finder: {$code}")
                ->setTextBody("รหัสยืนยันอีเมลของคุณคือ {$code}\nรหัสใช้ได้ 15 นาที ถ้าคุณไม่ได้สมัคร Team Finder ไม่ต้องทำอะไร"));
        } catch (\Throwable $exception) {
            Yii::error('Email code send failed: ' . $exception->getMessage(), 'email-verification');
            $sent = false;
        }
        if (!$sent) {
            // Let the user retry right away instead of waiting out the resend timer.
            $user->email_code_sent_at = null;
            $user->save(false, ['email_code_sent_at']);
            throw new HttpException(503, 'Could not send the code. Try again later.');
        }
    }

    public static function verify(User $user, $code)
    {
        if ($user->email_verified_at !== null) {
            return;
        }
        if ($user->email_code_hash === null || strtotime($user->email_code_expires_at) < time()) {
            throw new BadRequestHttpException('The code has expired. Request a new one.');
        }
        if ((int)$user->email_code_attempts >= self::MAX_ATTEMPTS) {
            throw new BadRequestHttpException('Too many wrong codes. Request a new one.');
        }
        if (!is_string($code) || !hash_equals($user->email_code_hash, hash('sha256', trim($code)))) {
            $user->email_code_attempts = (int)$user->email_code_attempts + 1;
            $user->save(false, ['email_code_attempts']);
            throw new BadRequestHttpException('The code is incorrect.');
        }

        $user->email_verified_at = date('Y-m-d H:i:s');
        $user->email_code_hash = null;
        $user->email_code_expires_at = null;
        $user->email_code_attempts = 0;
        $user->save(false, ['email_verified_at', 'email_code_hash', 'email_code_expires_at', 'email_code_attempts']);
    }
}
