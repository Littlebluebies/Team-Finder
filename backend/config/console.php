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

return [
    'id' => 'team-finder-console',
    // Validation messages in Thai: Yii's own translations plus messages/th/yii.php.
    'language' => 'th',
    // Without this the log component is never created and every Yii::error() is dropped.
    'bootstrap' => ['log'],
    'basePath' => dirname(__DIR__),
    'timeZone' => 'Asia/Bangkok',
    'controllerNamespace' => 'app\commands',
    'components' => [
        'i18n' => [
            'translations' => [
                // messages/th/yii.php extends Yii's Thai file with friendlier wording.
                'yii' => ['class' => yii\i18n\PhpMessageSource::class, 'sourceLanguage' => 'en-US', 'basePath' => '@app/messages'],
            ],
        ],
        'db' => require __DIR__ . '/db.php',
        'cache' => ['class' => yii\caching\FileCache::class],
        'mailer' => $mailer,
        'log' => [
            'targets' => [
                ['class' => yii\log\FileTarget::class, 'levels' => ['error', 'warning']],
            ],
        ],
    ],
    'params' => [
        'notifications' => $notifications,
    ],
];
