<?php

const QUEUE_NOTICE_BUSY_COUNT = 5;
const QUEUE_NOTICE_DELAY_MINUTES = 30;

// Aggregate waiting jobs in SQL. Only processing jobs need individual PID checks.
function queueNoticeSnapshot()
{
    global $global;
    $threshold = intval(EncoderMonitor::getConfig()['queueStalledMinutes']) ?: QUEUE_NOTICE_DELAY_MINUTES;
    $groups = [];
    foreach (EncoderMonitor::getMonitoredStatuses() as $status) {
        $groups[EncoderMonitor::getGroup($status)][] = $status;
    }
    // Both lists contain only Encoder status constants.
    $waitingIn = "'" . implode("','", $groups[EncoderMonitor::GROUP_WAITING]) . "'";
    $processingIn = "'" . implode("','", $groups[EncoderMonitor::GROUP_PROCESSING]) . "'";
    $table = Encoder::getTableName();
    $monitor = $global['tablesPrefix'] . 'encoder_queue_monitor';
    $rows = $global['mysqli']->query("SELECT COUNT(*) AS waiting,"
        . " TIMESTAMPDIFF(MINUTE, MIN(COALESCE(m.state_since, q.modified)), NOW()) AS minutes,"
        . " NULL AS status, NULL AS worker_pid, NULL AS worker_ppid FROM {$table} q"
        . " LEFT JOIN {$monitor} m ON m.encoder_queue_id = q.id AND m.state = 'waiting'"
        . " WHERE q.status IN ({$waitingIn})"
        . " UNION ALL SELECT NULL, TIMESTAMPDIFF(MINUTE, modified, NOW()), status, worker_pid, worker_ppid"
        . " FROM {$table} WHERE status IN ({$processingIn})");
    $waiting = $processing = $oldest = 0;
    $delayed = false;
    while ($job = $rows->fetch_assoc()) {
        if ($job['waiting'] !== null) {
            $waiting = intval($job['waiting']);
            $oldest = intval($job['minutes']);
            continue;
        }
        $processing++;
        if (!$delayed) {
            $gone = EncoderMonitor::isWorkerGone($job);
            // A live conversion can spend hours in one status.
            $delayed = $gone === true || ($gone === null && intval($job['minutes']) >= $threshold);
        }
    }
    $delayed = $delayed || ($waiting > 0 && $processing === 0 && $oldest >= $threshold);
    return [
        'state' => $delayed ? 'delayed' : ($waiting >= QUEUE_NOTICE_BUSY_COUNT ? 'busy' : 'normal'),
        'ahead' => $waiting + $processing,
        'waiting' => $waiting,
        'processing' => $processing,
    ];
}

$noticeMethod = $_SERVER['REQUEST_METHOD'] ?? '';
$noticeCode = 405;
$noticeResponse = ['error' => true];
if (in_array($noticeMethod, ['GET', 'HEAD'], true)) {
    $noticeCode = 403;
    ob_start();
    try {
        require_once dirname(__DIR__) . '/videos/configuration.php';
        require_once $global['systemRootPath'] . 'objects/Login.php';
        require_once $global['systemRootPath'] . 'objects/Streamer.php';
        require_once $global['systemRootPath'] . 'locale/function.php';
        $noticeAllowed = Login::canUpload();
        session_write_close();
        if ($noticeAllowed) {
            $noticeCode = 200;
            $noticeResponse = ['state' => 'normal', 'ahead' => 0, 'waiting' => 0, 'processing' => 0];
            require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
            $noticeResponse = queueNoticeSnapshot();
        }
    } catch (\Throwable $th) {
        // Keep the authenticated fallback quiet and never expose diagnostics.
    } finally {
        ob_end_clean();
    }
} else {
    header('Allow: GET, HEAD');
}

header('Content-Type: application/json');
header('Cache-Control: no-store');
http_response_code($noticeCode);
if ($noticeMethod !== 'HEAD') {
    echo json_encode($noticeResponse);
}
