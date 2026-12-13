<?php

// When the code email cannot go out, the API must answer 503 (not 500) and let the user retry at once.
// Runs in-process against the database; no server needed.

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
new yii\console\Application(require dirname(__DIR__) . '/config/console.php');

require __DIR__ . '/helpers.php';

use app\models\User;
use app\services\EmailVerification;
use yii\web\HttpException;

function expectStatus($status, callable $fn, $message) {
    try {
        $fn();
    } catch (HttpException $exception) {
        check($exception->statusCode === $status, "{$message}: got {$exception->statusCode}");
        return;
    }
    throw new RuntimeException("{$message}: no exception");
}

$user = new User();
$user->setAttributes([
    'email' => 'sendfail-' . bin2hex(random_bytes(8)) . '@example.com',
    'display_name' => 'Send Fail',
    'faculty' => 'คณะเทคโนโลยีสื่อสารมวลชน',
    'major' => 'Test',
    'year' => 2,
    'line_id' => 'sendfail.' . bin2hex(random_bytes(6)),
    'password_hash' => 'x',
], false);
$user->issueAccessToken();
$user->save(false);

try {
    $params = &Yii::$app->params['notifications'];
    $params['dry_run'] = false;

    // No mail DSN at all.
    $params['mail']['dsn'] = '';
    expectStatus(503, fn() => EmailVerification::sendCode($user), 'Missing DSN');

    // A transport that cannot connect (nothing listens on port 1).
    $params['mail']['dsn'] = 'smtp://127.0.0.1:1';
    Yii::$app->set('mailer', [
        'class' => yii\symfonymailer\Mailer::class,
        'transport' => ['dsn' => 'smtp://127.0.0.1:1'],
    ]);
    $user->email_code_sent_at = null;
    expectStatus(503, fn() => EmailVerification::sendCode($user), 'Failed send');
    $user->refresh();
    check($user->email_code_sent_at === null, 'Failed send kept the resend timer');

    echo "Email send failure smoke test passed\n";
} finally {
    $user->delete();
}
