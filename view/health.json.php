<?php
// Public, read-only monitor snapshot. Keep bootstrap output and diagnostics out of the response.
$healthMethod = $_SERVER['REQUEST_METHOD'] ?? '';
$healthResponse = ['status' => 'stopped', 'minutesSinceLastRun' => null, 'waiting' => 0, 'processing' => 0];
$healthCode = 405;

if (in_array($healthMethod, ['GET', 'HEAD'], true)) {
    $healthCode = 503;
    ob_start();
    try {
        require_once dirname(__DIR__) . '/videos/configuration.php';
        require_once $global['systemRootPath'] . 'objects/Login.php';
        require_once $global['systemRootPath'] . 'objects/EncoderMonitor.php';
        require_once $global['systemRootPath'] . 'objects/Streamer.php';
        require_once $global['systemRootPath'] . 'locale/function.php';
        session_write_close();

        $monitor = EncoderMonitor::getDashboardData(1);
        $report = $monitor['report'];
        $stats = $monitor['stats'];
        $age = $report['heartbeatAge'];
        $staleMinutes = $monitor['config']['heartbeatStaleMinutes'];
        $status = 'stopped';
        if (!$report['tablesMissing'] && $age >= 0 && $age < $staleMinutes) {
            $attention = !empty($monitor['systemChecks']) || !empty($report['lastError'])
                || $stats['errors'] > 0 || !empty($report['streamerIssues']);
            $status = $attention ? 'attention' : 'healthy';
        }
        $healthResponse = [
            'status' => $status,
            'minutesSinceLastRun' => $age < 0 ? null : intval($age),
            'waiting' => intval($stats['waiting']),
            'processing' => intval($stats['processing']),
        ];
        $healthCode = $status === 'stopped' ? 503 : 200;
    } catch (\Throwable $th) {
        if (function_exists('_error_log')) {
            _error_log('health.json: ' . $th->getMessage());
        } else {
            error_log('health.json: could not load the monitor');
        }
    } finally {
        ob_end_clean();
    }
} else {
    header('Allow: GET, HEAD');
}

header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
http_response_code($healthCode);
if ($healthMethod !== 'HEAD') {
    echo json_encode($healthResponse);
}
