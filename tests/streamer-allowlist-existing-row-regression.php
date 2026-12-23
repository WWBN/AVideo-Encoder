<?php
// php tests/streamer-allowlist-existing-row-regression.php
// Real Streamer class with a stubbed database and Configuration row. "Allowed Streamers" must be
// checked before an existing streamers row is returned, and must never change that row.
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
    public static $allowedStreamersURL = '';
    public function getAllowedStreamersURL() { return self::$allowedStreamersURL; }
    public function getDefaultPriority() { return 6; }
    public function getVersion() { return '8.2'; }
}
// Answers the only query used here: Streamer::get($user, $siteURL).
class AllowlistTestDatabase {
    public $errno = 0, $error = '';
    private $params = [];
    public function prepare($sql) { return $this; }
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
function encryptPassword($password, $streamerURL) { return 'encoded-' . $password; }
function _error_log($message) { error_log($message); }
// Streamer::save() verifies the site: answer locally and keep its cache in a private folder.
function _sys_get_temp_dir() { return $GLOBALS['allowlistTestDir']; }
function url_get_contents($url, $context = '', $timeout = 0) { return '{"verified":true}'; }
$allowlistTestDir = sys_get_temp_dir() . '/streamer-allowlist-' . bin2hex(random_bytes(6));
mkdir($allowlistTestDir, 0700);
register_shutdown_function(function () use ($allowlistTestDir) {
    foreach (glob($allowlistTestDir . '/*_verify.log') as $file) { unlink($file); }
    rmdir($allowlistTestDir);
});

$checks = 0;
function expectAllowlist($expected, $actual, $message) {
    global $checks;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: $message (expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . ')' . PHP_EOL);
        exit(1);
    }
    ++$checks;
}

ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
$global = ['tablesPrefix' => '', 'mysqli' => new AllowlistTestDatabase()];
require dirname(__DIR__) . '/objects/Streamer.php';

$existing = ['id' => 1, 'siteURL' => 'https://removed.invalid/', 'user' => 'alice', 'pass' => 'saved', 'priority' => 3, 'isAdmin' => 1];
$second = ['id' => 2, 'siteURL' => 'https://second.invalid/', 'user' => 'alice', 'pass' => 'saved', 'priority' => 3, 'isAdmin' => 0];
$rows = [1 => $existing, 2 => $second];
ObjectYPT::$rows = $rows;

Configuration::$allowedStreamersURL = 'https://second.invalid/';
foreach (['https://removed.invalid/', 'https://removed.invalid', 'http://removed.invalid/'] as $site) {
    expectAllowlist(false, Streamer::createIfNotExists('alice', 'secret', $site, true), "A site that is no longer allowed is refused: $site");
}
expectAllowlist(false, Streamer::createIfNotExists('bob', 'secret', 'https://removed.invalid/', true), 'A new user of a refused site is refused');
expectAllowlist(2, Streamer::createIfNotExists('alice', 'secret', 'https://second.invalid/', true), 'Another allowed Streamer keeps its row');
// Login::run() repairs a doubled https:// with modifyUrl(), after login.json.php and API.php check the raw address.
expectAllowlist(true, Streamer::isURLAllowed('https://https://second.invalid/'), 'A doubled https:// of an allowed site is accepted');
expectAllowlist(false, Streamer::isURLAllowed('https://https://removed.invalid/'), 'A doubled https:// does not allow another site');
expectAllowlist(false, Streamer::isURLAllowed('https://second.invalid:8443/'), 'A different port stays distinct');
expectAllowlist(false, Streamer::isURLAllowed('https://second.invalid:443/'), 'Even a default port must match the allowlist spelling');
expectAllowlist(false, Streamer::isURLAllowed('http://localhost/avideo/'), 'The built-in path remains case-sensitive');
Configuration::$allowedStreamersURL = "https://first.invalid/\nhttps://second.invalid/";
expectAllowlist(2, Streamer::createIfNotExists('alice', 'secret', 'https://second.invalid/', true), 'A textarea saved with LF separates sites on every platform');
Configuration::$allowedStreamersURL = "https://first.invalid/\r\nhttps://second.invalid/";
expectAllowlist(2, Streamer::createIfNotExists('alice', 'secret', 'https://second.invalid/', true), 'CRLF also separates sites');
Configuration::$allowedStreamersURL = "https://first.invalid/\rhttps://second.invalid/";
expectAllowlist(true, Streamer::isURLAllowed('https://second.invalid/'), 'CR also separates sites');
expectAllowlist($rows, ObjectYPT::$rows, 'A refusal does not change or add rows');

Configuration::$allowedStreamersURL = 'https://second.invalid/' . PHP_EOL . 'https://removed.invalid';
expectAllowlist(1, Streamer::createIfNotExists('alice', 'secret', 'https://removed.invalid', true), 'An allowed site gets its existing row');

Configuration::$allowedStreamersURL = '';
expectAllowlist(1, Streamer::createIfNotExists('alice', 'secret', 'https://removed.invalid/', true), 'An empty allowlist returns the existing row');
expectAllowlist($rows, ObjectYPT::$rows, 'Returning an existing row does not change it');

Configuration::$allowedStreamersURL = 'https://new.invalid/';
expectAllowlist(3, Streamer::createIfNotExists('carol', 'secret', 'https://new.invalid', false), 'A new allowed site is created');
expectAllowlist([0, 6, 'encoded-secret', 'https://new.invalid/'],
    [ObjectYPT::$rows[3]['isAdmin'], ObjectYPT::$rows[3]['priority'], ObjectYPT::$rows[3]['pass'], ObjectYPT::$rows[3]['siteURL']],
    'A new row is not an Encoder administrator');
expectAllowlist(4, Streamer::createIfNotExists('dave', 'secret', 'http://localhost/AVideo/', true), 'The built-in localhost entries stay allowed');

echo "PASS: $checks Streamer allowlist checks\n";
