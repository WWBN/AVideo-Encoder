<?php
// php tests/videos-list-to-live-session-site-regression.php
// Runs the real view/videosListToLive.php, Login and Streamer classes in child processes, with the
// database, the Configuration row and url_get_contents() stubbed. The session must belong to the
// requested site. An accepted request stops at "cannot stream", so FFmpeg is never reached.
if (PHP_SAPI !== 'cli') { exit(1); }

if (($argv[1] ?? '') === '--child') {
    $case = json_decode(base64_decode($argv[3]), true);
    $_COOKIE = [];
    $_SESSION = [];
    if (isset($case['session'])) {
        $_SESSION['login'] = (object) ['isLogged' => true, 'canStream' => !empty($case['canStream']), 'streamer' => $case['session']];
    }
    $_REQUEST = ['playlists_id' => 7, 'APISecret' => 'test', 'webSiteRootURL' => $case['requested']] + ($case['request'] ?? []);
    $GLOBALS['childCase'] = $case;
    if (!empty($case['loginCancelled'])) {
        // Login::run() returns false and leaves the session of another account on the same site.
        class Login {
            public static function run($user, $pass, $site, $encoded, &$loginError = null) { return false; }
            public static function isLogged() { return true; }
            public static function isSessionFromSite($site) { return true; }
            public static function canStream() { return false; }
        }
    }
    require $argv[2] . '/view/videosListToLive.php';
    exit;
}

$configuration = <<<'CONFIG'
<?php
class ObjectYPT {
    public function __construct($id) {}
}
class Configuration {
    public function getAllowedStreamersURL() { return $GLOBALS['childCase']['allowed'] ?? ''; }
}
// Unless a registration is specified, let the request reach the session check.
class SessionSiteTestDatabase {
    public $num_rows = 1;
    public function prepare($sql) { return $this; }
    public function bind_param($types, ...$params) {
        if (isset($GLOBALS['childCase']['registered'])) {
            $this->num_rows = (int) (strcasecmp($GLOBALS['childCase']['registered'], $params[0]) === 0);
        }
        return true;
    }
    public function execute() { return true; }
    public function store_result() { return true; }
    public function close() {}
}
function get_domain($url) { return parse_url($url, PHP_URL_HOST); }
function make_path($path) {}
function addLastSlash($word) { return $word . (substr($word, -1) === '/' ? '' : '/'); }
function getExternalHttpUrlForShell($url, $context = '') { return $url; }
function getSelfUserAgent() { return 'AVideoEncoder regression'; }
function remove_utf8_bom($text) { return $text; }
function isCommandLineInterface() { return true; }
function _session_start() {}
function _error_log($message) { error_log($message); }
function url_get_contents($url, $context = '') { return json_encode($GLOBALS['childCase']['answer'] ?? ['isLogged' => false]); }
$global = ['tablesPrefix' => '', 'mysqli' => new SessionSiteTestDatabase(), 'systemRootPath' => dirname(__DIR__) . '/'];
$global['forceStreamerSiteURL'] = $GLOBALS['childCase']['forced'] ?? '';
CONFIG;

$site = 'https://videos.invalid/';
$credentials = ['user' => 'alice', 'pass' => 'secret'];
// [name, expected message, case]. "cannot stream" means the site and login checks passed.
$cases = [
    ['another host', 'Could not login', ['requested' => $site, 'session' => 'https://other.invalid/', 'canStream' => true]],
    ['another path', 'Could not login', ['requested' => $site . 'one/', 'session' => $site . 'two/', 'canStream' => true]],
    ['another path letter case', 'Could not login', ['requested' => $site . 'one/', 'session' => $site . 'One/', 'canStream' => true]],
    ['another port', 'Could not login', ['requested' => $site, 'session' => 'https://videos.invalid:8443/', 'canStream' => true]],
    ['non-default HTTPS port 80', 'Could not login', ['requested' => $site, 'session' => 'https://videos.invalid:80/']],
    ['non-default HTTP port 443', 'Could not login', ['requested' => 'http://videos.invalid:443/', 'session' => $site]],
    ['query in request', 'Could not login', ['requested' => $site . '?page=1', 'session' => $site]],
    ['fragment in session', 'Could not login', ['requested' => $site, 'session' => $site . '#section']],
    ['different index path', 'Could not login', ['requested' => $site, 'session' => $site . 'index.php/']],
    ['different path encoding', 'Could not login', ['requested' => $site . 'One/', 'session' => $site . '%4Fne/']],
    ['a host that only starts the same', 'Could not login', ['requested' => $site, 'session' => 'https://videos.invalid.other.invalid/', 'canStream' => true]],
    ['a session without site', 'Could not login', ['requested' => $site, 'session' => false, 'canStream' => true]],
    ['no session', 'Could not login', ['requested' => $site]],
    ['another site with justLogin', 'Could not login', ['requested' => $site, 'session' => 'https://other.invalid/', 'canStream' => true,
        'request' => $credentials + ['justLogin' => 1]]],
    ['a site outside the allowlist', 'Streamer URL is not allowed', ['requested' => 'https://other.invalid/', 'session' => 'https://other.invalid/',
        'canStream' => true, 'allowed' => $site]],
    ['the same site', 'cannot stream', ['requested' => $site, 'session' => $site, 'allowed' => $site]],
    ['http session, https request', 'cannot stream', ['requested' => $site, 'session' => 'http://videos.invalid/', 'allowed' => $site]],
    ['https session, http request', 'cannot stream', ['requested' => 'http://videos.invalid/', 'session' => $site, 'allowed' => $site]],
    ['no trailing slash in the request', 'cannot stream', ['requested' => 'https://videos.invalid', 'session' => $site]],
    ['no trailing slash in the session', 'cannot stream', ['requested' => $site . 'one/', 'session' => $site . 'one']],
    ['host letter case', 'cannot stream', ['requested' => 'https://Videos.Invalid/', 'session' => $site, 'registered' => $site]],
    ['no registration for request scheme', 'Streamer URL is not allowed', ['requested' => 'http://videos.invalid/', 'session' => $site, 'registered' => $site]],
    ['same forced site', 'cannot stream', ['requested' => $site, 'session' => $site, 'forced' => $site]],
    ['forced URL cannot replace session identity', 'Could not login', ['requested' => $site, 'session' => 'https://second.invalid/', 'forced' => $site]],
    ['same encoded path', 'cannot stream', ['requested' => $site . 'My%20Site/', 'session' => $site . 'My%20Site']],
    ['same IDN in ASCII', 'cannot stream', ['requested' => 'https://xn--bcher-kva.invalid/', 'session' => 'http://XN--BCHER-KVA.invalid/']],
    ['same custom port', 'cannot stream', ['requested' => 'https://videos.invalid:8443/', 'session' => 'http://videos.invalid:8443/']],
    ['both default ports', 'cannot stream', ['requested' => 'http://videos.invalid:80/', 'session' => 'https://videos.invalid:443/']],
    ['default port', 'cannot stream', ['requested' => $site, 'session' => 'https://videos.invalid:443/']],
    ['a second Streamer', 'cannot stream', ['requested' => 'https://second.invalid/', 'session' => 'https://second.invalid/']],
    // Credentials in the request replace a session of another site.
    ['credentials for the requested site', 'cannot stream', ['requested' => $site, 'session' => 'https://other.invalid/', 'canStream' => true,
        'request' => $credentials, 'answer' => ['isLogged' => true, 'canStream' => false]]],
    ['refused credentials', 'Could not login', ['requested' => $site, 'session' => $site, 'canStream' => true, 'request' => $credentials]],
    ['cancelled login with a session on the same site', 'Could not login', ['requested' => $site, 'session' => $site,
        'loginCancelled' => true, 'request' => $credentials]],
];

$root = dirname(__DIR__);
$testDir = sys_get_temp_dir() . '/videos-list-to-live-' . bin2hex(random_bytes(6));
$failures = [];
try {
    foreach (['', '/objects', '/videos', '/view'] as $dir) { mkdir($testDir . $dir, 0700); }
    file_put_contents($testDir . '/videos/configuration.php', $configuration);
    file_put_contents($testDir . '/objects/Encoder.php', "<?php\n");
    file_put_contents($testDir . '/objects/Configuration.php', "<?php\n");
    foreach (['objects/Login.php', 'objects/Streamer.php', 'view/videosListToLive.php'] as $file) {
        copy($root . '/' . $file, $testDir . '/' . $file);
    }
    // Call the helper directly because isLogged() short-circuits the view for empty sessions.
    require $testDir . '/objects/Login.php';
    $sessionChecks = 0;
    set_error_handler(static function ($level, $message) { throw new ErrorException($message, 0, $level); });
    try {
        foreach ([[], ['login' => false], ['login' => ''], ['login' => []], ['login' => new stdClass()],
            ['login' => (object) ['streamer' => []]], ['login' => (object) ['streamer' => new stdClass()]]] as $session) {
            $_SESSION = $session;
            if (Login::isSessionFromSite($site)) {
                $failures[] = 'Missing or malformed session data must not match a site';
            }
            ++$sessionChecks;
        }
    } finally {
        restore_error_handler();
    }
    foreach ($cases as [$name, $expected, $case]) {
        // allow_url_fopen=0: without the site check the view would go on and fetch the site logo
        $command = [PHP_BINARY, '-d', 'allow_url_fopen=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'error_log=' . $testDir . '/videos/test.log', __FILE__, '--child', $testDir, base64_encode(json_encode($case))];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $answer = json_decode($output);
        if ($exitCode !== 0 || ($answer->msg ?? null) !== $expected || empty($answer->error)) {
            $failures[] = "$name (exit $exitCode): expected \"$expected\", got \"" . ($answer->msg ?? trim($output)) . '"';
        }
    }
} finally {
    foreach (['/objects', '/videos', '/view', ''] as $dir) {
        foreach (glob($testDir . $dir . '/*') as $file) { if (is_file($file)) { unlink($file); } }
        rmdir($testDir . $dir);
    }
}
if ($failures) {
    fwrite(STDERR, 'FAIL: ' . implode(PHP_EOL . 'FAIL: ', $failures) . PHP_EOL);
    exit(1);
}
echo 'PASS: ' . count($cases) . " videosListToLive view checks and $sessionChecks session checks\n";
