<?php
// Admin Monitor tab content (see view/monitorTab.php). Also returned by
// view/monitorDashboard.refresh.php, so it renders only markup: the script lives in monitorTab.php.
if (!Login::isAdmin()) {
    return;
}
require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
require_once $global['systemRootPath'] . 'objects/EncoderCron.php';
require_once $global['systemRootPath'] . 'objects/Streamer.php';
require_once __DIR__ . '/monitorHistory.php';

$tr = function ($msg) {
    return __($msg, true); // escaped once, by $esc, on output
};
$esc = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
try {
    $monitor = EncoderMonitor::getDashboardData();
    $monitorListLimit = count($monitor['jobs']);
    // Active jobs sort before errors. A capped list can omit entire failure reasons.
    if ($monitor['jobsTotal'] > $monitorListLimit && $monitor['stats']['errors'] > 0) {
        try {
            $monitor = EncoderMonitor::getDashboardData(PHP_INT_MAX);
        } catch (\Throwable $th) {
            _error_log('monitorDashboard: ' . $th->getMessage());
        }
    }
} catch (\Throwable $th) {
    _error_log('monitorDashboard: ' . $th->getMessage());
    ?>
    <div id="encoderMonitorDashboard" class="alert alert-danger" data-health-tone="danger">
        <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <?php echo $esc($tr('Could not read the monitor status. Check the Encoder log.')); ?>
    </div>
    <?php
    return;
}
// The refresh endpoint closes the session before including this view.
// Resolve the token before rendering any dashboard markup.
$monitorCsvToken = !empty($monitor['jobs']) ? getEncoderAdminCSRFToken() : '';
$cfg = $monitor['config'];
$stats = $monitor['stats'];
$report = $monitor['report'];
// Missing monitor tables leave both counters at their initial zero values.
$queueStatsAvailable = ($report['tablesMissing'] ?? true) === false
    && is_int($stats['waiting'] ?? null) && $stats['waiting'] >= 0
    && is_int($stats['processing'] ?? null) && $stats['processing'] >= 0;
$summary = is_array($report['summary']) ? $report['summary'] : null;
$age = $report['heartbeatAge'];

$duration = function ($minutes) use ($tr) {
    $minutes = max(0, intval($minutes));
    if ($minutes < 1) {
        return $tr('less than a minute');
    }
    if ($minutes < 60) {
        return sprintf($tr('%d min'), $minutes);
    }
    if ($minutes < 1440) {
        return sprintf($tr('%d h %d min'), intdiv($minutes, 60), $minutes % 60);
    }
    return sprintf($tr('%d d %d h'), intdiv($minutes, 1440), intdiv($minutes % 1440, 60));
};
$bytes = function ($value) {
    return $value >= 1073741824 ? sprintf('%.1f GB', $value / 1073741824) : sprintf('%.0f MB', $value / 1048576);
};

// [tone, icon, title, description]
$healthStates = [
    'healthy' => ['success', 'fa-heartbeat', $tr('All systems operational'), sprintf($tr('The monitor ran %s ago. Stuck and failed videos are detected and their owners are notified.'), $duration($age))],
    'attention' => ['warning', 'fa-exclamation-triangle', $tr('Running, needs attention'), $tr('The monitor is running, but some of the checks below need a look.')],
    'failing' => ['danger', 'fa-bug', $tr('Last run failed'), $tr('The monitor is running, but its last run reported an error.')],
    'stopped' => ['danger', 'fa-power-off', $tr('Monitor stopped'), sprintf($tr('The monitor has not run for %s. Stuck and failed videos are not detected and nobody is notified.'), $duration($age))],
    'not_installed' => ['danger', 'fa-plug', $tr('Monitor not installed'), $tr('The monitor cron has never run on this Encoder. Install it once on the server as root.')],
    'update' => ['warning', 'fa-database', $tr('Database update pending'), $tr('Apply the pending database update in the Update tab to enable the monitor.')],
];
$health = $healthStates[$monitor['health']];
$healthy = $monitor['health'] === 'healthy';

$diskPercent = $stats['diskTotal'] > 0 ? round($stats['diskFree'] * 100 / $stats['diskTotal'], 1) : null;
$diskLow = in_array(EncoderMonitor::SYSTEM_DISK_LOW, $monitor['systemChecks'], true);
$stalled = in_array(EncoderMonitor::SYSTEM_QUEUE_STALLED, $monitor['systemChecks'], true);
$spike = in_array(EncoderMonitor::SYSTEM_ERROR_SPIKE, $monitor['systemChecks'], true);

$streamerHosts = [];
$streamerHost = function ($streamers_id, $hostOnly = false) use (&$streamerHosts) {
    $streamers_id = intval($streamers_id);
    if (!isset($streamerHosts[$streamers_id])) {
        $streamer = new Streamer($streamers_id);
        $url = (string) $streamer->getSiteURL();
        $host = parse_url($url, PHP_URL_HOST);
        $streamerHosts[$streamers_id] = [
            'host' => $host ?: '',
            'label' => $host ?: ($url !== '' ? $url : 'Streamer #' . $streamers_id),
        ];
    }
    return $streamerHosts[$streamers_id][$hostOnly ? 'host' : 'label'];
};

$groupTones = [EncoderMonitor::GROUP_WAITING => 'warning', EncoderMonitor::GROUP_PROCESSING => 'info', EncoderMonitor::GROUP_ERROR => 'danger'];
$alertLabels = [
    EncoderMonitor::ALERT_WAITING => $tr('Waiting too long'),
    EncoderMonitor::ALERT_WAITING_REMINDER => $tr('Still waiting'),
    EncoderMonitor::ALERT_PROCESSING => $tr('Processing too long'),
    EncoderMonitor::ALERT_PROCESSING_REMINDER => $tr('Still processing'),
    EncoderMonitor::ALERT_ERROR => $tr('Failed'),
    EncoderMonitor::ALERT_ERROR_REMINDER => $tr('Still failed'),
];
$reasonLabels = [
    EncoderMonitor::REASON_DOWNLOAD => $tr('Download failed'),
    EncoderMonitor::REASON_CONVERSION => $tr('Conversion failed'),
    EncoderMonitor::REASON_TRANSFER => $tr('Transfer failed'),
    EncoderMonitor::REASON_WORKER => $tr('Worker stopped'),
    EncoderMonitor::REASON_NO_VIDEO => $tr('Video not found on the site'),
    EncoderMonitor::REASON_UNKNOWN => $tr('Unknown error'),
];
$reasonHelp = [
    EncoderMonitor::REASON_DOWNLOAD => [
        $tr('The Encoder could not fetch the source file.'),
        $tr('Check that the source URL or file is accessible to the Encoder, then retry the job.'),
    ],
    EncoderMonitor::REASON_CONVERSION => [
        $tr('The Encoder could not convert the source file.'),
        $tr('Check that the source plays correctly and that the Encoder has enough free disk space before retrying.'),
    ],
    EncoderMonitor::REASON_TRANSFER => [
        $tr('The Encoder could not deliver the video to the site.'),
        $tr('Check the site connection and upload limits. If the output files were kept, use Recheck in Queue Log.'),
    ],
    EncoderMonitor::REASON_WORKER => [
        $tr('The worker stopped before the job finished.'),
        $tr('Check the Encoder log and available memory and disk space before retrying.'),
    ],
    EncoderMonitor::REASON_NO_VIDEO => [
        $tr('The site did not return a video ID.'),
        $tr('Check the site log for errors when the video entry was created.'),
    ],
    EncoderMonitor::REASON_UNKNOWN => [
        $tr('The Encoder could not identify the cause of the failure.'),
        $tr('Compare the error below with the entry for this job in Queue Log before retrying.'),
    ],
];
$issueLabels = [
    EncoderMonitor::ISSUE_UNREACHABLE => $tr('Did not answer. Its alerts are paused for an hour.'),
    EncoderMonitor::ISSUE_NO_ENDPOINT => $tr('Does not receive encoder alerts yet. Update the software of that site.'),
    EncoderMonitor::ISSUE_REJECTED => $tr('Refused the alert. Check the encoder account and its permissions on that site.'),
    EncoderMonitor::ISSUE_EMAIL_FAILED => $tr('Accepted the alert request but could not send the email. Check the SMTP settings on that site.'),
];
$systemLabels = [
    EncoderMonitor::SYSTEM_DISK_LOW => $tr('Low disk space'),
    EncoderMonitor::SYSTEM_QUEUE_STALLED => $tr('Queue stalled'),
    EncoderMonitor::SYSTEM_ERROR_SPIKE => $tr('Error spike'),
];

$webUser = 'www-data';
if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
    $webUserInfo = posix_getpwuid(posix_geteuid());
    if (!empty($webUserInfo['name']) && $webUserInfo['name'] !== 'root') {
        $webUser = $webUserInfo['name'];
    }
}
$cronFile = '/etc/cron.d/' . EncoderCron::getFileName($global['systemRootPath']);
$commands = [
    $tr('Install (once, as root)') => 'sudo ' . getPHP() . ' ' . $global['systemRootPath'] . 'install/installCron.php',
    $tr('Show the installed entry') => 'cat ' . $cronFile,
    $tr('Run once now, as the web server user') => 'sudo -u ' . $webUser . ' ' . getPHP() . ' ' . $global['systemRootPath'] . 'install/cron.php',
];
$settings = [
    $tr('Owner e-mails') => $cfg['ownerAlerts'] ? $tr('On') : $tr('Off'),
    $tr('Admin e-mails') => $cfg['adminAlerts'] ? $tr('On') : $tr('Off'),
    $tr('Alert when processing for') => $cfg['processingAlertMinutes'] ? $duration($cfg['processingAlertMinutes']) : $tr('Off'),
    $tr('Alert when waiting for') => $cfg['waitingAlertMinutes'] ? $duration($cfg['waitingAlertMinutes']) : $tr('Off'),
    $tr('Reminder interval') => $cfg['reminderIntervalMinutes'] ? $duration($cfg['reminderIntervalMinutes']) : $tr('Off'),
    $tr('Stop reminding after') => sprintf($tr('%d days'), $cfg['retentionDays']),
    $tr('Recover dead workers') => $cfg['recoverDeadWorkers'] ? sprintf($tr('After %s'), $duration($cfg['deadWorkerGraceMinutes'])) : $tr('Off'),
    $tr('Low disk below') => sprintf('%d%% / %d GB', $cfg['diskMinFreePercent'], $cfg['diskMinFreeGB']),
    $tr('Queue stalled after') => $cfg['queueStalledMinutes'] ? $duration($cfg['queueStalledMinutes']) : $tr('Off'),
    $tr('Error spike at') => $cfg['errorSpikeCount'] ? sprintf($tr('%d errors per hour'), $cfg['errorSpikeCount']) : $tr('Off'),
    $tr('Reported as stopped after') => $duration($cfg['heartbeatStaleMinutes']),
];
?>
<div id="encoderMonitorDashboard" class="version-dashboard version-dashboard-compact monitor-dashboard" data-health-tone="<?php echo $esc($health[0]); ?>">
    <div class="version-toolbar">
        <p class="version-eyebrow"><i class="fas fa-heartbeat" aria-hidden="true"></i> Encoder <span aria-hidden="true">/</span> <?php echo $esc($tr('Monitor')); ?></p>
        <span class="version-source text-muted">
            <i class="fas fa-sync-alt" aria-hidden="true"></i> <?php echo $esc($tr('Updates every 30 seconds')); ?>
            &middot; <?php echo $esc(date('H:i:s')); ?>
        </span>
    </div>

    <?php $monitorHealthURL = $global['webSiteRootURL'] . 'view/health.json.php'; ?>
    <div class="monitor-health-link">
        <label for="monitorHealthURL"><?php echo $esc($tr('Health link')); ?></label>
        <input type="text" id="monitorHealthURL" class="form-control input-sm" readonly value="<?php echo $esc($monitorHealthURL); ?>" aria-describedby="monitorHealthHint">
        <button type="button" class="btn btn-default btn-sm" data-monitor-copy="<?php echo $esc($monitorHealthURL); ?>" aria-label="<?php echo $esc($tr('Copy health link')); ?>"><i class="far fa-copy" aria-hidden="true"></i> <?php echo $esc($tr('Copy')); ?></button>
        <small id="monitorHealthHint" class="text-muted"><?php echo $esc($tr('Uptime tools can check this address. It returns HTTP 503 when the monitor stops or cannot be checked.')); ?></small>
    </div>

    <section class="panel panel-default version-hero" aria-label="<?php echo $esc($tr('Monitor status')); ?>">
        <div class="version-hero-glow text-<?php echo $esc($health[0]); ?>" aria-hidden="true"></div>
        <div class="version-hero-main">
            <div class="version-hero-copy" role="status" aria-live="polite">
                <p class="version-eyebrow text-<?php echo $esc($health[0]); ?>"><?php echo $esc($tr('Monitor status')); ?></p>
                <h2 class="version-hero-title"><?php echo $esc($health[2]); ?></h2>
                <p class="version-hero-description text-muted"><?php echo $esc($health[3]); ?></p>
                <?php if (!empty($report['lastError'])) { ?>
                    <p class="monitor-error"><i class="fas fa-bug" aria-hidden="true"></i> <code><?php echo $esc($report['lastError']['message']); ?></code></p>
                <?php } ?>
                <div class="version-actions">
                    <button type="button" class="btn btn-default" id="encoderMonitorRefresh"><i class="fas fa-sync-alt" aria-hidden="true"></i> <?php echo $esc($tr('Refresh')); ?></button>
                    <a class="btn btn-<?php echo $healthy ? 'default' : $esc($health[0]); ?>" href="https://github.com/WWBN/AVideo-Encoder/blob/master/install/README.md#monitor-cron" target="_blank" rel="noopener noreferrer"><i class="fas fa-book-open" aria-hidden="true"></i> <?php echo $esc($tr('Monitor guide')); ?></a>
                </div>
            </div>
            <div class="version-status-seal text-<?php echo $esc($health[0]); ?><?php echo $healthy ? ' monitor-pulse' : ''; ?>" aria-hidden="true">
                <div class="version-status-ring"><i class="fas <?php echo $esc($health[1]); ?>"></i></div>
            </div>
        </div>
        <div class="monitor-strip">
            <div>
                <p class="version-eyebrow text-muted"><?php echo $esc($tr('Last run')); ?></p>
                <p class="monitor-strip-value"><?php echo $esc($age < 0 ? $tr('Never') : sprintf($tr('%s ago'), $duration($age))); ?></p>
            </div>
            <div>
                <p class="version-eyebrow text-muted"><?php echo $esc($tr('Schedule')); ?></p>
                <p class="monitor-strip-value"><?php echo $esc($tr('Every minute')); ?></p>
            </div>
            <div>
                <p class="version-eyebrow text-muted"><?php echo $esc($tr('Jobs checked')); ?></p>
                <p class="monitor-strip-value"><?php echo $summary ? intval($summary['jobs']) : '&ndash;'; ?></p>
            </div>
            <div>
                <p class="version-eyebrow text-muted"><?php echo $esc($tr('Alerts sent')); ?></p>
                <p class="monitor-strip-value"><?php echo $summary ? intval($summary['alertsSent']) : '&ndash;'; ?></p>
            </div>
        </div>
    </section>

    <div class="monitor-kpis">
        <section class="panel panel-default monitor-kpi monitor-kpi-waiting">
            <span class="monitor-kpi-edge text-warning" aria-hidden="true"></span>
            <p class="version-eyebrow text-muted"><i class="fas fa-hourglass-half" aria-hidden="true"></i> <?php echo $esc($tr('Waiting')); ?></p>
            <p class="monitor-kpi-value <?php echo $stalled ? 'text-danger' : ''; ?>"><?php echo $queueStatsAvailable ? intval($stats['waiting']) : '&ndash;'; ?></p>
            <p class="monitor-kpi-note text-muted">
                <?php echo $esc(!$queueStatsAvailable ? $tr('Unavailable') : ($stats['waiting'] ? sprintf($tr('Oldest for %s'), $duration($stats['oldestWaitingMinutes'])) : $tr('Nothing in the queue'))); ?>
            </p>
            <?php if ($queueStatsAvailable) { ?>
                <div class="monitor-maintenance">
                    <?php if ($stats['processing'] > 0) { ?>
                        <strong class="text-info"><?php echo $esc($tr('Processing in progress')); ?></strong>
                        <p><?php echo $esc(sprintf($tr('%d processing, %d waiting'), intval($stats['processing']), intval($stats['waiting']))); ?></p>
                    <?php } elseif ($stats['waiting'] > 0) { ?>
                        <strong class="text-warning"><?php echo $esc($tr('Jobs waiting to start')); ?></strong>
                        <p><?php echo $esc(sprintf($tr('%d waiting. Jobs may start automatically.'), intval($stats['waiting']))); ?></p>
                    <?php } else { ?>
                        <strong class="text-success"><?php echo $esc($tr('Queue idle')); ?></strong>
                        <p><?php echo $esc($tr('New uploads can start jobs.')); ?></p>
                    <?php } ?>
                </div>
            <?php } ?>
            <?php if ($stalled) { ?><span class="version-pill text-danger monitor-stall"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <?php echo $esc($tr('Queue stalled')); ?></span><?php } ?>
        </section>
        <section class="panel panel-default monitor-kpi monitor-kpi-processing">
            <span class="monitor-kpi-edge text-info" aria-hidden="true"></span>
            <p class="version-eyebrow text-muted"><i class="fas fa-cog" aria-hidden="true"></i> <?php echo $esc($tr('Processing')); ?></p>
            <p class="monitor-kpi-value"><?php echo $queueStatsAvailable ? intval($stats['processing']) : '&ndash;'; ?></p>
            <p class="monitor-kpi-note text-muted"><?php echo $esc($tr('Downloading, encoding or transferring')); ?></p>
        </section>
        <section class="panel panel-default monitor-kpi">
            <p class="version-eyebrow text-muted"><i class="fas fa-times-circle" aria-hidden="true"></i> <?php echo $esc($tr('Errors')); ?></p>
            <p class="monitor-kpi-value <?php echo $spike ? 'text-danger' : ''; ?>"><?php echo intval($stats['errors']); ?></p>
            <p class="monitor-kpi-note text-muted"><?php echo $esc(sprintf($tr('%d in the last hour, last %d days kept'), $stats['errorsLastHour'], $cfg['retentionDays'])); ?></p>
            <?php if ($spike) { ?><span class="version-pill text-danger"><?php echo $esc($tr('Error spike')); ?></span><?php } ?>
        </section>
        <section class="panel panel-default monitor-kpi">
            <p class="version-eyebrow text-muted"><i class="fas fa-hdd" aria-hidden="true"></i> <?php echo $esc($tr('Disk free')); ?></p>
            <?php if ($diskPercent === null) { ?>
                <p class="monitor-kpi-value">&ndash;</p>
                <p class="monitor-kpi-note text-muted"><?php echo $esc($tr('Unavailable')); ?></p>
            <?php } else { ?>
                <p class="monitor-kpi-value <?php echo $diskLow ? 'text-danger' : ''; ?>"><?php echo $esc($diskPercent); ?><small>%</small></p>
                <div class="progress monitor-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo $esc(100 - $diskPercent); ?>" aria-label="<?php echo $esc($tr('Disk used')); ?>">
                    <div class="progress-bar progress-bar-<?php echo $diskLow ? 'danger' : ($diskPercent < 20 ? 'warning' : 'success'); ?>" style="width: <?php echo $esc(100 - $diskPercent); ?>%"></div>
                </div>
                <p class="monitor-kpi-note text-muted"><?php echo $esc(sprintf($tr('%s free of %s'), $bytes($stats['diskFree']), $bytes($stats['diskTotal']))); ?></p>
            <?php } ?>
        </section>
    </div>

    <?php
    try {
        require_once __DIR__ . '/monitorEnvironment.php';
        monitorEnvironmentRender();
    } catch (\Throwable $th) {
        error_log('monitorDashboard: could not render the Environment card');
    }
    ?>

    <div class="version-cards">
        <section class="panel panel-default version-card">
            <div class="version-card-heading">
                <h3><i class="fas fa-clipboard-check" aria-hidden="true"></i> <?php echo $esc($tr('Last run')); ?></h3>
                <?php if ($summary) { ?>
                    <span class="version-pill text-<?php echo empty($summary['error']) ? 'success' : 'danger'; ?>"><?php echo $esc(empty($summary['error']) ? $tr('Completed') : $tr('Completed with errors')); ?></span>
                <?php } ?>
            </div>
            <?php if (!$summary) { ?>
                <p class="text-muted"><?php echo $esc($tr('No completed run yet.')); ?></p>
            <?php } else { ?>
                <dl class="monitor-facts">
                    <div><dt><?php echo $esc($tr('Alerts sent')); ?></dt><dd><?php echo intval($summary['alertsSent']); ?></dd></div>
                    <div><dt><?php echo $esc($tr('Alerts not accepted')); ?></dt><dd class="<?php echo !empty($summary['alertsFailed']) ? 'text-danger' : ''; ?>"><?php echo intval($summary['alertsFailed']); ?></dd></div>
                    <div><dt><?php echo $esc($tr('Alerts postponed')); ?></dt><dd><?php echo intval($summary['alertsDeferred']); ?></dd></div>
                    <div><dt><?php echo $esc($tr('Alerts skipped')); ?></dt><dd><?php echo intval($summary['alertsSkipped']); ?></dd></div>
                    <div><dt><i class="fas fa-redo-alt fa-fw" aria-hidden="true"></i> <?php echo $esc($tr('Errors retried')); ?></dt><dd><?php echo intval($summary['requeuedTransient']); ?></dd></div>
                    <div><dt><i class="fas fa-sync-alt fa-fw" aria-hidden="true"></i> <?php echo $esc($tr('Dead workers requeued')); ?></dt><dd><?php echo intval($summary['workersRequeued']); ?></dd></div>
                    <div><dt><i class="fas fa-times-circle fa-fw" aria-hidden="true"></i> <?php echo $esc($tr('Dead workers failed')); ?></dt><dd class="<?php echo !empty($summary['workersFailed']) ? 'text-danger' : ''; ?>"><?php echo intval($summary['workersFailed']); ?></dd></div>
                    <div><dt><i class="fas fa-play-circle fa-fw" aria-hidden="true"></i> <?php echo $esc($tr('Queue started')); ?></dt><dd><?php echo $esc(!empty($summary['queueStarted']) ? $tr('Yes') : $tr('No')); ?></dd></div>
                </dl>
                <?php if (!empty($summary['systemAlerts'])) { ?>
                    <p class="monitor-chips">
                        <?php foreach ((array) $summary['systemAlerts'] as $systemAlert) { ?>
                            <span class="version-pill text-warning"><i class="fas fa-envelope" aria-hidden="true"></i> <?php echo $esc(isset($systemLabels[$systemAlert]) ? $systemLabels[$systemAlert] : $systemAlert); ?></span>
                        <?php } ?>
                    </p>
                <?php } ?>
            <?php } ?>
        </section>
        <section class="panel panel-default version-card">
            <div class="version-card-heading">
                <h3><i class="fas fa-globe" aria-hidden="true"></i> <?php echo $esc($tr('Connected sites')); ?></h3>
                <span class="version-pill text-<?php echo empty($report['streamerIssues']) ? 'success' : 'warning'; ?>">
                    <?php echo $esc(empty($report['streamerIssues']) ? $tr('No pending delivery failures') : sprintf($tr('%d with problems'), count($report['streamerIssues']))); ?>
                </span>
            </div>
            <?php if (empty($report['streamerIssues'])) { ?>
                <p class="text-muted"><?php echo $esc($tr('No unresolved alert delivery failures for current jobs or Encoder admins.')); ?></p>
            <?php } else { ?>
                <ul class="monitor-list">
                    <?php foreach ($report['streamerIssues'] as $issue) {
                        $issueStreamer = new Streamer($issue['streamers_id']); ?>
                        <li>
                            <strong><?php echo $esc($streamerHost($issue['streamers_id'])); ?></strong>
                            <small class="text-muted"><?php echo $esc($tr('User') . ': ' . $issueStreamer->getUser()); ?></small>
                            <span class="text-muted"><?php echo $esc(isset($issueLabels[$issue['issue']]) ? $issueLabels[$issue['issue']] : $issueLabels[EncoderMonitor::ISSUE_REJECTED]); ?></span>
                            <small class="text-muted"><?php echo $esc(sprintf($tr('%s ago'), $duration($issue['age']))); ?></small>
                            <button type="button" class="btn btn-default btn-xs" data-monitor-dismiss
                                data-streamer-id="<?php echo intval($issue['streamers_id']); ?>"
                                data-issue-version="<?php echo $esc($issue['version']); ?>"
                                title="<?php echo $esc($tr('Hide this notice. A new delivery failure will appear again.')); ?>">
                                <i class="fas fa-times" aria-hidden="true"></i> <?php echo $esc($tr('Dismiss notice')); ?>
                            </button>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>
            <?php if (!empty($report['dismissedStreamerIssues'])) { ?>
                <details>
                    <summary><?php echo $esc($tr('Dismissed notices')); ?></summary>
                    <ul class="monitor-list">
                        <?php foreach ($report['dismissedStreamerIssues'] as $issue) {
                            $dismissedStreamer = new Streamer($issue['streamers_id']); ?>
                            <li>
                                <strong><?php echo $esc($streamerHost($issue['streamers_id'])); ?></strong>
                                <small class="text-muted"><?php echo $esc($tr('User') . ': ' . $dismissedStreamer->getUser()); ?></small>
                                <small class="text-muted"><?php echo $esc(sprintf($tr('%s ago'), $duration($issue['age']))); ?></small>
                                <span class="text-muted"><?php echo $esc(isset($issueLabels[$issue['issue']]) ? $issueLabels[$issue['issue']] : $issueLabels[EncoderMonitor::ISSUE_REJECTED]); ?></span>
                            </li>
                        <?php } ?>
                    </ul>
                </details>
            <?php } ?>
        </section>
    </div>

    <?php
    // The dashboard counts all watched errors before limiting the table to 30 jobs.
    $failedCount = intval($stats['errors'] ?? 0);
    $filterLabels = [
        'all' => $tr('All'),
        'waiting' => $tr('Waiting'),
        'processing' => $tr('Processing'),
        'failed' => $tr('Failed'),
        'stalled' => $tr('Stalled'),
    ];
    $reasonFilters = [
        EncoderMonitor::REASON_DOWNLOAD => 'download',
        EncoderMonitor::REASON_CONVERSION => 'conversion',
        EncoderMonitor::REASON_TRANSFER => 'transfer',
        EncoderMonitor::REASON_WORKER => 'worker',
        EncoderMonitor::REASON_NO_VIDEO => 'no_video',
        EncoderMonitor::REASON_UNKNOWN => 'unknown',
    ];
    // Stalled: a processing job whose worker process was not found.
    $jobGroup = function ($job) {
        if ($job['group'] === EncoderMonitor::GROUP_ERROR) {
            return 'failed';
        }
        if ($job['group'] === EncoderMonitor::GROUP_PROCESSING && !empty($job['dead_since'])) {
            return 'stalled';
        }
        return (string) $job['group'];
    };
    $reasonCounts = [];
    $reasonExamples = [];
    foreach ($monitor['jobs'] as $index => $job) {
        if ($job['group'] !== EncoderMonitor::GROUP_ERROR) {
            continue;
        }
        $reason = EncoderMonitor::getErrorReason((string) ($job['status_obs'] ?? ''));
        if (!isset($reasonFilters[$reason])) {
            $reason = EncoderMonitor::REASON_UNKNOWN;
        }
        // Keep the standard CSV rows and one example of each missing cause.
        if ($index >= $monitorListLimit && !isset($reasonCounts[$reason])) {
            $reasonExamples[] = $job;
        }
        $reasonCounts[$reason] = ($reasonCounts[$reason] ?? 0) + 1;
    }
    $monitor['jobs'] = array_merge(array_slice($monitor['jobs'], 0, $monitorListLimit), $reasonExamples);
    $reasonComplete = array_sum($reasonCounts) === $failedCount;
    arsort($reasonCounts, SORT_NUMERIC);
    $filterCounts = array_fill_keys(array_keys($filterLabels), 0);
    foreach ($monitor['jobs'] as $job) {
        $filterCounts['all']++;
        $jobFilter = $jobGroup($job);
        if (isset($filterCounts[$jobFilter])) {
            $filterCounts[$jobFilter]++;
        }
    }
    $filterCapped = $monitor['jobsTotal'] > $filterCounts['all'];
    ?>
    <section class="panel panel-default version-card monitor-reasons" aria-labelledby="monitorReasonsTitle">
        <div class="version-card-heading">
            <h3 id="monitorReasonsTitle"><?php echo $esc($tr('Failures by reason')); ?></h3>
            <span class="version-pill text-muted"><?php echo $esc(sprintf($tr('Last %d days'), max(1, intval($cfg['retentionDays'])))); ?></span>
        </div>
        <?php if (!empty($report['tablesMissing'])) { ?>
            <p class="text-muted"><?php echo $esc($tr('Unavailable')); ?></p>
        <?php } else { ?>
            <?php if (!$reasonComplete) { ?>
                <p class="text-muted small"><?php echo $esc($tr('Some failed jobs could not be counted by reason.')); ?></p>
            <?php } ?>
            <?php if ($filterCapped && $reasonComplete && $reasonCounts) { ?>
                <p class="text-muted small"><?php echo $esc($tr('Counts include all retained failures. Select a reason to see matching examples in the jobs table.')); ?></p>
            <?php } ?>
            <?php if (empty($reasonCounts)) { ?>
                <p class="text-muted"><?php echo $esc($failedCount ? $tr('Unavailable') : $tr('No failed jobs')); ?></p>
            <?php } else {
                $reasonPeak = max($reasonCounts);
                ?>
                <ul>
                    <?php foreach ($reasonCounts as $reasonKey => $count) {
                        $reasonLabel = $reasonLabels[$reasonKey] ?? $reasonLabels[EncoderMonitor::REASON_UNKNOWN];
                        ?>
                        <li>
                            <button type="button" class="monitor-reason-bar" id="monitor-reason-<?php echo $esc($reasonFilters[$reasonKey]); ?>"
                                data-monitor-reason-jump="<?php echo $esc($reasonKey); ?>" data-reason-value="<?php echo $esc($reasonFilters[$reasonKey]); ?>"
                                aria-label="<?php echo $esc(sprintf($count === 1 ? $tr('%s: %d failed job, show in the table') : $tr('%s: %d failed jobs, show in the table'), $reasonLabel, $count)); ?>">
                                <span class="monitor-reason-label"><?php echo $esc($reasonLabel); ?></span>
                                <span class="monitor-reason-track" aria-hidden="true"><span class="monitor-reason-fill text-danger" style="width: <?php echo $esc(round(100 * $count / $reasonPeak)); ?>%"></span></span>
                                <strong class="monitor-reason-count"><?php echo $esc($count); ?></strong>
                            </button>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>
        <?php } ?>
    </section>
    <section class="panel panel-default version-card monitor-jobs">
        <div class="version-card-heading">
            <h3 id="monitorJobsHeading" tabindex="-1"><i class="fas fa-binoculars" aria-hidden="true"></i> <?php echo $esc($tr('Jobs being watched')); ?></h3>
            <span class="version-pill text-muted"><?php echo $esc(sprintf($tr('%d jobs'), $monitor['jobsTotal'])); ?></span>
            <?php if (!empty($monitor['jobs'])) { ?>
                <form method="post" class="monitor-csv-form" action="<?php echo $esc($global['webSiteRootURL'] . 'view/monitorJobsCsv.php'); ?>">
                    <input type="hidden" name="csrfToken" value="<?php echo $esc($monitorCsvToken); ?>">
                    <button type="submit" id="monitorJobsCsv" class="btn btn-default btn-sm"><i class="fas fa-download" aria-hidden="true"></i> <?php echo $esc($tr('Download CSV')); ?></button>
                </form>
            <?php } ?>
            <?php if ($failedCount > 0) { ?>
                <button type="button" class="btn btn-warning btn-sm monitor-retry-all" id="monitorRetryAll" data-count="<?php echo $failedCount; ?>">
                    <i class="fas fa-redo-alt" aria-hidden="true"></i> <?php echo $esc($tr('Retry all failed')); ?>
                </button>
            <?php } ?>
        </div>
        <?php if ($reasonExamples) { ?>
            <p class="text-muted small"><?php echo $esc(sprintf($tr('Filters include extra failure examples. The CSV contains the %d most relevant jobs. The Queue Log tab lists all jobs.'), $monitorListLimit)); ?></p>
        <?php } elseif ($filterCapped) { ?>
            <p class="text-muted small"><?php echo $esc(sprintf($tr('Filters apply to the %d most relevant of %d jobs. The Queue Log tab lists all of them.'), $filterCounts['all'], $monitor['jobsTotal'])); ?></p>
        <?php } ?>
        <div class="monitor-search">
            <?php $searchLabel = $tr('Search jobs by title, ID or site'); ?>
            <input type="search" class="form-control input-sm" data-monitor-search aria-label="<?php echo $esc($searchLabel); ?>" placeholder="<?php echo $esc($searchLabel); ?>">
            <button type="button" class="btn btn-default btn-xs" data-monitor-search-clear hidden aria-label="<?php echo $esc($tr('Clear search')); ?>">&times;</button>
        </div>
        <div class="monitor-chips" role="group" aria-label="<?php echo $esc($tr('Filter jobs by status')); ?>">
            <?php foreach ($filterLabels as $filter => $label) { ?>
                <button type="button" class="btn btn-default btn-xs monitor-chip" data-monitor-filter="<?php echo $esc($filter); ?>" aria-pressed="<?php echo $filter === 'all' ? 'true' : 'false'; ?>">
                    <?php echo $esc($label); ?> <span class="badge"><?php echo intval($filterCounts[$filter]); ?></span>
                </button>
            <?php } ?>
        </div>
        <label class="monitor-reason-filter" hidden>
            <?php echo $esc($tr('Failure reason')); ?>
            <select class="form-control input-sm" data-monitor-reason-filter>
                <option value="all"><?php echo $esc($tr('All reasons')); ?></option>
                <?php foreach ($reasonFilters as $reasonKey => $reasonValue) { ?>
                    <option value="<?php echo $esc($reasonValue); ?>"><?php echo $esc($reasonLabels[$reasonKey]); ?></option>
                <?php } ?>
            </select>
        </label>
        <p class="monitor-filter-empty text-muted" role="status" hidden><?php echo $esc($filterCapped ? $tr('No matching jobs in this list.') : $tr('No jobs in this status')); ?></p>
        <p class="monitor-search-empty text-muted" data-monitor-search-empty role="status" hidden><?php echo $esc($tr('No matching jobs in this list.')); ?></p>
        <?php if (empty($monitor['jobs'])) { ?>
            <div class="monitor-empty text-muted">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
                <?php echo $esc($tr('No videos waiting, processing or failed recently.')); ?>
            </div>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-hover monitor-table">
                    <caption class="sr-only"><?php echo $esc($tr('Jobs being watched')); ?></caption>
                    <thead>
                        <tr>
                            <th scope="col"><?php echo $esc($tr('Video')); ?></th>
                            <th scope="col"><?php echo $esc($tr('Status')); ?></th>
                            <th scope="col"><?php echo $esc($tr('In this state')); ?></th>
                            <th scope="col" class="hidden-xs"><?php echo $esc($tr('Owner alerts')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monitor['jobs'] as $job) {
                            $tone = isset($groupTones[$job['group']]) ? $groupTones[$job['group']] : 'muted';
                            $isError = $job['group'] === EncoderMonitor::GROUP_ERROR;
                            $jobId = intval($job['id']);
                            $jobTitle = $job['title'] !== null && $job['title'] !== '' ? $job['title'] : $tr('Untitled');
                            $searchText = $jobTitle . ' #' . $jobId . ' ' . $streamerHost($job['streamers_id'], true);
                            $result = (string) $job['last_result'];
                            ?>
                            <?php $rowReason = $isError ? ($reasonFilters[EncoderMonitor::getErrorReason((string) ($job['status_obs'] ?? ''))] ?? '') : ''; ?>
                            <tr data-monitor-group="<?php echo $esc($jobGroup($job)); ?>" data-monitor-search="<?php echo $esc(strtolower($searchText)); ?>"<?php if ($rowReason !== '') { ?> data-monitor-reason="<?php echo $esc($rowReason); ?>"<?php } ?>>
                                <td>
                                    <span class="monitor-title"><?php echo $esc($jobTitle); ?></span>
                                    <small class="text-muted">#<?php echo $jobId; ?> &middot; <?php echo $esc($streamerHost($job['streamers_id'])); ?></small>
                                </td>
                                <td>
                                    <span class="version-pill text-<?php echo $esc($tone); ?>"><?php echo $esc($tr(ucfirst((string) $job['status']))); ?></span>
                                    <?php if ($isError) {
                                        $errorText = (string) ($job['status_obs'] ?? '');
                                        $reason = EncoderMonitor::getErrorReason($errorText);
                                        $escapedError = str_replace("\r", '&#13;', $esc($errorText));
                                        ?>
                                        <small class="text-muted monitor-reason" title="<?php echo $escapedError; ?>"><?php echo $esc($reasonLabels[$reason] ?? $reasonLabels[EncoderMonitor::REASON_UNKNOWN]); ?></small>
                                        <?php if ($job['status'] === Encoder::STATUS_ERROR && trim($errorText) !== '') {
                                            [$cause, $nextStep] = $reasonHelp[$reason] ?? $reasonHelp[EncoderMonitor::REASON_UNKNOWN];
                                            ?>
                                            <button type="button" class="btn btn-default btn-sm monitor-details-toggle" id="monitor-toggle-<?php echo $jobId; ?>"
                                                data-job="<?php echo $jobId; ?>" aria-expanded="false" aria-controls="monitor-details-<?php echo $jobId; ?>"
                                                data-details="<?php echo $esc($tr('Details')); ?>" data-hide="<?php echo $esc($tr('Hide')); ?>"><?php echo $esc($tr('Details')); ?></button>
                                            <div id="monitor-details-<?php echo $jobId; ?>" class="monitor-details" hidden>
                                                <h4>#<?php echo $jobId; ?> &middot; <?php echo $esc($jobTitle); ?></h4>
                                                <p><strong><?php echo $esc($tr('Cause')); ?></strong> <?php echo $esc($cause); ?></p>
                                                <p><strong><?php echo $esc($tr('Next step')); ?></strong> <?php echo $esc($nextStep); ?></p>
                                                <pre id="monitor-error-<?php echo $jobId; ?>" tabindex="0" aria-label="<?php echo $esc($tr('Error details')); ?>" class="monitor-details-text"><span><?php echo $escapedError; ?></span></pre>
                                                <div class="monitor-details-actions">
                                                    <button type="button" class="btn btn-default btn-sm" id="monitor-copy-<?php echo $jobId; ?>" data-monitor-copy="<?php echo $escapedError; ?>"><?php echo $esc($tr('Copy')); ?></button>
                                                    <button type="button" class="btn btn-default btn-sm" id="monitor-download-<?php echo $jobId; ?>" data-monitor-download="<?php echo $escapedError; ?>" data-filename="encoder-job-<?php echo $jobId; ?>-error.txt"><?php echo $esc($tr('Download .txt')); ?></button>
                                                </div>
                                            </div>
                                        <?php } ?>
                                        <?php if (Encoder::isAutoRetryPending($job['status_obs'], $job['retry_count'])) { ?>
                                            <small class="text-info monitor-retry"><i class="fas fa-redo-alt" aria-hidden="true"></i> <?php echo $esc(sprintf($tr('Retrying automatically (%d/%d)'), $job['retry_count'], Encoder::MAX_AUTO_RETRIES)); ?></small>
                                        <?php } ?>
                                    <?php } ?>
                                    <?php if ($jobGroup($job) === 'stalled') { ?>
                                        <small class="text-danger monitor-stall"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <?php echo $esc($tr('Worker process not found')); ?></small>
                                        <button type="button" class="btn btn-xs btn-warning monitor-requeue" id="monitor-requeue-<?php echo $jobId; ?>" data-id="<?php echo $jobId; ?>" aria-label="<?php echo $esc(sprintf($tr('Requeue job %d'), $jobId)); ?>"><i class="fas fa-redo-alt" aria-hidden="true"></i> <?php echo $esc($tr('Requeue')); ?></button>
                                    <?php } ?>
                                </td>
                                <td><span class="monitor-duration-label"><?php echo $esc($tr('In this state')); ?> </span><?php echo $esc($duration($job['minutes'])); ?></td>
                                <td class="hidden-xs">
                                    <?php if (empty($job['alerts_sent']) && $result === '') { ?>
                                        <span class="text-muted">&ndash;</span>
                                    <?php } else { ?>
                                        <span class="monitor-alert-count"><?php echo intval($job['alerts_sent']); ?></span>
                                        <?php if (!empty($job['last_alert_type'])) { ?>
                                            <small class="text-muted"><?php echo $esc(isset($alertLabels[$job['last_alert_type']]) ? $alertLabels[$job['last_alert_type']] : $job['last_alert_type']); ?></small>
                                        <?php } ?>
                                        <?php if ($result !== '') {
                                            $resultTone = $result === 'sent' ? 'success' : (strpos($result, 'failed') === 0 ? 'danger' : 'muted');
                                            $resultLabel = $result === 'sent' ? $tr('Delivered') : (strpos($result, 'failed') === 0 ? $tr('Not accepted') : $tr('Skipped'));
                                            ?>
                                            <span class="version-pill text-<?php echo $resultTone; ?>" title="<?php echo $esc($result); ?>"><?php echo $esc($resultLabel); ?></span>
                                        <?php } ?>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$reasonExamples && $monitor['jobsTotal'] > count($monitor['jobs'])) { ?>
                <p class="text-muted small"><?php echo $esc(sprintf($tr('Showing the %d most relevant of %d jobs. The Queue Log tab lists all of them.'), count($monitor['jobs']), $monitor['jobsTotal'])); ?></p>
            <?php } ?>
        <?php } ?>
    </section>

    <?php
    $history = monitorRecentHistory();
    try {
        require_once __DIR__ . '/monitorSummary.php';
        monitorSummaryRender($history, $tr, $esc);
    } catch (\Throwable $th) {
        error_log('monitorDashboard: could not render the seven-day summary');
    }
    ?>
    <details class="monitor-history panel panel-default version-card">
        <summary id="monitorHistorySummary"><?php echo $esc($tr('Recent history')); ?></summary>
        <?php if (empty($history)) { ?>
            <p class="text-muted"><?php echo $esc($tr('No finished jobs to show.')); ?></p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-hover monitor-table" aria-labelledby="monitorHistorySummary">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo $esc($tr('Video')); ?></th>
                            <th scope="col"><?php echo $esc($tr('Result')); ?></th>
                            <th scope="col"><?php echo $esc($tr('Duration')); ?></th>
                            <th scope="col"><?php echo $esc($tr('Completed')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $finished) {
                            $failed = $finished['status'] === Encoder::STATUS_ERROR;
                            $title = trim((string) $finished['title']);
                            $site = trim((string) $finished['siteURL']);
                            ?>
                            <tr data-history-id="<?php echo intval($finished['id']); ?>">
                                <td>
                                    <span class="monitor-title"><?php echo $esc($title !== '' ? $title : $tr('Untitled')); ?></span>
                                    <small class="text-muted">#<?php echo intval($finished['id']); ?> &middot; <?php echo $esc($site !== '' ? $site : $tr('Unavailable')); ?></small>
                                </td>
                                <td><span class="version-pill text-<?php echo $failed ? 'danger' : 'success'; ?>"><?php echo $esc($failed ? $tr('Failed') : $tr('Done')); ?></span></td>
                                <td><span class="monitor-duration-label"><?php echo $esc($tr('Duration')); ?> </span><span class="monitor-history-duration"><?php echo $esc(monitorHistoryDuration($finished['seconds'])); ?></span></td>
                                <td><span class="monitor-duration-label"><?php echo $esc($tr('Completed')); ?> </span><span class="monitor-history-time"><?php echo $esc($finished['modified'] ?: '-'); ?></span></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </details>

    <?php
    $activity = [];
    $activityJobs = $monitor['jobs'] ?? [];
    foreach ($activityJobs as $job) {
        if (empty($job['last_alert_at']) && empty($job['dead_since'])) {
            continue;
        }
        $title = (string) ($job['title'] ?? '');
        $activityJob = '#' . intval($job['id']) . ' ' . ($title !== '' ? $title : $tr('Untitled'));
        if (!empty($job['last_alert_at'])) {
            $action = $alertLabels[(string) ($job['last_alert_type'] ?? '')] ?? $tr('Owner alert');
            $activityResult = (string) ($job['last_result'] ?? '');
            if (strpos($activityResult, 'failed') === 0) {
                // A failed attempt leaves the earlier alert time and type unchanged.
                $action .= ' · ' . $tr('A later alert attempt was not accepted');
            } elseif ($activityResult !== '') {
                $action .= ' · ' . ($activityResult === 'sent' ? $tr('Delivered') : $tr('Skipped'));
            }
            $activity[] = ['time' => $job['last_alert_at'], 'job' => $activityJob, 'action' => $action];
        }
        if (!empty($job['dead_since'])) {
            $activity[] = ['time' => $job['dead_since'], 'job' => $activityJob, 'action' => $tr('Dead worker detected')];
        }
    }
    usort($activity, function ($a, $b) {
        return strcmp($b['time'], $a['time']);
    });
    $activity = array_slice($activity, 0, 20);
    ?>
    <details class="monitor-activity panel panel-default version-card">
        <summary id="monitorActivitySummary"><?php echo $esc($tr('Recent activity')); ?></summary>
        <p class="text-muted small"><?php echo $esc($tr('Shows up to 20 entries from the jobs listed above, including the latest recorded alert and dead worker detection for each job.')); ?></p>
        <?php if (empty($activity)) { ?>
            <p class="text-muted"><?php echo $esc($tr('No alert or dead worker detection timestamps are available for these jobs.')); ?></p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table monitor-table" aria-labelledby="monitorActivitySummary">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo $esc($tr('Time')); ?></th>
                            <th scope="col"><?php echo $esc($tr('Job')); ?></th>
                            <th scope="col"><?php echo $esc($tr('Action')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activity as $entry) { ?>
                            <tr>
                                <td><span class="monitor-duration-label"><?php echo $esc($tr('Time')); ?> </span><span class="monitor-activity-time"><?php echo $esc($entry['time']); ?></span></td>
                                <td><span class="monitor-duration-label"><?php echo $esc($tr('Job')); ?> </span><?php echo $esc($entry['job']); ?></td>
                                <td><span class="monitor-duration-label"><?php echo $esc($tr('Action')); ?> </span><?php echo $esc($entry['action']); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </details>

    <details class="version-explanation" <?php echo $healthy ? '' : 'open'; ?>>
        <summary><i class="fas fa-terminal" aria-hidden="true"></i> <?php echo $esc($tr('Installation and troubleshooting')); ?></summary>
        <p class="text-muted"><?php echo $esc($tr('The cron is installed only by root, in /etc/cron.d. It runs every minute as the web server user, never as root. In Docker, run the commands inside the encoder container.')); ?></p>
        <?php foreach ($commands as $label => $command) { ?>
            <div class="monitor-command">
                <span class="version-eyebrow text-muted"><?php echo $esc($label); ?></span>
                <div class="monitor-command-line">
                    <pre><?php echo $esc($command); ?></pre>
                    <button type="button" class="btn btn-default btn-sm" data-monitor-copy="<?php echo $esc($command); ?>" aria-label="<?php echo $esc($tr('Copy')); ?>" title="<?php echo $esc($tr('Copy')); ?>"><i class="far fa-copy" aria-hidden="true"></i></button>
                </div>
            </div>
        <?php } ?>
    </details>

    <details class="version-explanation">
        <summary><i class="fas fa-sliders-h" aria-hidden="true"></i> <?php echo $esc($tr('Active settings')); ?></summary>
        <dl class="monitor-facts monitor-settings">
            <?php foreach ($settings as $label => $value) { ?>
                <div><dt><?php echo $esc($label); ?></dt><dd><?php echo $esc($value); ?></dd></div>
            <?php } ?>
        </dl>
        <p class="text-muted"><?php echo $esc($tr('Change them in videos/configuration.php, for example:')); ?></p>
        <pre>$global['encoderMonitor'] = ['processingAlertMinutes' => 120, 'adminAlerts' => false];</pre>
    </details>
</div>
