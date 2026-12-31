<?php
header('Content-Type: application/json');
require_once dirname(__FILE__) . '/../videos/configuration.php';
require_once '../objects/Encoder.php';
require_once '../objects/Login.php';
require_once '../objects/Streamer.php';
require_once '../objects/LocalEncoderPromotion.php';

// Check if this is a cross-domain API request with credentials
$isAPIRequest = !empty($_REQUEST['user']) && !empty($_REQUEST['pass']) && !empty($_REQUEST['siteURL']);

if ($isAPIRequest) {
    // Use API authentication for cross-domain requests
    require_once __DIR__ . '/../API/API.php';
    $object = API::checkCredentials();
    if (!empty($object->msg) && $object->error) {
        http_response_code(403);
        echo json_encode(['error' => true, 'msg' => $object->msg]);
        exit;
    }
} else {
    // Use SESSION authentication for same-domain requests
    if (!Login::canUpload()) {
        http_response_code(403);
        echo json_encode(['error' => true, 'msg' => 'Permission denied']);
        exit;
    }
}

require_once $global['systemRootPath'] . 'locale/function.php';
$config = new Configuration();

//$r = Encoder::sendFile("{$global['systemRootPath']}videos/1_tmpFile.mp4", 1, "mp4");var_dump($r);return;
$obj = new stdClass();
$obj->queue_size = 0;
$obj->concurrent = 1;
$obj->is_encoding = false;
$obj->is_downloading = false;
$obj->queue_list = array();
$obj->msg = "";
$obj->encoding = new stdClass();
$obj->cmd = "";
$obj->encoding_status = array();
$obj->download_status = array();
$obj->version = $config->getVersion();
//$obj->logfile = $global['logfile'];

if (!empty($global['concurrent'])) {
    $obj->concurrent = $global['concurrent'];
}
$obj->encoding = Encoder::areEncoding();
$obj->downloaded = Encoder::areDownloaded();
$obj->downloading = Encoder::areDownloading();
$obj->transferring = Encoder::areTransferring();
//$obj->transferring = Encoder::isTransferring();
$obj->queue_list = Encoder::getAllQueue();
foreach ($obj->queue_list as &$queueItem) {
    $jobVars = $queueItem['return_vars'];
    $queueItem['recovery_message'] = !empty($jobVars->recovery->code) && empty($jobVars->recovery->legacy)
        ? Encoder::getRecoveryMessage($jobVars->recovery->code, $jobVars->videos_id ?? 0, $queueItem['status']) : '';
    $queueItem['local_encoder_import_failed'] = EncoderLocalEncoderPromotion::isFailedURLImport($queueItem, Login::getStreamerId());
    $queueItem['local_encoder_source_url'] = EncoderLocalEncoderPromotion::getSourceURL($queueItem, Login::getStreamerId());
}
unset($queueItem);
$obj->queue_size = count($obj->queue_list);

// Rank only the waiting jobs already visible in this status response.
$waiting = [];
$processing = 0;
foreach ($obj->queue_list as $key => $job) {
    if ($job['status'] === Encoder::STATUS_QUEUE) {
        $waiting[$key] = $job;
    } elseif (in_array($job['status'], [Encoder::STATUS_DOWNLOADING, Encoder::STATUS_ENCODING,
        Encoder::STATUS_PACKING, Encoder::STATUS_FIXING, Encoder::STATUS_TRANSFERRING], true)) {
        $processing++;
    }
}

if ($waiting) {
    // Match the worker's priority order without changing the response order.
    uasort($waiting, function ($a, $b) {
        $priorityA = (int) ($a['priority'] ?? $a['streamer_priority'] ?? 0);
        $priorityB = (int) ($b['priority'] ?? $b['streamer_priority'] ?? 0);
        return ($priorityA <=> $priorityB) ?: ((int) $a['id'] <=> (int) $b['id']);
    });

    // Read only recent durations, scoped to the signed-in Streamer unless an admin.
    $average = 0;
    $streamerId = (int) Login::getStreamerId();
    $allStreamers = !$isAPIRequest && Login::isAdmin();
    if ($allStreamers || $streamerId > 0) {
        $scope = $allStreamers ? '' : ' AND streamers_id = ' . $streamerId;
        $sql = 'SELECT TIMESTAMPDIFF(SECOND, created, modified) AS seconds FROM ' . Encoder::getTableName()
            . " WHERE status = 'done'" . $scope
            . ' AND TIMESTAMPDIFF(SECOND, created, modified) BETWEEN 1 AND 604800'
            . ' ORDER BY modified DESC, id DESC LIMIT 10';
        try {
            $result = $global['mysqli']->query($sql);
            $durations = [];
            while ($result && ($row = $result->fetch_assoc())) {
                $durations[] = (int) $row['seconds'];
            }
            if ($durations) {
                $average = array_sum($durations) / count($durations);
            }
        } catch (mysqli_sql_exception $error) {
            // Positions remain useful when completed-job history is unavailable.
        }
    }

    $position = 0;
    foreach ($waiting as $key => $job) {
        $obj->queue_list[$key]['queue_position'] = ++$position;
        $obj->queue_list[$key]['queue_waiting_total'] = count($waiting);
        if ($average > 0) {
            $obj->queue_list[$key]['queue_wait_seconds'] = (int) round($average * ($processing + $position));
        }
    }
}

if (count($obj->encoding) == 0) {
    if (empty($obj->queue_list)) {
        $obj->msg = "There is no file on queue";
    } else {
        execRun();
        $obj->msg = "We send the file to encode";
    }
} else {
    $obj->is_encoding = true;
    $msg = (count($obj->encoding) == 1) ? "The file " : "The files ";
    for ($i = 0; $i < count($obj->encoding); $i++) {
        $obj->encoding_status[$i] = Encoder::getVideoConversionStatus($obj->encoding[$i]['id']);
        $msg .= "[{$obj->encoding[$i]['id']}] {$obj->encoding[$i]['filename']}";
        if (count($obj->encoding) > 1 && $i < count($obj->encoding) - 1) {
            $msg .= ", ";
        }
    }
    $msg .= (count($obj->encoding) == 1) ? " is encoding" : " are encoding";
    $obj->msg = $msg;
}

if (!empty($obj->downloading)) {
    $obj->is_downloading = true;
    $msg = (count($obj->downloading) == 1) ? "The file " : "The files ";
    for ($i = 0; $i < count($obj->downloading); $i++) {
        $obj->download_status[$i] = Encoder::getYoutubeDlProgress($obj->downloading[$i]['id']);
        $msg .= "[{$obj->downloading[$i]['id']}] {$obj->downloading[$i]['filename']}";
        if (count($obj->downloading) > 1 && $i < count($obj->downloading) - 1) {
            $msg .= ", ";
        }
    }
    $msg .= (count($obj->encoding) == 1) ? " is downloading" : " are downloading";
    $obj->msg = $msg;
}

if (!empty($_GET['serverStatus'])) {
    require_once '../objects/ServerMonitor.php';
    require_once '../objects/functions.php';
    $obj->memory = ServerMonitor::getMemory();
    $obj->file_upload_max_size = get_max_file_size();
}

$remove = array(
    'return_vars',
    'filename',
    'fileURI',
    'worker_pid',
    'worker_ppid',
    'videoDownloadedLink',
    'downloadedFileName',
    'code',
);

foreach ($remove as $value) {
    $obj = removeKeyFromData($obj, $value);
}

if(!is_string($obj)){
    $obj = json_encode($obj);
}

//$resp = json_encode($obj);
echo $obj;
