<?php
// php tests/login-relogin-own-site-regression.php
// Real Login and Streamer classes; the database, the Configuration row and url_get_contents()
// are stubbed, so no request leaves the machine. When Login::getAllowedResolutions() logs in
// again with a stored streamers row, the row's user and password must go only to that row's
// own site (or to $global['forceStreamerSiteURL']), never to the first row, the request or
// the session site.
if (PHP_SAPI !== 'cli') { exit(1); }

class ObjectYPT {
    public static $rows = [];
    protected $id;
    public function __construct($id) {
        foreach (self::$rows[$id] ?? [] as $key => $value) { $this->$key = $value; }
    }
    public function save() {
        if (empty($this->id)) { $this->id = count(self::$rows) + 1; }
        self::$rows[$this->id] = get_object_vars($this);
        return $this->id;
    }
}
class Configuration {
    public function getAllowedStreamersURL() { return ''; }
    public function getDefaultPriority() { return 6; }
    public function getVersion() { return '8.2'; }
}
// Answers Streamer::getFirst() (query) and Streamer::get($user, $siteURL) (prepared statement).
class ReloginTestDatabase {
    public $errno = 0, $error = '';
    private $params = [];
    private $first = false;
    public function query($sql) { $this->first = true; return $this; }
    public function prepare($sql) { $this->first = false; return $this; }
    public function bind_param($types, ...$params) { $this->params = $params; return true; }
    public function execute() { return true; }
    public function get_result() { return $this; }
    public function fetch_assoc() {
        if ($this->first) { return reset(ObjectYPT::$rows) ?: null; }
        foreach (ObjectYPT::$rows as $row) {
            if ($row['user'] === $this->params[0] && strcasecmp($row['siteURL'], $this->params[1]) === 0) { return $row; }
        }
        return null;
    }
    public function free() {}
    public function close() {}
}

function getExternalHttpUrlForShell($url, $context = '') { return $url; }
function getSelfUserAgent() { return 'AVideoEncoder regression'; }
function remove_utf8_bom($text) { return $text; }
function encryptPassword($password, $streamerURL) { return 'encoded-' . $password; }
function isCommandLineInterface() { return true; }
function addLastSlash($word) { return substr($word, -1) === '/' ? $word : $word . '/'; }
function _session_start() {}
function json_error() { return json_last_error_msg(); }
function _error_log($message) { error_log($message); }
function _sys_get_temp_dir() { return $GLOBALS['reloginTestDir']; }
function url_get_contents($url, $context = '', $timeout = 0) {
    if (strpos($url, 'https://search.avideo.com/verify.php') === 0) { return '{"verified":true}'; }
    if (is_file($url)) { return file_get_contents($url); }
    $GLOBALS['reloginTestRequests'][] = $url;
    return json_encode(['isLogged' => true, 'canUpload' => true, 'isAdmin' => false, 'user' => 'bob',
        'pass' => 'renewed-b', 'allowedResolutions' => [480, 720]]);
}

$checks = 0;
function expectRelogin($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
function resetRelogin() {
    global $_runLogin;
    $_runLogin = [];
    $_SESSION = [];
    $_REQUEST = [];
    $GLOBALS['reloginTestRequests'] = [];
}
function expectOnlyLoginTo($site, $case) {
    $requests = $GLOBALS['reloginTestRequests'];
    expectRelogin(count($requests) === 1, "$case: exactly one login request must be sent (got " . count($requests) . ')');
    expectRelogin(strpos($requests[0], $site . 'login?') === 0, "$case: the login must go to $site, not " . strtok($requests[0], '?'));
    expectRelogin(strpos($requests[0], 'user=bob') !== false && strpos($requests[0], 'stored-pass-b') !== false,
        "$case: the login must carry row B's own user and password");
}

$reloginTestDir = sys_get_temp_dir() . '/login-relogin-own-site-' . bin2hex(random_bytes(6));
$testLog = $reloginTestDir . '/test.log';
$previousLog = ini_get('error_log');
$failure = null;
$_COOKIE = [];
try {
    // Login.php loads ../videos/configuration.php, so run a copy beside an empty one.
    mkdir($reloginTestDir . '/objects', 0700, true);
    mkdir($reloginTestDir . '/videos', 0700);
    ini_set('error_log', $testLog);
    file_put_contents($reloginTestDir . '/videos/configuration.php', "<?php\n");
    foreach (['Login.php', 'Streamer.php'] as $file) {
        copy(dirname(__DIR__) . '/objects/' . $file, $reloginTestDir . '/objects/' . $file);
    }
    file_put_contents($reloginTestDir . '/objects/Configuration.php', "<?php\n");
    $global = ['tablesPrefix' => '', 'mysqli' => new ReloginTestDatabase()];
    require $reloginTestDir . '/objects/Login.php';

    // Two independent Streamers on one Encoder; row A is the first in the table.
    ObjectYPT::$rows = [
        1 => ['id' => 1, 'siteURL' => 'https://site-a.invalid/', 'user' => 'alice', 'pass' => 'stored-pass-a', 'isAdmin' => 0, 'priority' => 6],
        2 => ['id' => 2, 'siteURL' => 'https://site-b.invalid/', 'user' => 'bob', 'pass' => 'stored-pass-b', 'isAdmin' => 0, 'priority' => 6],
    ];

    // (a) CLI worker: no request, no session. Row B logs in on site B, never on site A.
    resetRelogin();
    $resolutions = Login::getAllowedResolutions(2);
    expectOnlyLoginTo('https://site-b.invalid/', 'CLI worker');
    expectRelogin($resolutions === [480, 720], 'CLI worker: the re-login returns the allowed resolutions');
    expectRelogin($_SESSION['login']->streamers_id === 2, 'CLI worker: the session belongs to row B');
    expectRelogin(Login::getSessionStreamerURL() === 'https://site-b.invalid/', 'CLI re-login keeps the row site in the session');
    expectRelogin(ObjectYPT::$rows[2]['pass'] === 'renewed-b' && ObjectYPT::$rows[1]['pass'] === 'stored-pass-a',
        'CLI worker: only row B gets the renewed password');

    // (b) Web request naming site A, and a session that is not logged in on site A.
    ObjectYPT::$rows[2]['pass'] = 'stored-pass-b';
    resetRelogin();
    $_REQUEST['webSiteRootURL'] = 'https://site-a.invalid/';
    $_SESSION['login'] = (object) ['isLogged' => false, 'streamer' => 'https://site-a.invalid/'];
    Login::getAllowedResolutions(2);
    expectOnlyLoginTo('https://site-b.invalid/', 'Request and session for site A');

    // (c) A logged-in session with allowedResolutions sends no request at all.
    resetRelogin();
    $_SESSION['login'] = (object) ['isLogged' => true, 'streamers_id' => 2, 'allowedResolutions' => [360]];
    expectRelogin(Login::getAllowedResolutions(2) === [360] && $GLOBALS['reloginTestRequests'] === [],
        'A logged-in session keeps its allowedResolutions without a new login');

    // (d) forceStreamerSiteURL still wins over the row's address.
    ObjectYPT::$rows[2]['pass'] = 'stored-pass-b';
    resetRelogin();
    $global['forceStreamerSiteURL'] = 'https://forced.invalid/';
    Login::getAllowedResolutions(2);
    expectOnlyLoginTo('https://forced.invalid/', 'forceStreamerSiteURL');
    unset($global['forceStreamerSiteURL']);

    // (e) An unknown row sends nothing.
    resetRelogin();
    expectRelogin(Login::getAllowedResolutions(99) === null && $GLOBALS['reloginTestRequests'] === [],
        'An unknown streamers_id sends no login');

    // The first permission check can restore a session before the upload page renders.
    resetRelogin();
    $_REQUEST['webSiteRootURL'] = 'https://site-a.invalid/';
    $_COOKIE = ['encoder_user' => 'bob', 'encoder_pass' => 'stored-pass-b', 'encoder_aVideoURL' => 'https://site-b.invalid'];
    $global += ['systemRootPath' => dirname(__DIR__) . '/', 'webSiteRootURL' => 'https://encoder.invalid/',
        'webSiteRootPath' => '/', 'allowed' => ['mp4']];
    $streamerURL = Streamer::getStreamerURL();
    ob_start();
    include dirname(__DIR__) . '/view/index.header.php';
    $header = ob_get_clean();
    expectOnlyLoginTo('https://site-b.invalid/', 'Cookie login');
    expectRelogin(Login::canUpload() && Login::getSessionStreamerURL() === 'https://site-b.invalid/'
        && strpos($header, 'src="https://site-b.invalid/view/js/script.js"') !== false,
        'Cookie login selects the restored site before loading scripts');
    $_COOKIE = [];

    resetRelogin();
    Login::run('bob', 'stored-pass-b', 'https://https://site-b.invalid/studio', true);
    expectRelogin(Login::getSessionStreamerURL() === 'https://site-b.invalid/studio/'
        && Login::getSessionStreamerURL() === Login::getStreamerURL(), 'Both getters use the normalized login URL without a request override');
} catch (Throwable $th) {
    $failure = $th;
} finally {
    ini_set('error_log', (string) $previousLog);
    foreach (['/objects', '/videos', ''] as $dir) {
        foreach (glob($reloginTestDir . $dir . '/*') as $file) { if (is_file($file)) { unlink($file); } }
        rmdir($reloginTestDir . $dir);
    }
}
if ($failure) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . PHP_EOL);
    exit(1);
}
echo "PASS: $checks re-login own site checks\n";
