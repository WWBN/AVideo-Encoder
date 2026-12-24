<?php
// php tests/encoder-job-settings-http-regression.php
// Exercise the real cURL fallback with a local 503 response followed by valid settings.
if (PHP_SAPI !== 'cli') { exit(1); }

if (($argv[1] ?? '') === '--client') {
    class Streamer {
        public function __construct($id) {}
        public function getId() { return 1; }
        public function getSiteURL() { return $GLOBALS['site']; }
    }
    $site = 'http://127.0.0.1:' . (int) $argv[2] . '/';
    $global = ['webSiteRootURL' => 'https://encoder.invalid/', 'allowPrivateNetworkURLs' => true];
    require dirname(__DIR__) . '/objects/functions.php';
    $failed = getAdvancedCustomizedObjectData(1);
    $retry = getAdvancedCustomizedObjectData(1);
    if ($failed !== null || empty($retry->autoConvertToMp4) || getAdvancedCustomizedObjectData(1) !== $retry) {
        throw new RuntimeException('A JSON HTTP error must leave the job cache empty for the next successful response');
    }
    exit(0);
}

$server = stream_socket_server('tcp://127.0.0.1:0');
$port = parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT);
$process = proc_open([PHP_BINARY, '-d', 'allow_url_fopen=0', __FILE__, '--client', $port], [], $pipes);
try {
    foreach (['503 Service Unavailable' => '{"message":"Try again later"}', '200 OK' => '{"autoConvertToMp4":true}'] as $status => $body) {
        $client = @stream_socket_accept($server, 5);
        if (!$client) { throw new RuntimeException("Missing settings request for $status"); }
        while (($line = fgets($client)) !== false && trim($line) !== '') {
            // Consume the request headers before replying.
        }
        fwrite($client, "HTTP/1.1 $status\r\nContent-Type: application/json\r\nConnection: close\r\n\r\n$body");
        fclose($client);
    }
} finally {
    fclose($server);
    $result = proc_close($process);
}
if ($result !== 0) { throw new RuntimeException('Job settings request failed'); }
echo "PASS: job settings retry after a JSON HTTP error and cache the successful response\n";
