<?php
// php tests/streamer-redirect-regression.php [encoder root]
// Real Streamer::requestSiteJSON() classification and Encoder recovery mapping; only the
// curl call is replaced, so no request leaves the machine.
if (PHP_SAPI !== 'cli') { exit(1); }
class ObjectYPT {
    public static $rows = [];
    public function __construct($id) { $this->load($id); }
    private function table() { return $this instanceof Streamer ? 'streamers' : 'encoder_queue'; }
    protected function load($id) {
        if (!isset(self::$rows[$this->table()][$id])) { return false; }
        foreach (self::$rows[$this->table()][$id] as $key => $value) { $this->$key = $value; }
        return true;
    }
    public function save() { self::$rows[$this->table()][$this->id] = get_object_vars($this); return $this->id; }
}
class Configuration { public function getVersion() { return '8.2'; } }
class Login {}
class Format {
    public function __construct($id) {}
    public function getExtension_from() { return 'mp4'; }
}
$global = ['systemRootPath' => rtrim($argv[1] ?? dirname(__DIR__), '/\\') . '/',
    'docker_vars' => __DIR__ . '/nonexistent-docker-vars', 'allowPrivateNetworkURLs' => true, 'webSiteRootURL' => 'https://encoder.invalid/'];
require_once $global['systemRootPath'] . 'objects/Encoder.php';

class RedirectStreamerFixture extends Streamer {
    public static $reply = ['', 0, false];
    public static $calls = [];
    protected function executeSiteRequest($url, #[\SensitiveParameter] array $options) {
        self::$calls[] = [$url, $options];
        return self::$reply;
    }
    public function request($endpoint, $fields) { return $this->requestSiteJSON($endpoint, $fields); }
}
class RedirectEncoderFixture extends Encoder {
    protected function requestJobStatus($withCredentials = false) {
        $vars = json_decode($this->getReturn_vars());
        return (new RedirectStreamerFixture($this->getStreamers_id()))
            ->getJobStatus($vars->videos_id ?? 0, $vars->video_id_hash ?? '', $withCredentials);
    }
}
$checks = 0;
function expectRedirect($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
$redirectMessage = 'The site answered with a redirect. Check the site URL configured in the Encoder (http/https, www) and any login/CSRF protection or proxy in front of the site.';
$testLog = tempnam(sys_get_temp_dir(), 'streamer-redirect-test-');
ini_set('error_log', $testLog);
ob_start(); // _error_log() also echoes on the CLI.
$failure = null;
try {
    ObjectYPT::$rows['streamers'][1] = ['id' => 1, 'user' => 'alice-account', 'siteURL' => 'https://site.invalid/', 'pass' => 'SAVED-TOKEN'];
    $streamer = new RedirectStreamerFixture(1);
    $fields = ['user' => 'alice-account', 'pass' => 'P@ss-SECRET', 'encodedPass' => 0];

    foreach ([301, 302, 307, 308] as $status) {
        file_put_contents($testLog, '');
        RedirectStreamerFixture::$reply = ['<html>moved</html>', $status,
            'https://user:pw@new.invalid:8443/login/form?token=QUERY-SECRET&pass=P@ss-SECRET#FRAG-SECRET'];
        $response = $streamer->request('objects/login.json.php', $fields);
        expectRedirect(is_object($response) && $response->error === true && $response->code === 'streamer_redirected'
            && $response->retryable === false, "HTTP {$status} is streamer_redirected and not retryable");
        expectRedirect(count(get_object_vars($response)) === 3, "HTTP {$status} response carries no redirect target or status");
        $log = file_get_contents($testLog);
        $lines = array_values(array_filter(explode("\n", trim($log)), function ($line) { return strpos($line, 'redirected') !== false; }));
        expectRedirect(count($lines) === 1, "HTTP {$status} writes exactly one redirect log line");
        expectRedirect(strpos($lines[0], 'streamers_id=1 endpoint=objects/login.json.php') !== false
            && strpos($lines[0], "status={$status}") !== false
            && strpos($lines[0], 'target=new.invalid:8443/login/form') !== false, "HTTP {$status} log has endpoint, status and host:port/path");
        foreach (['QUERY-SECRET', 'token=', '?', 'FRAG-SECRET', '#', 'user:pw', 'pw@', 'P@ss-SECRET', 'alice-account', 'SAVED-TOKEN', 'encodedPass'] as $leak) {
            expectRedirect(strpos($log, $leak) === false, "HTTP {$status} log omits " . $leak);
        }
    }
    $options = end(RedirectStreamerFixture::$calls)[1];
    expectRedirect($options[CURLOPT_FOLLOWLOCATION] === false && $options[CURLOPT_PROTOCOLS] === CURLPROTO_HTTPS
        && $options[CURLOPT_SSL_VERIFYPEER] === true && $options[CURLOPT_SSL_VERIFYHOST] === 2
        && $options[CURLOPT_CONNECTTIMEOUT] === 10 && $options[CURLOPT_TIMEOUT] === 30, 'redirects are still not followed; curl options unchanged');

    file_put_contents($testLog, '');
    RedirectStreamerFixture::$reply = ['', 302, "https://new.invalid/p\r\nInjected: x\t/" . str_repeat('a', 5000)];
    $streamer->request('objects/login.json.php', $fields);
    $log = file_get_contents($testLog);
    expectRedirect(strpos($log, 'target=new.invalid/p') !== false && substr_count(trim($log), "\n") === 0
        && strpbrk(trim($log), "\r\t") === false && strpos($log, 'Injected: ') === false, 'redirect target cannot inject log lines');
    expectRedirect(strlen($log) < 600, 'redirect target is length-capped in the log');
    RedirectStreamerFixture::$reply = ['', 302, false];
    expectRedirect($streamer->request('objects/login.json.php', $fields)->code === 'streamer_redirected', 'redirect without Location is still streamer_redirected');

    $expect = [
        404 => ['status_endpoint_unavailable', null],
        429 => ['authentication_throttled', true],
        500 => ['streamer_unavailable', true],
        503 => ['streamer_unavailable', true],
        0 => ['streamer_unavailable', true],
    ];
    foreach ($expect as $status => list($code, $retryable)) {
        RedirectStreamerFixture::$reply = ['', $status, false];
        $response = $streamer->request('objects/login.json.php', $fields);
        expectRedirect($response->code === $code && ($response->retryable ?? null) === $retryable, "HTTP {$status} keeps {$code}");
    }
    RedirectStreamerFixture::$reply = ['{"isLogged":true,"user":"alice-account"}', 200, false];
    $response = $streamer->request('objects/login.json.php', $fields);
    expectRedirect(is_object($response) && $response->isLogged === true && !isset($response->code), 'HTTP 200 JSON is returned unchanged');
    foreach ([401, 403, 400, 204] as $status) {
        RedirectStreamerFixture::$reply = ['{"isLogged":true}', $status, false];
        expectRedirect($streamer->request('objects/login.json.php', $fields) === false, "HTTP {$status} still returns false");
    }

    // refreshAuthentication() shows the fixed redirect text, never a password prompt.
    RedirectStreamerFixture::$reply = ['', 302, 'https://new.invalid/login'];
    $result = $streamer->refreshAuthentication('typed-password');
    expectRedirect($result['error'] && empty($result['authentication_required']) && $result['msg'] === $redirectMessage, 'renewal on redirect shows the redirect message');
    expectRedirect(strpos(json_encode($result), 'new.invalid') === false, 'renewal response does not expose the redirect target');
    RedirectStreamerFixture::$reply = ['', 0, false];
    expectRedirect(refreshMsg($streamer) === 'Could not verify access to the site. Try again later.', 'renewal on network failure keeps its message');
    RedirectStreamerFixture::$reply = ['{"isLogged":false}', 200, false];
    expectRedirect(!empty($streamer->refreshAuthentication()['authentication_required']), 'renewal on rejected login still asks for the password');

    // Job destination check and automatic recovery: terminal, fixed message, no target stored.
    expectRedirect(Encoder::getRecoveryMessage('streamer_redirected', 7) === 'Video #7: ' . $redirectMessage, 'recovery message is the fixed generic text');
    ObjectYPT::$rows['encoder_queue'][5] = ['id' => 5, 'streamers_id' => 1, 'status' => 'error', 'status_obs' => 'old',
        'return_vars' => json_encode(['videos_id' => 7, 'video_id_hash' => 'h308']), 'retry_count' => 0, 'formats_id' => 1,
        'downloadedFileName' => '', 'fileURI' => ''];
    RedirectStreamerFixture::$reply = ['', 308, 'https://new.invalid:8443/secret-path?q=1'];
    RedirectStreamerFixture::$calls = [];
    $destination = (new RedirectEncoderFixture(5))->checkJobDestination();
    expectRedirect($destination->error && $destination->code === 'streamer_redirected' && $destination->retryable === false
        && $destination->msg === 'Video #7: ' . $redirectMessage, 'destination check maps the redirect to a terminal configuration error');
    expectRedirect(RedirectStreamerFixture::$calls[0][0] === 'https://site.invalid/objects/aVideoEncoderStatus.json.php', 'status check posts to the configured site');
    expectRedirect((new RedirectEncoderFixture(5))->recoverJobAutomatically() === false, 'automatic recovery stops on a redirect');
    $row = ObjectYPT::$rows['encoder_queue'][5];
    $vars = json_decode($row['return_vars']);
    expectRedirect($vars->recovery->code === 'streamer_redirected' && $vars->recovery->terminal === true, 'recovery state is terminal streamer_redirected');
    // The existing hash and a generated Unix timestamp can legitimately contain "308".
    expectRedirect($vars->video_id_hash === 'h308' && is_int($vars->recovery->next_attempt_at)
        && $vars->recovery->next_attempt_at !== 308, 'job retains its hash and a numeric retry time distinct from the HTTP status');
    unset($vars->video_id_hash, $vars->recovery->next_attempt_at);
    $row['return_vars'] = $vars;
    expectRedirect(strpos(json_encode($row), 'new.invalid') === false && strpos(json_encode($row), '308') === false, 'job stores neither redirect target nor status');
    expectRedirect($row['status_obs'] === 'Video #7: ' . $redirectMessage, 'status_obs shows the fixed message');
    expectRedirect(Encoder::getRecoveryMessage($vars->recovery->code, 7) === 'Video #7: ' . $redirectMessage, 'queue/status views show the fixed message');

    RedirectStreamerFixture::$reply = ['', 503, false];
    $destination = (new RedirectEncoderFixture(5))->checkJobDestination();
    expectRedirect($destination->code === 'streamer_unavailable' && $destination->retryable === true, 'site errors stay retryable');

    foreach (['en_US', 'pt_BR'] as $locale) {
        $t = [];
        require $global['systemRootPath'] . 'locale/' . $locale . '.php';
        $message = Encoder::getRecoveryMessage('streamer_redirected', PHP_INT_MAX);
        expectRedirect(isset($t[$redirectMessage]) && $message === __('Video') . ' #' . PHP_INT_MAX . ': ' . $t[$redirectMessage]
            && strlen($message) <= 200, "{$locale} redirect message fits status_obs with the full video prefix");
    }
} catch (Throwable $error) {
    $failure = $error;
}
ob_end_clean();
@unlink($testLog);
function refreshMsg($streamer) { return $streamer->refreshAuthentication()['msg']; }
if ($failure) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . PHP_EOL);
    exit(1);
}
echo "PASS: {$checks} streamer redirect checks" . PHP_EOL;
