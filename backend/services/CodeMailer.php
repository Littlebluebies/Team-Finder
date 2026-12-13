<?php

namespace app\services;

use Yii;
use yii\web\HttpException;

/** Sends one plain-text email that carries a one-time code. */
class CodeMailer
{
    /**
     * In dry_run (dev) the code is written to runtime/logs/app.log instead.
     * @throws HttpException 503 when mail is not configured or the send fails
     */
    public static function send($to, $subject, $body, $logLine)
    {
        $config = Yii::$app->params['notifications'] ?? [];
        if (!empty($config['dry_run'])) {
            // Warning level so it reaches runtime/logs/app.log (targets keep error/warning only).
            Yii::warning('dry_run: ' . $logLine, 'email-code');
            return;
        }
        if (($config['mail']['dsn'] ?? '') === '') {
            // Yii has no 503 exception class of its own.
            throw new HttpException(503, 'Email sending is not configured.');
        }

        try {
            $sent = NotificationService::sendWithTimeout(Yii::$app->mailer->compose()
                ->setFrom([$config['mail']['from'] => $config['mail']['from_name']])
                ->setTo($to)
                ->setSubject($subject)
                ->setTextBody($body));
        } catch (\Throwable $exception) {
            Yii::error('Code email failed: ' . $exception->getMessage(), 'email-code');
            $sent = false;
        }
        if (!$sent) {
            throw new HttpException(503, 'Could not send the code. Try again later.');
        }
    }
}
