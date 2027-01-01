<?php
require_once dirname(__DIR__) . '/videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/Login.php';
require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
require_once $global['systemRootPath'] . 'locale/function.php';
header('Content-Type: application/json');

function monitorRequeueError($code, $message)
{
    http_response_code($code);
    echo json_encode(['error' => true, 'msg' => $message]);
    exit;
}

if (!Login::isAdmin()) {
    _error_log('monitorRequeue: permission denied');
    monitorRequeueError(403, __('Permission denied', true));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    monitorRequeueError(405, __('Invalid request', true));
}
if (!isEncoderAdminCSRFTokenValid()) {
    _error_log('monitorRequeue: invalid or missing csrfToken');
    monitorRequeueError(403, __('Invalid token, reload the page', true));
}
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    monitorRequeueError(400, __('Invalid request', true));
}
session_write_close();

$db = $global['mysqli'];
try {
    if (!$db->begin_transaction()) {
        throw new RuntimeException('Could not start requeue transaction');
    }
    $table = Encoder::getTableName();
    $row = $db->query("SELECT id FROM {$table} WHERE id = {$id} FOR UPDATE");
    if (!$row) {
        throw new RuntimeException('Could not read queue item');
    }
    if (!$row->fetch_assoc()) {
        $db->rollback();
        monitorRequeueError(404, __('Queue Item not found', true));
    }
    $encoder = new Encoder($id);
    $job = [
        'status' => $encoder->getStatus(),
        'worker_ppid' => $encoder->getWorker_ppid(),
        'worker_pid' => $encoder->getWorker_pid(),
    ];
    if (EncoderMonitor::getGroup($job['status']) !== EncoderMonitor::GROUP_PROCESSING) {
        $db->rollback();
        monitorRequeueError(409, __('Only jobs in progress can be requeued.', true));
    }
    if (EncoderMonitor::isWorkerGone($job) !== true) {
        $db->rollback();
        monitorRequeueError(409, __('The worker of this job is still running.', true));
    }
    $encoder->setStatus(Encoder::STATUS_QUEUE, false);
    $encoder->setStatus_obs(__('Requeued by administrator', true), false);
    if (!$encoder->save() || !$db->commit()) {
        throw new RuntimeException('Could not requeue job ' . $id);
    }
    echo json_encode(['error' => false, 'id' => $id, 'status' => Encoder::STATUS_QUEUE]);
} catch (Throwable $error) {
    $db->rollback();
    _error_log('monitorRequeue: ' . $error->getMessage());
    monitorRequeueError(500, __('An error occurred', true));
}
