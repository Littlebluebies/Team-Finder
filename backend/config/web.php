<?php

$notifications = require __DIR__ . '/notifications.php';

$mailer = [
    'class' => yii\symfonymailer\Mailer::class,
    'viewPath' => '@app/views/mail',
    'useFileTransport' => false,
];
if ($notifications['mail']['dsn'] !== '') {
    $mailer['transport'] = ['dsn' => $notifications['mail']['dsn']];
}

$logTargets = [
    // 4xx are the client's mistake (bad code, expired token): not worth an error line.
    ['class' => yii\log\FileTarget::class, 'levels' => ['error', 'warning'], 'except' => ['yii\web\HttpException:4*']],
];
if (getenv('LOG_TO_STDERR')) {
    // Docker/Railway only shows stdout/stderr, not runtime/logs/app.log.
    $logTargets[] = [
        'class' => yii\log\FileTarget::class,
        'levels' => ['error', 'warning'],
        'except' => ['yii\web\HttpException:4*'],
        'logFile' => '/proc/self/fd/2',
        'enableRotation' => false,
        'logVars' => [],
    ];
}

return [
    'id' => 'team-finder-api',
    // Validation messages in Thai: Yii's own translations plus messages/th/yii.php.
    'language' => 'th',
    // Without this the log component is never created and every Yii::error() is dropped.
    'bootstrap' => ['log'],
    'basePath' => dirname(__DIR__),
    'timeZone' => 'Asia/Bangkok',
    'components' => [
        'i18n' => [
            'translations' => [
                // messages/th/yii.php extends Yii's Thai file with friendlier wording.
                'yii' => ['class' => yii\i18n\PhpMessageSource::class, 'sourceLanguage' => 'en-US', 'basePath' => '@app/messages'],
            ],
        ],
        'request' => [
            'enableCsrfCookie' => false,
            'parsers' => [
                'application/json' => yii\web\JsonParser::class,
            ],
        ],
        'response' => [
            'format' => yii\web\Response::FORMAT_JSON,
        ],
        'user' => [
            'identityClass' => app\models\User::class,
            'enableSession' => false,
            'loginUrl' => null,
        ],
        'db' => require __DIR__ . '/db.php',
        'cache' => ['class' => yii\caching\FileCache::class],
        'mailer' => $mailer,
        'urlManager' => [
            'enablePrettyUrl' => true,
            'enableStrictParsing' => true,
            'showScriptName' => false,
            'rules' => [
                'POST api/auth/register' => 'auth/register',
                'POST api/auth/login' => 'auth/login',
                'POST api/auth/logout' => 'auth/logout',
                'POST api/auth/password/forgot' => 'auth/forgot-password',
                'POST api/auth/password/reset' => 'auth/reset-password',
                'GET api/skills' => 'skill/index',
                'GET api/faculties' => 'faculty/index',
                'POST api/posts' => 'post/create',
                'GET api/posts' => 'post/index',
                'GET api/posts/<id:\d+>' => 'post/view',
                'POST api/posts/<id:\d+>/applications' => 'application/create',
                'GET api/posts/<id:\d+>/applications' => 'application/index',
                'PATCH api/applications/<id:\d+>' => 'application/update',
                'PUT api/posts/<id:\d+>' => 'post/update',
                'PATCH api/posts/<id:\d+>' => 'post/status',
                'DELETE api/posts/<id:\d+>' => 'post/delete',
                'GET api/me' => 'me/view',
                'PUT api/me' => 'me/update',
                'GET api/me/posts' => 'me/posts',
                'GET api/me/applications' => 'me/applications',
                'POST api/me/email/code' => 'me/email-code',
                'POST api/me/email/verify' => 'me/verify-email',
                'GET api/notifications' => 'notification/index',
                'PATCH api/notifications' => 'notification/update',
                'GET api/me/line/authorize-url' => 'line/authorize-url',
                'POST api/me/line' => 'line/link',
                'DELETE api/me/line' => 'line/unlink',
            ],
        ],
        'log' => ['targets' => $logTargets],
    ],
    'params' => [
        'notifications' => $notifications,
        'rateLimit' => [
            'window' => 60,
            'auth' => 5,
            'default' => 120,
            'auth_routes' => ['auth/login', 'auth/register', 'auth/forgot-password', 'auth/reset-password', 'line/authorize-url', 'line/link'],
        ],
    ],
    'on beforeAction' => static function ($event) {
        \app\filters\RateLimiter::check($event->action->uniqueId);
    },
];
