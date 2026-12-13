<?php

// Feed serialization must not run one query per post (N+1). Needs the DB, not the API server.

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
new yii\console\Application(require dirname(__DIR__) . '/config/console.php');

require __DIR__ . '/helpers.php';

use app\models\Post;

// Own fixtures, so the test also works on an empty database.
$db = Yii::$app->db;
$db->createCommand()->insert('user', [
    'email' => 'feedq-' . bin2hex(random_bytes(8)) . '@example.com',
    'password_hash' => 'x', 'display_name' => 'Feed Query', 'faculty' => 'คณะเทคโนโลยีสื่อสารมวลชน',
    'major' => 'Test', 'year' => 2, 'line_id' => 'feedq.' . bin2hex(random_bytes(6)),
])->execute();
$userId = (int)$db->getLastInsertID();
$postIds = [];
try {
    foreach ([1, 2, 3] as $i) {
        $db->createCommand()->insert('post', [
            'owner_id' => $userId, 'title' => "feed query {$i}", 'description' => 'x',
            'category' => 'course', 'slots' => 2, 'deadline' => futureDate(),
        ])->execute();
        $postId = (int)$db->getLastInsertID();
        $postIds[] = $postId;
        $db->createCommand()->batchInsert('post_skill', ['post_id', 'skill_id'], [[$postId, 1], [$postId, 2]])->execute();
    }

    $posts = Post::find()
        ->with(['owner', 'skills', 'acceptedApplications'])
        ->where(['id' => $postIds])
        ->all();
    check(count($posts) === 3, 'Fixture posts not found');

    [$before] = Yii::getLogger()->getDbProfiling();
    check($before > 0, 'DB profiling recorded nothing; cannot count queries');
    foreach ($posts as $post) {
        $post->toApiArray();
    }
    [$after] = Yii::getLogger()->getDbProfiling();

    check($after - $before === 0, sprintf('Serializing %d posts ran %d extra queries', count($posts), $after - $before));
    printf("Feed queries smoke test passed (%d posts, 0 extra queries)\n", count($posts));
} finally {
    $db->createCommand()->delete('post', ['id' => $postIds])->execute();
    $db->createCommand()->delete('user', ['id' => $userId])->execute();
}
