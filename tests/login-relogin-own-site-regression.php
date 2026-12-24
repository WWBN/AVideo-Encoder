<?php
// php tests/login-relogin-own-site-regression.php
// Real Login and Streamer classes; the database, the Configuration row and url_get_contents()
// are stubbed, so no request leaves the machine. When Login::getAllowedResolutions() logs in
// again with a stored streamers row, the row's user and password must go only to that row's
// own site (or to $global['forceStreamerSiteURL']), never to the first row, the request or
// the session site. One worker process handles jobs of several Streamers, also inside the HTTP
// request of a logged-in user: each job gets the resolutions of its own row, and the login
// made for a job leaves the user's session and cookies alone.
if (PHP_SAPI !== 'cli') { exit(1); }

class ObjectYPT {
    public static $rows = [];
    protected $id;
    public function __construct($id) {
        if ($id === 12) { throw new RuntimeException('Row lookup unavailable'); }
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
    public static $allowlistReads = 0;
    public function getAllowedStreamersURL() { ++self::$allowlistReads; return self::$allowedStreamersURL; }
    public function getDefaultPriority() { return 6; }
    public function getVersion() { return '8.2'; }
}
// Answers Streamer::getFirst() (query) and Streamer::get($user, $siteURL) (prepared statement).
require_once __DIR__ . '/streamer-password-database.php';
class ReloginTestDatabase extends StreamerPasswordDatabase {
    public $errno = 0, $error = '';
    private $params = [];
    private $first = false;
    public function query($sql) {
        if (strpos($sql, ' AS original ') !== false) { return parent::query($sql); }
        $this->first = true;
        return $this;
    }
    public function prepare($sql) {
        $this->first = false;
        return strpos($sql, 'UPDATE ') === 0 ? parent::prepare($sql) : $this;
    }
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
function isCommandLineInterface() { return $GLOBALS['reloginTestCLI']; }
function addLastSlash($word) { return substr($word, -1) === '/' ? $word : $word . '/'; }
function _session_start() {}
function json_error() { return json_last_error_msg(); }
function _error_log($message) { error_log($message); }
function _sys_get_temp_dir() { return $GLOBALS['reloginTestDir']; }
function url_get_contents($url, $context = '', $timeout = 0) {
    if (strpos($url, 'https://search.avideo.com/verify.php') === 0) {
        if (isset($GLOBALS['reloginDuringVerification'])) { ($GLOBALS['reloginDuringVerification'])(); }
        return json_encode(['verified' => strpos($url, 'unverified.invalid') === false, 'msg' => 'Site refused']);
    }
    if (is_file($url)) { return file_get_contents($url); }
    $GLOBALS['reloginTestRequests'][] = $url;
    if (isset($GLOBALS['reloginDuringRequest'])) { ($GLOBALS['reloginDuringRequest'])(); }
    if (($GLOBALS['reloginTestAnswer'] ?? null) === 'no answer') { return ''; }
    if (isset($GLOBALS['reloginTestAnswer'])) { return json_encode($GLOBALS['reloginTestAnswer']); }
    if (strpos($url, 'https://site-a.invalid/') === 0) {
        return json_encode(['isLogged' => true, 'canUpload' => true, 'isAdmin' => false, 'user' => 'alice',
            'pass' => 'renewed-a', 'allowedResolutions' => [240]]);
    }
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
    if (property_exists('Login', 'jobLogins')) { // a new worker process
        (new ReflectionProperty('Login', 'jobLogins'))->setValue(null, []);
    }
    if (property_exists('Login', 'userLoginTried')) { // a new browser request
        (new ReflectionProperty('Login', 'userLoginTried'))->setValue(null, false);
    }
    $_SESSION = [];
    $_REQUEST = [];
    $GLOBALS['reloginTestRequests'] = [];
    $GLOBALS['reloginTestCLI'] = true;
    $GLOBALS['reloginTestAnswer'] = null;
    $GLOBALS['reloginTestCookies'] = [];
    ObjectYPT::$rows[1]['pass'] = 'stored-pass-a';
    ObjectYPT::$rows[2]['pass'] = 'stored-pass-b';
}
// The HTTP request of a user logged in as row A.
function startSessionA($resolutions) {
    resetRelogin();
    $GLOBALS['reloginTestCLI'] = false;
    $_SESSION['login'] = (object) ['isLogged' => true, 'canUpload' => true, 'streamers_id' => 1, 'user' => 'alice',
        'pass' => 'session-pass-a', 'streamer' => 'https://site-a.invalid/', 'allowedResolutions' => $resolutions];
    return clone $_SESSION['login'];
}
// The CLI does not keep response headers, so the copy of Login.php calls this instead of setcookie().
function recordTestCookie($name, $value, $expires, $path = null) {
    $options = is_array($expires) ? $expires : ['expires' => $expires, 'path' => $path];
    $GLOBALS['reloginTestCookieOptions'][$name] = $options;
    $expires = $options['expires'];
    $path = $options['path'];
    $GLOBALS['reloginTestCookies'][] = $name;
    $GLOBALS['reloginTestCookieData'][$name] = ['value' => $value, 'expires' => $expires, 'path' => $path];
}
// A browser request with the login cookies and no session.
function startCookieRequest($site, $user = 'bob') {
    resetRelogin();
    $GLOBALS['reloginTestCLI'] = false;
    $GLOBALS['reloginTestCookieData'] = [];
    $_COOKIE = ['encoder_user' => $user, 'encoder_pass' => 'stored-pass-b', 'encoder_aVideoURL' => $site];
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
    $loginSource = file_get_contents($reloginTestDir . '/objects/Login.php');
    file_put_contents($reloginTestDir . '/objects/Login.php', str_replace('setcookie(', 'recordTestCookie(', $loginSource));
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
    expectRelogin(array_keys(ObjectYPT::$rows) === [1, 2] && ObjectYPT::$rows[2]['pass'] === 'renewed-b'
        && Login::getStreamerId() === 2, 'A forced address must renew the job row without registering another row');
    unset($global['forceStreamerSiteURL']);

    // (e) An unknown row sends nothing.
    resetRelogin();
    expectRelogin(Login::getAllowedResolutions(99) === null && $GLOBALS['reloginTestRequests'] === [],
        'An unknown streamers_id sends no login');

    // A database error during a job switch must not escape the login failure handler.
    resetRelogin();
    Login::getAllowedResolutions(2);
    expectRelogin(Login::getAllowedResolutions(12) === null && !Login::isLogged(),
        'A failed row lookup clears the previous CLI job without a second failing lookup');

    // (f) One worker process with jobs of A, then B, then A: each job has its own resolutions,
    // and each row logs in once however many times the job asks.
    foreach (['CLI' => true, 'HTTP' => false] as $case => $cli) {
        resetRelogin();
        $GLOBALS['reloginTestCLI'] = $cli;
        $found = [];
        foreach ([1, 1, 2, 2, 1] as $streamersId) { $found[] = Login::getAllowedResolutions($streamersId); }
        expectRelogin($found === [[240], [240], [480, 720], [480, 720], [240]],
            "$case worker: each job gets the resolutions of its own row, got " . json_encode($found));
        expectRelogin(count($GLOBALS['reloginTestRequests']) === 2, "$case worker: one login per row and process");
        expectRelogin(ObjectYPT::$rows[1]['pass'] === 'renewed-a' && ObjectYPT::$rows[2]['pass'] === 'renewed-b',
            "$case worker: each row gets its own renewed password");
        expectRelogin(isset($_SESSION['login']) === $cli, "$case worker: only a CLI worker keeps the login of the job in its session");
    }

    // (g) A CLI worker still exposes the current job site to callers of getStreamerURL().
    resetRelogin();
    Login::getAllowedResolutions(2);
    expectRelogin(Login::getStreamerURL() === 'https://site-b.invalid/', 'CLI worker: the settings come from the site of the job');

    // The site follows the current job, also when a site sends no resolutions or a login is cached.
    foreach ([null, [240]] as $resolutionsA) {
        resetRelogin();
        $sites = [];
        foreach ([1, 2, 1] as $streamersId) {
            $GLOBALS['reloginTestAnswer'] = $streamersId === 1 ? ['isLogged' => true, 'canUpload' => true, 'isAdmin' => false,
                'user' => 'alice', 'pass' => 'renewed-a', 'allowedResolutions' => $resolutionsA] : null;
            Login::getAllowedResolutions($streamersId);
            $sites[] = Login::getStreamerURL();
        }
        expectRelogin($sites === ['https://site-a.invalid/', 'https://site-b.invalid/', 'https://site-a.invalid/'],
            'CLI worker: each job reads the settings of its own site, got ' . json_encode($sites));
    }

    // A login that a command made itself is not a job login, so a job never replaces it.
    startSessionA([240]);
    $GLOBALS['reloginTestCLI'] = true;
    $session = $_SESSION['login'];
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720] && Login::getAllowedResolutions(2) === [480, 720]
        && $_SESSION['login'] === $session, 'CLI command: its own login stays in the session');

    // (h) A user logged in as A runs the worker over HTTP and it takes a job of B.
    foreach ([[240], null] as $resolutions) {
        $before = startSessionA($resolutions);
        $session = $_SESSION['login'];
        expectRelogin(Login::getAllowedResolutions(2) === [480, 720], 'HTTP worker: the job of B gets the resolutions of B');
        expectOnlyLoginTo('https://site-b.invalid/', 'HTTP worker');
        expectRelogin($_SESSION['login'] === $session && $session == $before, 'HTTP worker: the user stays logged in as A');
        expectRelogin($GLOBALS['reloginTestCookies'] === [], 'HTTP worker: the login of the job sets no cookies');
        expectRelogin(ObjectYPT::$rows[2]['pass'] === 'renewed-b' && ObjectYPT::$rows[1]['pass'] === 'stored-pass-a',
            'HTTP worker: only row B gets the renewed password');
    }

    // (i) A failed login of the job gives no resolutions, not those of the session.
    ObjectYPT::$rows[10] = ['id' => 10, 'siteURL' => 'https://unverified.invalid/', 'user' => 'bob', 'pass' => 'stored-pass-b', 'isAdmin' => 0, 'priority' => 6];
    $before = startSessionA([240]);
    expectRelogin(Login::getAllowedResolutions(10) === null, 'A site that fails the verification gives no resolutions');
    expectOnlyLoginTo('https://unverified.invalid/', 'Failed verification');
    expectRelogin($_SESSION['login'] == $before && ObjectYPT::$rows[10]['pass'] === 'stored-pass-b',
        'A failed verification changes neither the session nor the row');
    startSessionA([240]);
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false, 'canUpload' => false, 'isAdmin' => false, 'allowedResolutions' => [360]];
    expectRelogin(Login::getAllowedResolutions(2) === null, 'A refused login gives no resolutions');
    $GLOBALS['reloginTestAnswer'] = null;
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720], 'A failed login is tried again on the next call');

    // A job can contact a different site even when the browser already has resolutions.
    $before = startSessionA([240]);
    $GLOBALS['reloginTestAnswer'] = ['Temporary site error'];
    expectRelogin(Login::getAllowedResolutions(2) === null, 'A non-object response does not interrupt the worker');
    $GLOBALS['reloginTestAnswer'] = null;
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720] && $_SESSION['login'] == $before,
        'A non-object response can be retried without changing the browser login');

    startSessionA([240]);
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => true, 'isAdmin' => false, 'canUpload' => true, 'allowedResolutions' => [360]];
    expectRelogin(Login::getAllowedResolutions(2) === [360] && ObjectYPT::$rows[2]['pass'] === 'stored-pass-b',
        'A response without a renewed password keeps the saved password and supplies resolutions');

    startSessionA([240]);
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false, 'isAdmin' => false, 'canUpload' => true, 'pass' => 'unused'];
    expectRelogin(Login::getAllowedResolutions(2) === null && ObjectYPT::$rows[2]['pass'] === 'stored-pass-b',
        'A failed job login cannot renew the saved password');

    resetRelogin();
    // A failed CLI login still leaves the current job site available without a user account.
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false];
    expectRelogin(Login::getAllowedResolutions(2) === null && !Login::isLogged() && Login::getStreamerId() === 0,
        'A refused CLI login gives the worker no account');
    expectRelogin(Login::getStreamerURL() === 'https://site-b.invalid/',
        'After a refused CLI login the settings still come from the site of the job, not from the first Streamer');
    resetRelogin();
    Login::getAllowedResolutions(10);
    expectRelogin(!Login::isLogged() && Login::getStreamerURL() === 'https://unverified.invalid/',
        'After a failed verification the settings still come from the site of the job');

    // A failed switch must not leave the previous job active in the CLI worker.
    resetRelogin();
    Login::getAllowedResolutions(2);
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false];
    expectRelogin(Login::getAllowedResolutions(1) === null && !Login::isLogged() && Login::getStreamerURL() === 'https://site-a.invalid/',
        'A refused CLI login clears the previous job login');
    $GLOBALS['reloginTestAnswer'] = null;
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720] && Login::getStreamerId() === 2
        && count($GLOBALS['reloginTestRequests']) === 2, 'Returning to the previous job reuses its cached login');

    startSessionA([240]);
    $GLOBALS['reloginTestCLI'] = true;
    $session = $_SESSION['login'];
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false];
    expectRelogin(Login::getAllowedResolutions(2) === null && $_SESSION['login'] === $session,
        'A refused job login leaves the CLI command login alone');

    foreach ([2, 10] as $id) {
        startSessionA([240]);
        ini_set('default_socket_timeout', '47');
        $limits = array_map('ini_get', ['default_socket_timeout', 'memory_limit', 'max_execution_time']);
        Login::getAllowedResolutions($id);
        expectRelogin(array_map('ini_get', ['default_socket_timeout', 'memory_limit', 'max_execution_time']) === $limits,
            "The worker keeps its limits after site verification for row $id");
    }

    // A site without the feature: no resolutions, and still only one login.
    startSessionA([240]);
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => true, 'canUpload' => true, 'isAdmin' => false, 'user' => 'bob', 'pass' => 'renewed-b'];
    expectRelogin(Login::getAllowedResolutions(2) === null && Login::getAllowedResolutions(2) === null,
        'A site that sends no allowedResolutions gives no resolutions');
    expectOnlyLoginTo('https://site-b.invalid/', 'Site without allowedResolutions');

    // (j) forceStreamerSiteURL: the job of B logs in on the forced site, the user stays on A.
    $before = startSessionA([240]);
    $global['forceStreamerSiteURL'] = 'https://forced.invalid/';
    ObjectYPT::$rows[3] = ['id' => 3, 'siteURL' => $global['forceStreamerSiteURL'], 'user' => 'bob', 'pass' => 'stored-pass-c', 'isAdmin' => 0, 'priority' => 6];
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720], 'forceStreamerSiteURL: the job gets the resolutions of its own account');
    expectRelogin(ObjectYPT::$rows[2]['pass'] === 'renewed-b' && ObjectYPT::$rows[3]['pass'] === 'stored-pass-c',
        'A matching username at the forced address must not redirect the job password update');
    expectOnlyLoginTo('https://forced.invalid/', 'forceStreamerSiteURL over HTTP');
    expectRelogin($_SESSION['login'] == $before && $GLOBALS['reloginTestCookies'] === [], 'forceStreamerSiteURL: the user stays logged in as A');
    unset($global['forceStreamerSiteURL']);

    startSessionA([240]);
    Configuration::$allowedStreamersURL = 'https://site-a.invalid/';
    Login::getAllowedResolutions(2);
    expectRelogin(ObjectYPT::$rows[2]['pass'] === 'stored-pass-b', 'A site removed from the allowlist cannot renew its row');
    Configuration::$allowedStreamersURL = '';

    startSessionA([240]);
    $GLOBALS['reloginDuringRequest'] = static function () { ObjectYPT::$rows[2]['user'] = 'renamed'; };
    expectRelogin(Login::getAllowedResolutions(2) === null && ObjectYPT::$rows[2]['pass'] === 'stored-pass-b',
        'A job login cannot renew an account renamed while the request was in flight');
    unset($GLOBALS['reloginDuringRequest']);
    ObjectYPT::$rows[2]['user'] = 'bob';

    startSessionA([240]);
    $global['forceStreamerSiteURL'] = 'https://forced.invalid/';
    $GLOBALS['reloginDuringRequest'] = static function () { ObjectYPT::$rows[2]['siteURL'] = 'https://other.invalid/'; };
    expectRelogin(Login::getAllowedResolutions(2) === null && ObjectYPT::$rows[2]['pass'] === 'stored-pass-b',
        'A forced destination must not hide reassignment of the job row during login');
    unset($GLOBALS['reloginDuringRequest'], $global['forceStreamerSiteURL']);
    ObjectYPT::$rows[2]['siteURL'] = 'https://site-b.invalid/';

    // A remote login alone does not establish the local row for a worker.
    resetRelogin();
    Configuration::$allowedStreamersURL = 'https://site-a.invalid/';
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720], 'The current job retains its remote resolution restrictions');
    expectRelogin(!Login::isLogged() && Login::getStreamerURL() === 'https://site-b.invalid/',
        'A locally refused job keeps only its site in the CLI session');
    Configuration::$allowedStreamersURL = '';
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720] && Login::getStreamerId() === 2
        && count($GLOBALS['reloginTestRequests']) === 2 && ObjectYPT::$rows[2]['pass'] === 'renewed-b',
        'A locally refused login must not prevent a later successful login for the same row');

    // Site verification can wait for a remote response while the row is being edited.
    startSessionA([240]);
    ObjectYPT::$rows[11] = ['id' => 11, 'siteURL' => 'https://edited.invalid/', 'user' => 'bob',
        'pass' => 'stored-pass-b', 'isAdmin' => 0, 'priority' => 6];
    $GLOBALS['reloginDuringVerification'] = static function () { ObjectYPT::$rows[11]['priority'] = 3; };
    expectRelogin(Login::getAllowedResolutions(11) === [480, 720] && ObjectYPT::$rows[11]['priority'] === 3
        && ObjectYPT::$rows[11]['pass'] === 'renewed-b', 'Renewal preserves a priority change made during site verification');
    unset($GLOBALS['reloginDuringVerification']);

    startSessionA([240]);
    $GLOBALS['reloginDuringRequest'] = static function () { ObjectYPT::$rows[2]['pass'] = 'newer-renewal'; };
    expectRelogin(Login::getAllowedResolutions(2) === [480, 720] && ObjectYPT::$rows[2]['pass'] === 'newer-renewal',
        'A delayed job response preserves a newer renewal for the same account');
    unset($GLOBALS['reloginDuringRequest']);

    // A user login replaces the stored value even when a job stored another one during the site verification.
    $duringVerification = static function ($field, $value) use ($reloginTestDir, &$loginError) {
        startSessionA([240]);
        array_map('unlink', glob($reloginTestDir . '/*_verify.log'));
        $GLOBALS['reloginDuringVerification'] = static function () use ($field, $value) { ObjectYPT::$rows[2][$field] = $value; };
        $result = Login::run('bob', 'stored-pass-b', 'https://site-b.invalid/', true, $loginError);
        unset($GLOBALS['reloginDuringVerification']);
        return $result;
    };
    $duringVerification('pass', 'late-job-renewal');
    expectRelogin(ObjectYPT::$rows[2]['pass'] === 'renewed-b' && $_SESSION['login']->streamers_id === 2,
        'A user login replaces a value stored during its verification');
    expectRelogin($duringVerification('user', 'carol') === false && ObjectYPT::$rows[2]['pass'] === 'stored-pass-b'
        && $_SESSION['login']->streamers_id === 1, 'A row that became another account is not used by a user login');
    expectRelogin(!empty($loginError) && strpos($loginError, 'account changed') !== false,
        'A concurrent account edit gives the browser and API a retry message instead of a site ban');
    ObjectYPT::$rows[2]['user'] = 'bob';

    startSessionA([240]);
    $global['mysqli']->beforeRead = static function ($id) { ObjectYPT::$rows[$id]['user'] = 'carol'; };
    expectRelogin(Login::run('bob', 'stored-pass-b', 'https://site-b.invalid/', true, $loginError) === false
        && $_SESSION['login']->streamers_id === 1 && !$reloginTestCookies && ObjectYPT::$rows[2]['pass'] === 'stored-pass-b',
        'Reassignment just before the write also cancels login before changing the session or cookies');
    ObjectYPT::$rows[2]['user'] = 'bob';
    startSessionA([240]);
    expectRelogin(Login::getAllowedResolutions(2) === null && Login::getStreamerId() === 1,
        'A reassigned job row does not supply resolutions or replace the user session');
    ObjectYPT::$rows[2]['user'] = 'bob';
    startSessionA([240]);
    $global['mysqli']->beforeRead = static function ($id) { ObjectYPT::$rows[$id]['pass'] = 'last-job-write'; };
    Login::run('bob', 'stored-pass-b', 'https://site-b.invalid/', true, $loginError);
    expectRelogin($loginError === null, 'A later successful login clears the earlier failure reason');
    expectRelogin(ObjectYPT::$rows[2]['pass'] === 'renewed-b', 'A browser login replaces a job renewal just before the write');
    $global['mysqli']->beforeRead = null;

    // A browser login still replaces the session and sets its cookies.
    startSessionA([240]);
    Login::run('bob', 'stored-pass-b', 'https://site-b.invalid/', true);
    expectRelogin($_SESSION['login']->streamers_id === 2 && isset($_SESSION['login']->PHPSESSID), 'A browser login changes the session');
    expectRelogin($GLOBALS['reloginTestCookies'] === ['encoder_user', 'encoder_pass', 'encoder_aVideoURL'], 'A browser login sets the three login cookies');
    $cookies = $GLOBALS['reloginTestCookieData'];
    expectRelogin(array_column($cookies, 'value') === ['bob', 'stored-pass-b', 'https://site-b.invalid/'], 'The login cookies keep their values');
    expectRelogin(count(array_unique(array_column($cookies, 'expires'))) === 1 && $cookies['encoder_user']['expires'] > time() + 86400
        && array_unique(array_column($cookies, 'path')) === ['/'], 'The login cookies share one lifetime and path');

    // The cookies a login sets are the ones that log the user in again, in the same isLogged() call.
    startCookieRequest('');
    $_COOKIE = array_combine(array_keys($cookies), array_column($cookies, 'value'));
    $limits = array_map('ini_get', ['default_socket_timeout', 'memory_limit', 'max_execution_time']);
    expectRelogin(Login::isLogged() === true, 'isLogged() returns the result of the cookie login');
    expectOnlyLoginTo('https://site-b.invalid/', 'Cookies set by the login');
    expectRelogin(Login::canUpload() && Login::getStreamerId() === 2 && count($GLOBALS['reloginTestRequests']) === 1, 'One cookie login serves the request');
    expectRelogin(array_map('ini_get', ['default_socket_timeout', 'memory_limit', 'max_execution_time']) === $limits,
        'The rest of the request keeps its own limits after a cookie login');

    // Logoff clears the three cookies in the browser and in this request.
    $GLOBALS['reloginTestCookieData'] = [];
    Login::logoff();
    foreach (['encoder_user', 'encoder_pass', 'encoder_aVideoURL'] as $name) {
        $cleared = $GLOBALS['reloginTestCookieData'][$name] ?? null;
        expectRelogin($cleared === ['value' => '', 'expires' => -1, 'path' => '/'] && !isset($_COOKIE[$name]), "Logoff clears $name");
    }
    expectRelogin(!Login::isLogged() && count($GLOBALS['reloginTestRequests']) === 1, 'No cookie login after logoff');

    // A typed password keeps the encoded cookie value. The login token the site returns only goes to the row.
    startSessionA([240]);
    $reloginTestAnswer = ['isLogged' => true, 'canUpload' => true, 'isAdmin' => false, 'user' => 'bob',
        'pass' => '_user_hash_fixture'];
    foreach ([false, 'false'] as $notEncoded) {
        Login::run('bob', 'manual-entry', 'https://site-b.invalid/', $notEncoded);
        expectRelogin($reloginTestCookieData['encoder_pass']['value'] === 'encoded-manual-entry'
            && ObjectYPT::$rows[2]['pass'] === '_user_hash_fixture', 'A typed password does not put the login token of the site in a cookie');
    }

    foreach ([null, 'off', 'OFF', 'on', '1'] as $https) {
        startSessionA([240]);
        $_SERVER['HTTPS'] = $https;
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $reloginTestCookieOptions = [];
        Login::run('bob', 'stored-pass-b', 'https://site-b.invalid/', true);
        expectRelogin(count($reloginTestCookieOptions) === 3, 'Every browser login sets all cookies');
        foreach ($reloginTestCookieOptions as $name => $options) {
            expectRelogin($options['httponly'] === true && $options['secure'] === in_array($https, ['on', '1'], true)
                && !array_key_exists('samesite', $options), "$name uses the request transport and browser SameSite default");
        }
    }
    unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);

    // Only an allowed site gets the cookie credentials.
    Configuration::$allowedStreamersURL = 'https://site-b.invalid/';
    startCookieRequest('https://site-b.invalid/');
    expectRelogin(Login::isLogged() === true, 'A cookie site in the allowlist logs in');
    startCookieRequest('https://site-a.invalid/', 'alice');
    Configuration::$allowlistReads = 0;
    expectRelogin(Login::isLogged() === false && !isset($_SESSION['login']) && $GLOBALS['reloginTestRequests'] === [],
        'A cookie site outside the allowlist gets no request');
    expectRelogin(!Login::canUpload() && Configuration::$allowlistReads === 1,
        'Repeated permission checks validate a rejected cookie site only once per request');
    expectRelogin($_COOKIE === [] && count($GLOBALS['reloginTestCookies']) === 3, 'Cookies for a disallowed site are cleared');
    Configuration::$allowedStreamersURL = '';
    startCookieRequest('https://unverified.invalid/');
    expectRelogin(!Login::isLogged() && !Login::canUpload() && count($GLOBALS['reloginTestRequests']) === 1
        && $_COOKIE === [] && count($GLOBALS['reloginTestCookies']) === 3, 'A failed site verification clears the cookies');
    foreach (['encoder_user', 'encoder_pass', 'encoder_aVideoURL'] as $field) {
        startCookieRequest('https://site-b.invalid/');
        $_COOKIE[$field] = ['invalid'];
        expectRelogin(!Login::isLogged() && $_COOKIE === [] && $GLOBALS['reloginTestRequests'] === [],
            "A malformed $field is cleared without a login request");
    }
    startCookieRequest('https://site-b.invalid/');
    $_COOKIE['aVideoURL'] = $_COOKIE['encoder_aVideoURL'];
    unset($_COOKIE['encoder_aVideoURL']);
    expectRelogin(Login::isLogged() === false && $GLOBALS['reloginTestRequests'] === [], 'The old aVideoURL cookie is not used');

    // A refused cookie login is not repeated: the site counts the failures and would block the account.
    startCookieRequest('https://site-b.invalid/');
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false];
    expectRelogin(!Login::isLogged() && !Login::canUpload() && count($GLOBALS['reloginTestRequests']) === 1, 'Refused cookies are tried once');
    expectRelogin($_COOKIE === [] && $GLOBALS['reloginTestCookies'] === ['encoder_user', 'encoder_pass', 'encoder_aVideoURL'], 'Refused cookies are cleared');
    startCookieRequest('https://site-b.invalid/');
    $GLOBALS['reloginTestAnswer'] = 'no answer';
    expectRelogin(!Login::isLogged() && !Login::canUpload() && count($GLOBALS['reloginTestRequests']) === 2, 'An unreachable site is tried in one login only');
    expectRelogin(count($_COOKIE) === 3 && $GLOBALS['reloginTestCookies'] === [], 'An unreachable site keeps the cookies for later');

    // Credentials sent in the request never fall back to the account of the cookies.
    startCookieRequest('https://site-b.invalid/');
    $GLOBALS['reloginTestAnswer'] = ['isLogged' => false];
    Login::run('alice', 'wrong', 'https://site-a.invalid/', true);
    $GLOBALS['reloginTestAnswer'] = null;
    expectRelogin(!Login::canUpload() && count($GLOBALS['reloginTestRequests']) === 1, 'A refused login does not become the cookie account');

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
