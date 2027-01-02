<?php
// Admin-only health notice for the monitor cron (install/cron.php): not installed, stopped,
// failing, or unable to reach some of the AVideo sites this Encoder serves.
if (!Login::isAdmin()) {
    return;
}
require_once $global['systemRootPath'] . 'objects/PHPRequirements.php';
require_once $global['systemRootPath'] . 'objects/EncoderCron.php';
// The queue and the cron run on command-line PHP binaries that can lack extensions the web PHP has.
$phpProblems = PHPRequirements::getProblems([getPHP(), EncoderCron::getInstalledPHP($global['systemRootPath'])]);
foreach ($phpProblems as $phpProblem) {
    $phpWho = $phpProblem['isCLI']
        ? sprintf(__('The command-line PHP %s that runs the encoding queue and the monitor cron'), $phpProblem['phpVersion']) . ' (<code>' . htmlspecialchars($phpProblem['binary'], ENT_QUOTES, 'UTF-8') . '</code>)'
        : sprintf(__('The web server PHP %s'), $phpProblem['phpVersion']);
    ?>
    <div class="alert alert-danger encoderPHPRequirements" role="alert">
        <strong><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <?php echo __('Missing PHP extensions'); ?>:</strong>
        <?php echo $phpWho; ?> <?php echo __('does not have'); ?>
        <strong><?php echo htmlspecialchars(implode(', ', $phpProblem['missing']), ENT_QUOTES, 'UTF-8'); ?></strong>.
        <?php if (!empty($phpProblem['blocking'])) { ?>
            <?php echo __('Videos cannot be encoded until this is fixed.'); ?>
        <?php } else { ?>
            <?php echo __('Some encoder features can fail until this is fixed.'); ?>
        <?php } ?>
        <hr style="margin: 10px 0;">
        <?php echo __('Run this on the server (Ubuntu) as root:'); ?>
        <pre style="margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;"><?php echo htmlspecialchars($phpProblem['installCommand'], ENT_QUOTES, 'UTF-8'); ?></pre>
        <?php if (!empty($phpProblem['enableCommand'])) { ?>
            <?php echo __('If the packages are already installed, enable the extensions:'); ?>
            <pre style="margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;"><?php echo htmlspecialchars($phpProblem['enableCommand'], ENT_QUOTES, 'UTF-8'); ?></pre>
        <?php } ?>
        <?php if (!$phpProblem['isCLI']) { ?>
            <?php echo __('Then restart the web server:'); ?>
            <pre style="margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;">sudo systemctl restart apache2</pre>
        <?php } else { ?>
            <?php echo __('No restart is needed: the next queue and cron runs use the new extensions.'); ?>
        <?php } ?>
    </div>
    <?php
}
require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
try {
    $monitorReport = EncoderMonitor::getStatusReport();
} catch (\Throwable $th) {
    _error_log('monitorStatus: ' . $th->getMessage());
    return;
}
$monitorConfig = EncoderMonitor::getConfig();
$monitorAge = $monitorReport['heartbeatAge'];
$monitorStopped = !$monitorReport['tablesMissing'] && ($monitorAge < 0 || $monitorAge >= $monitorConfig['heartbeatStaleMinutes']);

$monitorInstall = 'sudo ' . getPHP() . ' ' . $global['systemRootPath'] . 'install/installCron.php';
$monitorIssueTexts = [
    EncoderMonitor::ISSUE_UNREACHABLE => __('did not answer. Its alerts are paused for an hour.'),
    EncoderMonitor::ISSUE_NO_ENDPOINT => __('does not receive encoder alerts yet. Update the software of that site.'),
    EncoderMonitor::ISSUE_REJECTED => __('refused the alert. Check the encoder account and its permissions on that site.'),
    EncoderMonitor::ISSUE_EMAIL_FAILED => __('accepted the alert request but could not send the email. Check the SMTP settings on that site.'),
];
?>
<?php if ($monitorReport['tablesMissing']) { ?>
    <div class="alert alert-warning" id="encoderMonitorStatus" role="status">
        <strong><i class="fas fa-heartbeat" aria-hidden="true"></i> <?php echo __('Encoder monitor'); ?>:</strong>
        <?php echo __('Run the pending database update in the Update tab to enable stuck and failed video alerts.'); ?>
        <a href="#monitor" data-monitor-open class="alert-link monitor-open-link"><?php echo __('Open the monitor'); ?> <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
<?php } ?>
<?php if ($monitorStopped || !empty($monitorReport['lastError'])) { ?>
    <div class="alert alert-danger" id="encoderMonitorStatus" role="alert">
        <strong><i class="fas fa-heartbeat" aria-hidden="true"></i> <?php echo __('Encoder monitor'); ?>:</strong>
        <?php if ($monitorStopped && $monitorAge < 0) { ?>
            <?php echo __('The encoder cron is not installed.'); ?>
        <?php } elseif ($monitorStopped) { ?>
            <?php printf(__('The encoder cron has not run for %s minutes.'), intval($monitorAge)); ?>
        <?php } ?>
        <?php if (!empty($monitorReport['lastError'])) { ?>
            <?php printf(__('Its last run failed %s minutes ago:'), intval($monitorReport['lastError']['age'])); ?>
            <code style="display: inline-block; box-sizing: border-box; white-space: normal; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;"><?php echo htmlspecialchars($monitorReport['lastError']['message'], ENT_QUOTES, 'UTF-8'); ?></code>
        <?php } ?>
        <?php echo __('Stuck or failed videos are not detected, and their owners on every site served by this encoder are not notified.'); ?>
        <?php if ($monitorStopped) { ?>
            <hr style="margin: 10px 0;">
            <?php echo __('Run this once on the server as root. In Docker, run it inside the encoder container:'); ?>
            <pre style="margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;"><?php echo htmlspecialchars($monitorInstall, ENT_QUOTES, 'UTF-8'); ?></pre>
            <?php echo __('If it is already installed, check that the cron service is running and that it runs as the web server user, not root.'); ?>
        <?php } ?>
        <a href="#monitor" data-monitor-open class="alert-link monitor-open-link"><?php echo __('Open the monitor'); ?> <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
<?php } ?>
<?php if (!empty($monitorReport['streamerIssues'])) { ?>
    <div class="alert alert-warning encoder-monitor-delivery-notice" role="status">
        <strong><i class="fas fa-envelope" aria-hidden="true"></i> <?php echo __('Encoder alerts'); ?>:</strong>
        <?php echo __('These accounts have unresolved Encoder alert delivery failures from the last 24 hours.'); ?>
        <ul style="margin: 5px 0 0;">
            <?php foreach ($monitorReport['streamerIssues'] as $monitorIssue) {
                $monitorStreamer = new Streamer($monitorIssue['streamers_id']);
                $monitorSite = $monitorStreamer->getSiteURL();
                if (empty($monitorSite)) {
                    $monitorSite = 'Streamer #' . intval($monitorIssue['streamers_id']);
                }
                $monitorText = isset($monitorIssueTexts[$monitorIssue['issue']]) ? $monitorIssueTexts[$monitorIssue['issue']] : $monitorIssueTexts[EncoderMonitor::ISSUE_REJECTED];
                ?>
                <li data-monitor-issue="<?php echo intval($monitorIssue['streamers_id']) . ':' . htmlspecialchars($monitorIssue['version'], ENT_QUOTES, 'UTF-8'); ?>"><strong><?php echo htmlspecialchars($monitorSite, ENT_QUOTES, 'UTF-8'); ?></strong>
                    (<?php echo __('User'); ?>: <?php echo htmlspecialchars($monitorStreamer->getUser(), ENT_QUOTES, 'UTF-8'); ?>)
                    <?php echo $monitorText; ?>
                    <button type="button" class="btn btn-default btn-xs" data-monitor-dismiss
                        data-streamer-id="<?php echo intval($monitorIssue['streamers_id']); ?>"
                        data-issue-version="<?php echo htmlspecialchars($monitorIssue['version'], ENT_QUOTES, 'UTF-8'); ?>"
                        title="<?php echo htmlspecialchars(__('Hide this notice. A new delivery failure will appear again.', true), ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="fas fa-times" aria-hidden="true"></i> <?php echo __('Dismiss notice'); ?>
                    </button>
                </li>
            <?php } ?>
        </ul>
        <a href="#monitor" data-monitor-open class="alert-link monitor-open-link"><?php echo __('Open the monitor'); ?> <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
<?php } ?>
