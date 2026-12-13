<?php

// Forgot-password flow against the running API. Needs dry_run => true (codes are not mailed).

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
new yii\console\Application(require dirname(__DIR__) . '/config/console.php');

require __DIR__ . '/helpers.php';

use app\models\User;

$baseUrl = getenv('API_URL') ?: 'http://localhost:8080/api';
if (!in_array(parse_url($baseUrl, PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    throw new RuntimeException('API smoke tests may target localhost only.');
}
check(!empty(Yii::$app->params['notifications']['dry_run']), 'password_reset_smoke requires dry_run = true');

$db = Yii::$app->db;
$userIds = [];

function resetRow($db, $userId) {
    return $db->createCommand('SELECT * FROM user WHERE id = :id', [':id' => $userId])->queryOne();
}

try {
    $user = registerUser($baseUrl);
    $userId = (int)$user['user']['id'];
    $userIds[] = $userId;
    $email = $user['user']['email'];
    $db->createCommand()->update('user', ['email_verified_at' => null], ['id' => $userId])->execute();

    // 422: email is required and must look like one.
    [$status, $errors] = request('POST', $baseUrl . '/auth/password/forgot', ['email' => 'nope']);
    check($status === 422 && in_array('email', array_column($errors, 'field'), true), 'Bad email did not return 422');

    // 200 for an unknown email too, so the endpoint does not reveal who has an account.
    [$status, $unknown] = request('POST', $baseUrl . '/auth/password/forgot', ['email' => 'nobody-' . bin2hex(random_bytes(6)) . '@example.com']);
    check($status === 200 && $unknown['sent'] === true, 'Unknown email did not return 200');

    [$status, $sent] = request('POST', $baseUrl . '/auth/password/forgot', ['email' => strtoupper($email)]);
    check($status === 200 && $sent['sent'] === true && $sent['resend_after'] === 60, 'Known email did not return 200');
    $row = resetRow($db, $userId);
    check(strlen((string)$row['reset_code_hash']) === 64, 'Reset code hash not stored');

    // Asking again inside 60s looks the same but keeps the first code.
    [$status] = request('POST', $baseUrl . '/auth/password/forgot', ['email' => $email]);
    check($status === 200, 'Repeat request did not return 200');
    check(resetRow($db, $userId)['reset_code_hash'] === $row['reset_code_hash'], 'Repeat request inside 60s replaced the code');

    // Auth routes allow 5 calls a minute per IP; this file makes more than that.
    resetRateLimits();
    // Plant a known code to finish the flow.
    $db->createCommand()->update('user', ['reset_code_hash' => hash('sha256', '246810')], ['id' => $userId])->execute();
    $newPassword = 'brand-new-pass-1';

    [$status, $errors] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '246810', 'password' => 'short']);
    check($status === 422 && in_array('password', array_column($errors, 'field'), true), 'Short password did not return 422');
    [$status, $errors] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '12ab', 'password' => $newPassword]);
    check($status === 422 && in_array('code', array_column($errors, 'field'), true), 'Malformed code did not return 422');

    [$status] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '000000', 'password' => $newPassword]);
    check($status === 400, 'Wrong code did not return 400');
    check((int)resetRow($db, $userId)['reset_code_attempts'] === 1, 'Wrong code was not counted');

    [$status, $done] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '246810', 'password' => $newPassword]);
    check($status === 200 && $done['reset'] === true, 'Correct code did not reset: ' . json_encode($done));

    // Old sessions are signed out, the old password stops working, the new one works.
    [$status] = request('GET', $baseUrl . '/me', null, $user['token']);
    check($status === 401, 'Old token still works after reset');
    [$status] = request('POST', $baseUrl . '/auth/login', ['email' => $email, 'password' => 'correct-horse-123']);
    check($status === 401, 'Old password still works after reset');
    [$status, $login] = request('POST', $baseUrl . '/auth/login', ['email' => $email, 'password' => $newPassword]);
    check($status === 200, 'New password does not log in');
    check($login['user']['email_verified'] === true, 'Reset did not verify the email');

    // A used code cannot be replayed.
    [$status] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '246810', 'password' => 'another-pass-2']);
    check($status === 400, 'Used code was accepted again');

    resetRateLimits();
    // Expired and locked-out codes refuse even the right code.
    $db->createCommand()->update('user', [
        'reset_code_hash' => hash('sha256', '135790'),
        'reset_code_expires_at' => date('Y-m-d H:i:s', time() - 1),
        'reset_code_attempts' => 0,
    ], ['id' => $userId])->execute();
    [$status] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '135790', 'password' => 'another-pass-2']);
    check($status === 400, 'Expired code did not return 400');
    $db->createCommand()->update('user', [
        'reset_code_expires_at' => date('Y-m-d H:i:s', time() + 600),
        'reset_code_attempts' => 5,
    ], ['id' => $userId])->execute();
    [$status] = request('POST', $baseUrl . '/auth/password/reset', ['email' => $email, 'code' => '135790', 'password' => 'another-pass-2']);
    check($status === 400, 'Code after 5 wrong guesses did not return 400');

    // Unknown email gets the same 400 as a wrong code.
    [$status] = request('POST', $baseUrl . '/auth/password/reset', ['email' => 'nobody@example.com', 'code' => '135790', 'password' => 'another-pass-2']);
    check($status === 400, 'Unknown email reset did not return 400');

    echo "Password reset smoke test passed\n";
} finally {
    foreach ($userIds as $userId) {
        User::findOne($userId)?->delete();
    }
}
