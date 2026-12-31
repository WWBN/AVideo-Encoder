<?php
require_once dirname(__DIR__) . '/videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/Login.php';
require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
require_once $global['systemRootPath'] . 'locale/function.php';
header('Content-Type: application/json');

if (!Login::isAdmin()) {
    http_response_code(403);
    _error_log('monitorRetryFailed: permission denied');
    echo json_encode(['error' => true, 'msg' => __('Permission denied')]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => true, 'msg' => __('Invalid request')]);
    exit;
}
if (!isEncoderAdminCSRFTokenValid()) {
    http_response_code(403);
    _error_log('monitorRetryFailed: invalid or missing csrfToken');
    echo json_encode(['error' => true, 'msg' => __('Invalid token, reload the page')]);
    exit;
}
session_write_close();
try {
    $cfg = EncoderMonitor::getConfig();
    $days = max(1, intval($cfg['retentionDays']));
    $table = Encoder::getTableName();
    $db = $global['mysqli'];
    $requeued = 0;
    // The admin dashboard watches every Streamer within the configured retention period.
    $where = "status = '" . Encoder::STATUS_ERROR . "' AND modified > NOW() - INTERVAL {$days} DAY";
    $jobs = $db->query("SELECT id FROM {$table} WHERE {$where} ORDER BY id");
    if (!$jobs) {
        throw new RuntimeException('Could not read failed jobs');
    }
    while ($job = $jobs->fetch_assoc()) {
        $id = intval($job['id']);
        if (!$db->begin_transaction()) {
            throw new RuntimeException('Could not start retry transaction');
        }
        try {
            // Hold the row through save so concurrent retries cannot overwrite a changed job.
            $current = $db->query("SELECT id FROM {$table} WHERE id = {$id} AND {$where} FOR UPDATE");
            if (!$current) {
                throw new RuntimeException('Could not check failed job');
            }
            if (!$current->fetch_assoc()) {
                $db->rollback();
                continue;
            }
            $encoder = new Encoder($id);
            if ($encoder->getStatus() !== Encoder::STATUS_ERROR) {
                $db->rollback();
                continue;
            }
            $attempt = intval($encoder->getRetry_count()) + 1;
            $encoder->setStatus(Encoder::STATUS_QUEUE, false);
            $encoder->setStatus_obs(__('Requeued by administrator', true), false);
            $encoder->setRetry_count($attempt);
            if ($encoder->save() === false || !$db->commit()) {
                throw new RuntimeException('Could not requeue job ' . $id);
            }
            $requeued++;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }
    echo json_encode(['error' => false, 'requeued' => $requeued]);
} catch (Throwable $error) {
    _error_log('monitorRetryFailed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => true, 'msg' => __('An error occurred')]);
}
