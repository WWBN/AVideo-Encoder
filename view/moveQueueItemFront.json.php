<?php
require_once dirname(__DIR__) . '/videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/Login.php';
require_once $global['systemRootPath'] . 'objects/Encoder.php';
require_once $global['systemRootPath'] . 'locale/function.php';
header('Content-Type: application/json');

function moveQueueFrontError($code, $message)
{
    http_response_code($code);
    echo json_encode(['error' => true, 'msg' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    moveQueueFrontError(405, __('Invalid request', true));
}

$streamerId = intval(Login::getStreamerId());
$isAdmin = Login::isAdmin();
if ($streamerId <= 0 || (!$isAdmin && !Login::canUpload())
    || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'
    || !isEncoderAdminCSRFTokenValid()) {
    moveQueueFrontError(403, __('Permission denied', true));
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    moveQueueFrontError(400, __('Invalid request', true));
}
session_write_close();

$db = $global['mysqli'];
try {
    if (!$db->begin_transaction()) {
        throw new RuntimeException('Could not start queue transaction');
    }
    // Lock competing moves in the same order before reading the queue ranking.
    $table = Encoder::getTableName();
    $scope = $isAdmin ? '' : ' AND streamers_id = ' . $streamerId;
    $status = Encoder::STATUS_QUEUE;
    $rows = $db->query("SELECT id FROM {$table} WHERE id = {$id} OR (status = '{$status}'{$scope}) ORDER BY id FOR UPDATE");
    if (!$rows) {
        throw new RuntimeException('Could not lock queue');
    }
    $found = false;
    while ($row = $rows->fetch_assoc()) {
        if ((int) $row['id'] === $id) {
            $found = true;
        }
    }
    if (!$found) {
        $db->rollback();
        moveQueueFrontError(404, __('Queue Item not found', true));
    }
    $encoder = new Encoder($id);
    if (!$isAdmin && $streamerId !== intval($encoder->getStreamers_id())) {
        $db->rollback();
        moveQueueFrontError(403, __('Permission denied', true));
    }
    if ($encoder->getStatus() !== Encoder::STATUS_QUEUE) {
        $db->rollback();
        moveQueueFrontError(409, __('This video is no longer waiting in the queue.', true));
    }

    $first = null;
    $priority = null;
    foreach (Encoder::getAllQueue() as $job) {
        if ($job['status'] !== Encoder::STATUS_QUEUE) {
            continue;
        }
        $jobId = (int) $job['id'];
        $rank = [(int) ($job['priority'] ?? $job['streamer_priority'] ?? 0), $jobId];
        if ($jobId === $id) {
            $priority = $rank[0];
        }
        if ($first === null || $rank < $first) {
            $first = $rank;
        }
    }
    if ($priority === null) {
        $db->rollback();
        moveQueueFrontError(409, __('This video is no longer waiting in the queue.', true));
    }
    $already = $first[1] === $id;
    if (!$already && $first[0] <= 0) {
        $db->rollback();
        moveQueueFrontError(409, __('This video cannot be moved further ahead.', true));
    }
    if (!$already) {
        $priority = $first[0] - 1;
        $encoder->setPriority($priority);
        if (!$encoder->save()) {
            throw new RuntimeException('Could not save queue priority');
        }
    }
    if (!$db->commit()) {
        throw new RuntimeException('Could not commit queue priority');
    }
    echo json_encode(['error' => false, 'id' => $id, 'priority' => $priority, 'already' => $already]);
} catch (Throwable $error) {
    $db->rollback();
    moveQueueFrontError(500, __('An error occurred', true));
}
