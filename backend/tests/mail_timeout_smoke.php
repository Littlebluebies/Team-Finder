<?php

// A mail server that never answers must fail fast instead of hanging the API request.
// Runs without DB or API server.

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
new yii\console\Application(require dirname(__DIR__) . '/config/console.php');

require __DIR__ . '/helpers.php';

// 192.0.2.1 is TEST-NET-1 (RFC 5737): never routed, so the connect just waits.
Yii::$app->set('mailer', [
    'class' => yii\symfonymailer\Mailer::class,
    'transport' => ['dsn' => 'smtp://192.0.2.1:587'],
]);
$message = Yii::$app->mailer->compose()
    ->setFrom('no-reply@example.com')
    ->setTo('someone@example.com')
    ->setSubject('timeout smoke')
    ->setTextBody('x');

$before = ini_get('default_socket_timeout');
$start = microtime(true);
$failed = false;
try {
    // The mailer logs the transport error and returns false.
    $failed = !app\services\NotificationService::sendWithTimeout($message, 2);
} catch (\Throwable $exception) {
    $failed = true;
}
$elapsed = microtime(true) - $start;

check($failed, 'Sending to an unreachable SMTP server should fail');
check($elapsed < 6, sprintf('SMTP send took %.1fs; timeout not applied', $elapsed));
check(ini_get('default_socket_timeout') === $before, 'default_socket_timeout was not restored');

printf("Mail timeout smoke test passed (%.1fs)\n", $elapsed);
