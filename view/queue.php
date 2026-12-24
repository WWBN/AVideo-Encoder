<?php
header('Content-Type: application/json');
require_once dirname(__FILE__) . '/../videos/configuration.php';
require_once '../objects/Encoder.php';
require_once '../objects/Login.php';

session_write_close();

if (empty($_POST['fileURI'])) {
    die("File URI Not found");
}

if (!empty($_POST['user']) && !empty($_POST['pass']) && !empty($_POST['notifyURL'])) {
    error_log("login.json: Login::run");
    $error = "Sent Login variables try to login";
    if (isCommandLineInterface()) {
        echo $error . PHP_EOL;
    }
    error_log($error);
    // A cancelled login leaves the previous session intact. Do not queue a job under that account.
    if (Login::run($_POST['user'], $_POST['pass'], $_POST['notifyURL'], !isCommandLineInterface(), $loginError) === false) {
        http_response_code(403);
        echo json_encode(['error' => true, 'msg' => $loginError ?? 'Could not sign in to the Streamer.']);
        exit;
    }
}

$e = new Encoder(@$_POST['id']);
if (empty($e->getId())) {
    if (!Login::canUpload()) {
        $error = "This user can not upload files User=" . Login::getStreamerUser() . " URL=" . redactPasswordsForLog(Login::getStreamerURL()). ' POST='.jsonEncodeForLog($_POST);
        if (isCommandLineInterface()) {
            echo $error . PHP_EOL;
        }
        error_log($error);
        exit;
    }
    if (!($streamers_id = Login::getStreamerId())) {
        $error = "There is no streamer site";
        if (isCommandLineInterface()) {
            echo $error . PHP_EOL;
        }
        error_log($error);
        exit;
    }
    $e->setStreamers_id($streamers_id);
    $s = new Streamer($streamers_id);

    // GHSA-96v7-pc9h-f4w7: the source is copied into videos/, which is served publicly. With a
    // videoDownloadedLink, Encoder::downloadFile() downloads that link and never fetches fileURI.
    if (!empty($_POST['videoDownloadedLink'])) {
        $queueSourceAllowed = isEncoderImportAllowed($_POST['videoDownloadedLink'], $s->getSiteURL());
    } else {
        $queueFileURI = getQueueSourceFileURI($_POST['fileURI'], $s->getSiteURL(), Login::canBulkEncode());
        $queueSourceAllowed = $queueFileURI !== false;
        if ($queueSourceAllowed) {
            $_POST['fileURI'] = $queueFileURI;
        }
    }
    if (!$queueSourceAllowed) {
        error_log('queue: source refused streamers_id=' . intval($streamers_id));
        http_response_code(400);
        echo json_encode(['error' => true, 'msg' => 'This file address is not allowed.']);
        exit;
    }

    $path_parts = pathinfo($_POST['fileURI']);
    if (empty($_POST['filename'])) {
        $_POST['filename'] = $path_parts['basename'];
    }

    $e->setFileURI($_POST['fileURI']);
    if (!empty($_POST['videoDownloadedLink'])) {
        $e->setVideoDownloadedLink($_POST['videoDownloadedLink']);
    }
    $e->setFilename($_POST['filename']);
    $e->setTitle($path_parts['filename']);
    $e->setPriority($s->getPriority());

    $fileExtension = strtolower(pathinfo($_POST['fileURI'], PATHINFO_EXTENSION));
    if (in_array($fileExtension, Encoder::AUDIO_EXTENSIONS)) {
        $e->setFormats_idFromOrder(89); //Audio to MP4
    }else if (!empty($_POST['audioOnly']) && $_POST['audioOnly'] !== 'false') {
        if (!empty($_POST['spectrum']) && $_POST['spectrum'] !== 'false') {
            $e->setFormats_idFromOrder(70); // video to spectrum [(6)MP4 to MP3] -> [(5)MP3 to spectrum] -> [(2)MP4 to webm]
        } else {
            $e->setFormats_idFromOrder(71);
        }
    } else {
        $e->setFormats_idFromOrder(decideFormatOrder());
    }
    $obj = new stdClass();
    $obj->videos_id = @$_POST['videos_id'];
    // Carry the site-issued chunk-upload token so it round-trips back on chunk PUTs.
    if (!empty($_POST['encoderChunkToken'])) {
        $obj->encoderChunkToken = $_POST['encoderChunkToken'];
    }
    if (empty($obj->videos_id)) {
        $f = new Format($e->getFormats_id());
        $format = $f->getExtension();
        error_log("queue : Encoder::sendFile");
        $response = Encoder::sendFile('', 0, $format, $e);
        error_log("queue : Encoder::sendFile done");
        //var_dump($response);exit;
        if (!empty($response->response->video_id)) {
            $obj->videos_id = $response->response->video_id;
        }
        if (!empty($response->response->video_id_hash)) {
            $obj->video_id_hash = $response->response->video_id_hash;
        }
    }
    $e->setReturn_vars(json_encode($obj));

    error_log("queue: will save");
    $id = $e->save();
    error_log("queue: save done [$id]");
} else {
    // Same rule as view/deleteQueue.php: only an Encoder admin re-queues another Streamer's job.
    if (!isCommandLineInterface() && !Login::isAdmin() && (empty(Login::getStreamerId()) || Login::getStreamerId() != $e->getStreamers_id())) {
        http_response_code(403);
        echo json_encode(['error' => true, 'msg' => 'You can only re-queue your own jobs.']);
        exit;
    }
    if (in_array($e->getStatus(), [Encoder::STATUS_PACKING, Encoder::STATUS_TRANSFERRING], true)) {
        http_response_code(409);
        echo json_encode(['error' => true, 'msg' => 'Wait until the transfer has stopped before re-encoding.']);
        exit;
    }
    Encoder::deleteEncodedOutputFiles($e->getId());
    $e->setStatus(Encoder::STATUS_QUEUE);
    $id = $e->save();

    $obj = Encoder::getVideosId($id);
}
if (empty($id)) {
    _error_log('queue: could not save the encoding task');
    http_response_code(500);
    echo json_encode(['error' => true, 'msg' => 'Could not save the encoding task. Please retry.']);
    exit;
}
// start queue now
execRun();
echo json_encode($id);
