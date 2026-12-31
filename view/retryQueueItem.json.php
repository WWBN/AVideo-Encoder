<?php
require_once dirname(__DIR__) . '/videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/Login.php';
require_once $global['systemRootPath'] . 'objects/Encoder.php';
require_once $global['systemRootPath'] . 'locale/function.php';
header('Content-Type: application/json');

function retryQueueError($code, $message)
{
    http_response_code($code);
    echo json_encode(['error' => true, 'msg' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    retryQueueError(405, __('Invalid request', true));
}

$streamerId = intval(Login::getStreamerId());
$isAdmin = Login::isAdmin();
if ($streamerId <= 0 || (!$isAdmin && !Login::canUpload())
    || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    retryQueueError(403, __('Permission denied', true));
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    retryQueueError(400, __('Invalid request', true));
}
session_write_close();

$db = $global['mysqli'];
try {
    if (!$db->begin_transaction()) {
        throw new RuntimeException('Could not start retry transaction');
    }
    // Keep the job locked while checking eligibility and saving its new status.
    $table = Encoder::getTableName();
    $row = $db->query("SELECT id FROM {$table} WHERE id = {$id} FOR UPDATE");
    if (!$row) {
        throw new RuntimeException('Could not read queue item');
    }
    if (!$row->fetch_assoc()) {
        $db->rollback();
        retryQueueError(404, __('Queue Item not found', true));
    }
    $encoder = new Encoder($id);
    if (!$isAdmin && $streamerId !== intval($encoder->getStreamers_id())) {
        $db->rollback();
        retryQueueError(403, __('Permission denied', true));
    }
    if ($encoder->getStatus() !== Encoder::STATUS_ERROR) {
        $db->rollback();
        retryQueueError(409, __('Only failed jobs can be retried.', true));
    }
    $encoder->setStatus(Encoder::STATUS_QUEUE, false);
    $encoder->setStatus_obs(__('Requeued by user', true), false);
    if (!$encoder->save() || !$db->commit()) {
        throw new RuntimeException('Could not requeue job');
    }
    echo json_encode(['error' => false, 'id' => $id, 'status' => Encoder::STATUS_QUEUE]);
} catch (Throwable $error) {
    $db->rollback();
    retryQueueError(500, __('An error occurred', true));
}
