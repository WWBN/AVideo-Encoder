<?php
// php tests/login-refused-site-privileges-regression.php
// Real Login and Streamer classes; the database, the Configuration row and url_get_contents()
// are stubbed, so no request leaves the machine. Encoder admin, Streamer admin and upload
// permission must come only from a login that has a local streamers row (GHSA-pqrj-5c7x-mr7r).
if (PHP_SAPI !== 'cli') { exit(1); }

class ObjectYPT {
    public static $rows = [];
    public static $failInsert = false;
    protected $id;
    public function __construct($id) {
        foreach (self::$rows[$id] ?? [] as $key => $value) { $this->$key = $value; }
    }
    public function save() {
        if (empty($this->id)) {
            if (self::$failInsert) { return false; }
            $this->id = count(self::$rows) + 1;
        }
        self::$rows[$this->id] = get_object_vars($this);
        return $this->id;
    }
}
class Configuration {
    public static $allowedStreamersURL = '';
    public function getAllowedStreamersURL() { return self::$allowedStreamersURL; }
    public function getDefaultPriority() { return 6; }
    public function getVersion() { return '8.2'; }
}
require_once __DIR__ . '/streamer-password-database.php';
class LoginTestDatabase extends StreamerPasswordDatabase {
    public $errno = 0, $error = '';
    private $params = [];
    public function prepare($sql) { return strpos($sql, 'UPDATE ') === 0 ? parent::prepare($sql) : $this; }
    public function bind_param($types, ...$params) { $this->params = $params; return true; }
    public function execute() { return true; }
    public function get_result() { return $this; }
    public function fetch_assoc() {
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
function _session_start() {}
function json_error() { return json_last_error_msg(); }
function _error_log($message) { error_log($message); }
function _sys_get_temp_dir() { return $GLOBALS['loginTestDir']; }
function url_get_contents($url, $context = '', $timeout = 0) {
    if (strpos($url, 'https://search.avideo.com/verify.php') === 0) { return '{"verified":true}'; }
    if (is_file($url)) { return file_get_contents($url); }
    $GLOBALS['loginTestRequests'][] = $url;
    return $GLOBALS['loginTestAnswer'];
}

$checks = 0;
function expectLogin($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
function runLogin($site, $answer) {
    unset($_SESSION['login']);
    $GLOBALS['loginTestRequests'] = [];
    $GLOBALS['loginTestAnswer'] = is_string($answer) ? $answer : json_encode($answer);
    Login::run('alice', 'secret', $site, true);
    expectLogin(count($GLOBALS['loginTestRequests']) === 1, 'Login::run() must send exactly one login request');
    return $_SESSION['login'];
}
function expectNoPrivileges($login, $case) {
    foreach (['isAdmin', 'isStreamerAdmin', 'canUpload'] as $field) {
        expectLogin($login->$field === false, "$case: $field must be false");
    }
    expectLogin(empty($login->streamers_id), "$case: there must be no streamers_id");
    expectLogin(!Login::isAdmin() && !Login::isStreamerAdmin() && !Login::canUpload() && !Login::canBulkEncode(),
        "$case: Login must not grant administrator or upload rights");
}

$loginTestDir = sys_get_temp_dir() . '/login-refused-site-' . bin2hex(random_bytes(6));
$testLog = $loginTestDir . '/test.log';
$previousLog = ini_get('error_log');
$failure = null;
$_SESSION = [];
$_COOKIE = [];
try {
    // Login.php loads ../videos/configuration.php, so run a copy beside an empty one.
    mkdir($loginTestDir . '/objects', 0700, true);
    mkdir($loginTestDir . '/videos', 0700);
    ini_set('error_log', $testLog);
    file_put_contents($loginTestDir . '/videos/configuration.php', "<?php\n");
    foreach (['Login.php', 'Streamer.php'] as $file) {
        copy(dirname(__DIR__) . '/objects/' . $file, $loginTestDir . '/objects/' . $file);
    }
    file_put_contents($loginTestDir . '/objects/Configuration.php', "<?php\n");
    $global = ['tablesPrefix' => '', 'mysqli' => new LoginTestDatabase()];
    require $loginTestDir . '/objects/Login.php';

    $claims = ['isLogged' => true, 'isAdmin' => true, 'isStreamerAdmin' => true, 'canUpload' => true,
        'canStream' => true, 'canComment' => true, 'canCreateCategory' => true, 'theme' => 'dark',
        'categories' => [['id' => 1]], 'userGroups' => [['id' => 2]], 'streamer' => ['plugins' => []],
        'user' => 'alice', 'pass' => 'renewed', 'id' => 5];

    // (a) Refused site: no row is created and the remote claims are dropped.
    Configuration::$allowedStreamersURL = 'https://allowed.invalid/';
    $login = runLogin('https://refused.invalid/', $claims);
    expectNoPrivileges($login, 'refused site');
    expectLogin(ObjectYPT::$rows === [], 'A refused site must not create a streamers row');
    // The other fields stay: view/videosListToLive.php uses canStream without a streamers row.
    expectLogin(Login::isLogged() && Login::canStream() && Login::canComment() && Login::canCreateCategory(),
        'A refused site keeps isLogged, canStream, canComment and canCreateCategory');
    expectLogin($login->theme === 'dark' && count($login->categories) === 1 && count($login->userGroups) === 1
        && is_object($login->streamerDetails), 'A refused site keeps the descriptive fields');

    // No row is even requested when the answer only claims isStreamerAdmin.
    expectNoPrivileges(runLogin('https://refused.invalid/', ['isLogged' => true, 'isStreamerAdmin' => true]), 'isStreamerAdmin only');
    expectNoPrivileges(runLogin('https://refused.invalid/', 'not json'), 'invalid answer');

    // Allowed site whose row could not be inserted.
    ObjectYPT::$failInsert = true;
    expectNoPrivileges(runLogin('https://allowed.invalid/', $claims), 'failed insert');
    ObjectYPT::$failInsert = false;

    // (b) Allowed site: isAdmin from the row, isStreamerAdmin from the remote isAdmin.
    $login = runLogin('https://allowed.invalid/', $claims);
    expectLogin($login->streamers_id === 1 && !Login::isAdmin(), 'A new row is not an Encoder administrator');
    expectLogin(Login::isStreamerAdmin() && Login::canUpload(), 'A Streamer admin on an allowed site keeps its rights');
    expectLogin(ObjectYPT::$rows[1]['pass'] === 'renewed', 'The saved password is still renewed');

    ObjectYPT::$rows[1]['isAdmin'] = 1;
    $login = runLogin('https://allowed.invalid/', ['isAdmin' => false] + $claims);
    expectLogin($login->streamers_id === 1 && Login::isAdmin(), 'isAdmin comes from the local row');
    expectLogin(!Login::isStreamerAdmin(), 'isStreamerAdmin comes from the remote isAdmin');

    // Empty allowlist, second independent Streamer on the same Encoder.
    Configuration::$allowedStreamersURL = '';
    $login = runLogin('https://other.invalid/', ['isAdmin' => false] + $claims);
    expectLogin($login->streamers_id === 2 && !Login::isAdmin() && !Login::isStreamerAdmin(), 'Each Streamer uses its own row');
    expectLogin(Login::canUpload(), 'An uploader registers with an empty allowlist');
} catch (Throwable $th) {
    $failure = $th;
} finally {
    ini_set('error_log', (string) $previousLog);
    foreach (['/objects', '/videos', ''] as $dir) {
        foreach (glob($loginTestDir . $dir . '/*') as $file) { if (is_file($file)) { unlink($file); } }
        rmdir($loginTestDir . $dir);
    }
}
if ($failure) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . PHP_EOL);
    exit(1);
}
echo "PASS: $checks refused site login privilege checks\n";
