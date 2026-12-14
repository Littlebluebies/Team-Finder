<?php

// Edit, reopen and delete a post against the running API. Needs dry_run => true.

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
new yii\console\Application(require dirname(__DIR__) . '/config/console.php');

require __DIR__ . '/helpers.php';

$baseUrl = getenv('API_URL') ?: 'http://localhost:8080/api';
if (!in_array(parse_url($baseUrl, PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    throw new RuntimeException('API smoke tests may target localhost only.');
}

$db = Yii::$app->db;
$userIds = [];
$postIds = [];

function makePost($baseUrl, $token, array $overrides = []) {
    global $postIds;
    [$status, $post] = request('POST', $baseUrl . '/posts', array_merge([
        'title' => 'จัดการโพสต์', 'description' => 'ทดสอบแก้ไข/ลบ', 'category' => 'course',
        'slots' => 2, 'deadline' => futureDate(), 'skill_ids' => [1],
    ], $overrides), $token);
    check($status === 201, 'Setup post did not return 201: ' . json_encode($post));
    $postIds[] = (int)$post['id'];
    return (int)$post['id'];
}

function apply($baseUrl, $postId, $token) {
    [$status, $application] = request('POST', $baseUrl . "/posts/{$postId}/applications", ['message' => 'ขอร่วมทีม'], $token);
    check($status === 201, 'Apply did not return 201: ' . json_encode($application));
    return (int)$application['id'];
}

function fields($errors) {
    return is_array($errors) ? array_column($errors, 'field') : [];
}

try {
    $owner = registerUser($baseUrl);
    $alice = registerUser($baseUrl);
    $bob = registerUser($baseUrl);
    $userIds = [$owner['user']['id'], $alice['user']['id'], $bob['user']['id']];
    [$ownerToken, $aliceToken, $bobToken] = [$owner['token'], $alice['token'], $bob['token']];

    $postId = makePost($baseUrl, $ownerToken);
    $edit = [
        'title' => 'แก้ชื่อแล้ว', 'description' => 'แก้รายละเอียด', 'category' => 'contest',
        'slots' => 3, 'deadline' => futureDate(40), 'skill_ids' => [2, 3],
    ];

    // PUT: auth, ownership, existence, validation.
    [$status] = request('PUT', $baseUrl . "/posts/{$postId}", $edit);
    check($status === 401, 'Edit without token did not return 401');
    [$status] = request('PUT', $baseUrl . "/posts/{$postId}", $edit, $aliceToken);
    check($status === 403, 'Non-owner edit did not return 403');
    [$status] = request('PUT', $baseUrl . '/posts/999999', $edit, $ownerToken);
    check($status === 404, 'Unknown post edit did not return 404');
    [$status, $errors] = request('PUT', $baseUrl . "/posts/{$postId}", array_merge($edit, ['title' => '', 'deadline' => '2000-01-01']), $ownerToken);
    check($status === 422 && in_array('title', fields($errors), true) && in_array('deadline', fields($errors), true), 'Bad edit did not return 422');

    [$status, $updated] = request('PUT', $baseUrl . "/posts/{$postId}", $edit, $ownerToken);
    check($status === 200, 'Edit did not return 200: ' . json_encode($updated));
    check($updated['title'] === 'แก้ชื่อแล้ว' && $updated['category'] === 'contest' && $updated['slots'] === 3, 'Edit did not save fields');
    check(array_column($updated['skills'], 'id') === [2, 3], 'Edit did not replace skills');

    // Slots cannot drop below the people already accepted.
    $aliceApp = apply($baseUrl, $postId, $aliceToken);
    $bobApp = apply($baseUrl, $postId, $bobToken);
    [$status] = request('PATCH', $baseUrl . "/applications/{$aliceApp}", ['status' => 'accepted'], $ownerToken);
    check($status === 200, 'Accept did not return 200');
    [$status, $errors] = request('PUT', $baseUrl . "/posts/{$postId}", array_merge($edit, ['slots' => 0]), $ownerToken);
    check($status === 422 && in_array('slots', fields($errors), true), 'Slots 0 did not return 422');

    // Shrinking slots to the accepted count fills the post: it closes and the waiting applicant is answered.
    [$status, $full] = request('PUT', $baseUrl . "/posts/{$postId}", array_merge($edit, ['slots' => 1]), $ownerToken);
    check($status === 200 && $full['status'] === 'closed', 'Filling slots by edit did not close the post');
    $bobStatus = $db->createCommand('SELECT status FROM application WHERE id = :id', [':id' => $bobApp])->queryScalar();
    check($bobStatus === 'rejected', 'Pending applicant was not rejected when the post filled');

    // Reopen: refused while full, allowed after raising slots, refused after the deadline.
    [$status] = request('PATCH', $baseUrl . "/posts/{$postId}", ['status' => 'open'], $ownerToken);
    check($status === 409, 'Reopening a full post did not return 409');
    [$status] = request('PUT', $baseUrl . "/posts/{$postId}", array_merge($edit, ['slots' => 2]), $ownerToken);
    check($status === 200, 'Raising slots did not return 200');
    [$status, $reopened] = request('PATCH', $baseUrl . "/posts/{$postId}", ['status' => 'open'], $ownerToken);
    check($status === 200 && $reopened['status'] === 'open', 'Reopen did not return open');
    [$status] = request('PATCH', $baseUrl . "/posts/{$postId}", ['status' => 'open'], $aliceToken);
    check($status === 403, 'Non-owner reopen did not return 403');
    [$status, $errors] = request('PATCH', $baseUrl . "/posts/{$postId}", ['status' => 'archived'], $ownerToken);
    check($status === 422 && in_array('status', fields($errors), true), 'Unknown status did not return 422');

    $db->createCommand()->update('post', ['status' => 'closed', 'deadline' => date('Y-m-d', time() - 86400)], ['id' => $postId])->execute();
    [$status, $errors] = request('PATCH', $baseUrl . "/posts/{$postId}", ['status' => 'open'], $ownerToken);
    check($status === 422 && in_array('deadline', fields($errors), true), 'Reopen after deadline did not return 422');

    // DELETE: refused once someone joined.
    [$status] = request('DELETE', $baseUrl . "/posts/{$postId}", null, $aliceToken);
    check($status === 403, 'Non-owner delete did not return 403');
    [$status] = request('DELETE', $baseUrl . "/posts/{$postId}", null, $ownerToken);
    check($status === 409, 'Deleting a post with an accepted member did not return 409');

    // DELETE: allowed with only pending/rejected applications; they go with the post.
    $loosePost = makePost($baseUrl, $ownerToken);
    $pendingApp = apply($baseUrl, $loosePost, $aliceToken);
    $rejectedApp = apply($baseUrl, $loosePost, $bobToken);
    request('PATCH', $baseUrl . "/applications/{$rejectedApp}", ['status' => 'rejected'], $ownerToken);
    [$status, $deleted] = request('DELETE', $baseUrl . "/posts/{$loosePost}", null, $ownerToken);
    check($status === 200 && $deleted['deleted'] === true, 'Delete did not return 200: ' . json_encode($deleted));
    [$status] = request('GET', $baseUrl . "/posts/{$loosePost}", null, $ownerToken);
    check($status === 404, 'Deleted post is still readable');
    $left = $db->createCommand('SELECT COUNT(*) FROM application WHERE id IN (:a, :b)', [':a' => $pendingApp, ':b' => $rejectedApp])->queryScalar();
    check((int)$left === 0, 'Applications of a deleted post were left behind');
    [$status] = request('DELETE', $baseUrl . "/posts/{$loosePost}", null, $ownerToken);
    check($status === 404, 'Deleting twice did not return 404');

    // A rejection can be reversed while there is room; an acceptance cannot.
    $againPost = makePost($baseUrl, $ownerToken, ['slots' => 1]);
    $aliceAgain = apply($baseUrl, $againPost, $aliceToken);
    $bobAgain = apply($baseUrl, $againPost, $bobToken);
    [$status] = request('PATCH', $baseUrl . "/applications/{$aliceAgain}", ['status' => 'rejected'], $ownerToken);
    check($status === 200, 'Reject did not return 200');
    [$status] = request('PATCH', $baseUrl . "/applications/{$aliceAgain}", ['status' => 'rejected'], $ownerToken);
    check($status === 409, 'Rejecting twice did not return 409');
    [$status, $flipped] = request('PATCH', $baseUrl . "/applications/{$aliceAgain}", ['status' => 'accepted'], $ownerToken);
    check($status === 200 && $flipped['status'] === 'accepted', 'Accepting a rejected application did not return 200');
    check(isset($flipped['applicant']['line_id']), 'Reconsidered acceptance did not reveal line_id');
    [$status] = request('PATCH', $baseUrl . "/applications/{$aliceAgain}", ['status' => 'rejected'], $ownerToken);
    check($status === 409, 'Rejecting an accepted application did not return 409');
    // The one slot is now taken, so bob was auto-rejected and cannot be taken back in.
    [$status] = request('PATCH', $baseUrl . "/applications/{$bobAgain}", ['status' => 'accepted'], $ownerToken);
    check($status === 409, 'Accepting a rejected application on a full post did not return 409');
    // Rejected applicants still cannot apply again.
    [$status] = request('POST', $baseUrl . "/posts/{$againPost}/applications", ['message' => 'ขออีกรอบ'], $bobToken);
    check($status === 409 || $status === 422, 'Rejected applicant could apply again');

    echo "Post manage smoke test passed\n";
} finally {
    if ($postIds !== []) {
        $db->createCommand()->delete('application', ['post_id' => $postIds])->execute();
        $db->createCommand()->delete('post', ['id' => $postIds])->execute();
    }
    if ($userIds !== []) {
        $db->createCommand()->delete('user', ['id' => $userIds])->execute();
    }
}
