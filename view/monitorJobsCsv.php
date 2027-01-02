<?php
require_once dirname(__DIR__) . '/videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/Login.php';
require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
require_once $global['systemRootPath'] . 'objects/Streamer.php';
require_once $global['systemRootPath'] . 'locale/function.php';

if (!Login::isAdmin()) {
    http_response_code(403);
    _error_log('monitorJobsCsv: permission denied');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
if (!isEncoderAdminCSRFTokenValid()) {
    http_response_code(403);
    _error_log('monitorJobsCsv: invalid or missing csrfToken');
    exit;
}
session_write_close();

// Text cells that a spreadsheet could run as a formula get a leading quote.
function monitorCsvCell($value)
{
    $value = (string) $value;
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $value = "'" . $value;
    }
    return '"' . str_replace('"', '""', $value) . '"';
}
function monitorCsvLine(array $cells)
{
    return implode(',', $cells) . "\r\n";
}

try {
    $monitor = EncoderMonitor::getDashboardData();
} catch (\Throwable $th) {
    _error_log('monitorJobsCsv: ' . $th->getMessage());
    http_response_code(500);
    exit;
}

$reasonLabels = [
    EncoderMonitor::REASON_DOWNLOAD => __('Download failed', true),
    EncoderMonitor::REASON_CONVERSION => __('Conversion failed', true),
    EncoderMonitor::REASON_TRANSFER => __('Transfer failed', true),
    EncoderMonitor::REASON_WORKER => __('Worker stopped', true),
    EncoderMonitor::REASON_NO_VIDEO => __('Video not found on the site', true),
    EncoderMonitor::REASON_UNKNOWN => __('Unknown error', true),
];
$hosts = [];
$text = function ($value) {
    return monitorCsvCell($value);
};

$out = "\xEF\xBB\xBF" . monitorCsvLine(array_map($text, [
    'ID', 'Title', 'Site', 'Status', 'Failure reason', 'Minutes in state', 'Alerts sent', 'Last alert result',
]));
foreach ($monitor['jobs'] as $job) {
    $sid = intval($job['streamers_id']);
    if (!isset($hosts[$sid])) {
        $url = (string) (new Streamer($sid))->getSiteURL();
        $host = parse_url($url, PHP_URL_HOST);
        $hosts[$sid] = $host ? $host : ($url !== '' ? $url : 'Streamer #' . $sid);
    }
    $reason = '';
    if ($job['group'] === EncoderMonitor::GROUP_ERROR) {
        $key = EncoderMonitor::getErrorReason((string) ($job['status_obs'] ?? ''));
        $reason = $reasonLabels[$key] ?? $reasonLabels[EncoderMonitor::REASON_UNKNOWN];
    }
    $result = (string) $job['last_result'];
    $resultLabel = '';
    if ($result !== '') {
        $resultLabel = $result === 'sent' ? __('Delivered', true) : (strpos($result, 'failed') === 0 ? __('Not accepted', true) : __('Skipped', true));
    }
    $title = $job['title'] !== null && $job['title'] !== '' ? $job['title'] : __('Untitled', true);
    $out .= monitorCsvLine([
        intval($job['id']),
        $text($title),
        $text($hosts[$sid]),
        $text(__(ucfirst((string) $job['status']), true)),
        $text($reason),
        intval($job['minutes']),
        intval($job['alerts_sent']),
        $text($resultLabel),
    ]);
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="monitor-jobs-' . date('Ymd-Hi') . '.csv"');
header('Cache-Control: no-store');
echo $out;
