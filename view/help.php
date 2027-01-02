<?php
require_once __DIR__ . '/../videos/configuration.php';
require_once __DIR__ . '/../objects/Encoder.php';
require_once __DIR__ . '/../objects/Login.php';

if (empty($_SESSION['login']) || !Login::getStreamerId()) {
    header('Location: ../index.php');
    exit;
}
$streamerId = (int) Login::getStreamerId();
session_write_close();
header('Cache-Control: private, no-store');
require_once __DIR__ . '/../objects/EncoderMonitor.php';
if (!function_exists('__') && is_file(__DIR__ . '/../locale/function.php')) {
    require_once __DIR__ . '/../locale/function.php';
}

$tr = function ($message) {
    return __($message, true);
};
$esc = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

// Source duration can be stored as seconds or as an hours:minutes:seconds string.
$videoSeconds = function ($value) {
    if (is_numeric($value)) {
        return (float) $value;
    }
    if (is_string($value) && preg_match('/^(\d+):([0-5]\d):([0-5]\d(?:\.\d+)?)$/D', $value, $parts)) {
        return $parts[1] * 3600 + $parts[2] * 60 + (float) $parts[3];
    }
    return 0;
};

$estimate = null;
try {
    $done = defined('Encoder::STATUS_DONE') ? Encoder::STATUS_DONE : 'done';
    // Read optional timing fields without requiring a particular queue schema.
    $sql = 'SELECT q.* FROM ' . Encoder::getTableName() . ' q'
        . ' WHERE q.streamers_id = ? AND q.status = ?'
        . ' ORDER BY q.modified DESC, q.id DESC LIMIT 20';
    $stmt = $global['mysqli']->prepare($sql);
    if ($stmt && $streamerId > 0) {
        $stmt->bind_param('is', $streamerId, $done);
        $stmt->execute();
        $result = $stmt->get_result();
        $rates = [];
        while ($result && ($job = $result->fetch_assoc())) {
            $vars = json_decode((string) ($job['return_vars'] ?? ''), true);
            $seconds = $videoSeconds($job['duration'] ?? $job['video_duration'] ?? $vars['duration'] ?? null);
            // Creation can precede processing by hours. Never count queue wait as encoding.
            $start = $job['started'] ?? $job['started_at'] ?? $job['encoding_started'] ?? $vars['started'] ?? null;
            $finish = $job['finished'] ?? $job['finished_at'] ?? $job['modified'] ?? null;
            if (!is_finite($seconds) || $seconds <= 0 || !is_string($start) || !is_string($finish)) {
                continue;
            }
            $from = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $start);
            $to = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $finish);
            if (!$from || !$to || $from->format('Y-m-d H:i:s') !== $start || $to->format('Y-m-d H:i:s') !== $finish) {
                continue;
            }
            $elapsed = $to->getTimestamp() - $from->getTimestamp();
            if ($elapsed > 0 && is_finite($elapsed / $seconds)) {
                $rates[] = $elapsed / $seconds;
            }
        }
        $stmt->close();
        if (count($rates) >= 3) {
            $rate = array_sum($rates) / count($rates);
            if (is_finite($rate) && $rate > 0) {
                $estimate = sprintf($tr('About %s minutes of encoding per minute of video, based on %d recent finished videos with timing data.'), sprintf('%.2g', $rate), count($rates));
            }
        }
    }
} catch (Throwable $error) {
    $estimate = null;
}

$stalledMinutes = EncoderMonitor::getConfig()['queueStalledMinutes'];
$stuckAdvice = $stalledMinutes > 0
    ? sprintf($tr('If progress has not changed for about %d minutes, check the Sharing Queue again.'), $stalledMinutes)
    : $tr('If progress has stopped, check the Sharing Queue again.');
$title = $tr('Help: queue statuses and timing');
$statuses = [
    'waiting' => [$tr('Waiting'), $tr('Queued means your video is waiting its turn. Downloaded means the source is ready and waiting for processing.'), $tr('Wait for your turn without uploading again. Use Cancel if you no longer want this job.')],
    'downloading' => [$tr('Downloading'), $tr('The Encoder is fetching the source video.'), $tr('Wait while the download progresses. If it fails, check that the source link still works.')],
    'encoding' => [$tr('Encoding'), $tr('The Encoder is converting your video into the selected formats and resolutions. Fixing means it is repairing the media. Packing means it is preparing the output files for transfer.'), $tr('Let it run while progress is moving. Long or high-resolution videos can take hours.')],
    'transferring' => [$tr('Transferring'), $tr('The Encoder is sending the converted files to your site.'), $tr('Wait for delivery. If the site refuses access, use Renew site access in Queue Log. For other transfer failures, fix the reported problem and use Recheck if the files were kept.')],
    'done' => [$tr('Done'), $tr('The Encoder has finished processing and delivering the video.'), $tr('Open My videos on your site and check that the video plays at the expected quality.')],
    'failed' => [$tr('Failed'), $tr('Error means the job failed. The message under the job or in Queue Log explains what went wrong.'), $tr('Follow the instructions in the error message. If the site refused access, use Renew site access in Queue Log. If the files were kept, fix the problem and use Recheck. If the message asks you to send the video again, upload it again. For other errors, fix the problem before using Retry. An Encoder administrator can check the Monitor tab.')],
];
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $esc($title); ?></title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="encoder-help-page">
    <main class="container encoder-help">
        <a href="../index.php"><?php echo $esc($tr('Back to the Encoder')); ?></a>
        <h1><?php echo $esc($title); ?></h1>
        <h2 id="statuses"><?php echo $esc($tr('Queue statuses')); ?></h2>
        <dl>
            <?php foreach ($statuses as $key => [$name, $meaning, $action]) { ?>
                <div id="status-<?php echo $esc($key); ?>">
                    <dt><?php echo $esc($name); ?></dt>
                    <dd>
                        <?php echo $esc($meaning); ?>
                        <p><strong><?php echo $esc($tr('What to do')); ?></strong> <?php echo $esc($action); ?></p>
                    </dd>
                </div>
            <?php } ?>
        </dl>
        <h2><?php echo $esc($tr('How long does it take?')); ?></h2>
        <div id="encoding-time">
            <?php if ($estimate !== null) { ?>
                <p><?php echo $esc($estimate); ?></p>
                <p><?php echo $esc($tr('This is a rough guide. Selected formats and server load can change the time, and waiting in the queue adds extra time.')); ?></p>
            <?php } else { ?>
                <p><?php echo $esc($tr('Not enough finished videos yet to estimate. Times depend on video length, selected formats and server load.')); ?></p>
            <?php } ?>
        </div>
        <h2><?php echo $esc($tr('Stuck?')); ?></h2>
        <p><?php echo $esc($stuckAdvice); ?></p>
        <p><strong><?php echo $esc($tr('Stalled')); ?></strong> <?php echo $esc($tr('Progress has stopped changing. If the job fails, follow the recovery instructions in Queue Log. If nothing moves, contact your site administrator with the video title and the last status you saw.')); ?></p>
    </main>
</body>
</html>
