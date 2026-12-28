<?php
// php tests/password-log-redaction-regression.php
// No log line may have the Streamer password, its encoded form, the encoder_pass cookie or another credential
// (tokens, API secret, FTP password, video hash, session id, live stream key). Each case runs the real code in
// a child process with its own log file. Sites use .invalid or a closed local port, so no request leaves the
// machine. The cases in NO_EXEC replace exec() and print the commands.
if (PHP_SAPI !== 'cli') { exit(1); }

const LOG_TEST_SECRET = 'S3cret/pw+&x';
const LOG_TEST_ENCODED = '_user_hash_encodedSecret';
const NO_EXEC = ['ftp', 'oauth', 'live', 'import'];

if (($argv[1] ?? '') === '--child') {
    list(, , $case, $dir) = $argv;
    $global = ['systemRootPath' => dirname(__DIR__) . '/', 'webSiteRootURL' => 'https://encoder.invalid/', 'tablesPrefix' => '',
        'allowPrivateNetworkURLs' => true, 'allowed' => ['mp4'], 'docker_vars' => $dir . '/none'];
    $_COOKIE = [];
    $_SESSION = [];
    if (in_array($case, NO_EXEC, true)) {
        function exec($command, &$output = null, &$code = null) {
            echo 'EXEC:' . $command . "\n";
            $output = ['width=640', 'height=360'];
            $code = strpos($command, 'python3') === 0 ? 1 : 0; // no pytube
            return '4321';
        }
    }

    if (strpos($case, 'login') === 0) {
        // Login.php loads ../videos/configuration.php, so the parent made a copy beside an empty one.
        class ObjectYPT { public function __construct($id) {} }
        class Configuration { public function getAllowedStreamersURL() { return ''; } }
        function getExternalHttpUrlForShell($url, $context = '') { return $url; }
        function getSelfUserAgent() { return 'AVideoEncoder regression'; }
        function remove_utf8_bom($text) { return $text; }
        function isCommandLineInterface() { return true; }
        function _session_start() {}
        function json_error() { return json_last_error_msg(); }
        function _error_log($message) { error_log($message); }
        function url_get_contents($url, $context = '') {
            echo 'REQUEST:' . $url . "\n";
            return $GLOBALS['case'] === 'login-page' ? 'Error on ' . $url . ' {"pass":"' . LOG_TEST_ENCODED . '"}' : '';
        }
        require $dir . '/objects/Login.php';
        $encoded = $case === 'login-encoded';
        session_id('S3cretSession');
        Login::run('alice', $encoded ? LOG_TEST_ENCODED : LOG_TEST_SECRET, 'https://site.invalid/', $encoded);
        Login::logoff();
        exit;
    }

    if ($case === 'live') { // only the API request is replaced
        $source = file_get_contents(dirname(__DIR__) . '/objects/functions.php');
        eval(substr(str_replace('function url_get_contents(', 'function unused_url_get_contents(', $source), 5));
        function url_get_contents($url) {
            echo 'REQUEST:' . $url . "\n";
            return json_encode(['response' => ['playlists_id' => 7, 'users_id' => 1, 'channel_name' => 'alice', 'channel_photo' => '',
                'channel_bg' => '', 'channel_link' => '', 'videos' => [['id' => 3, 'videos_id' => 3, 'filename' => 'v', 'duration' => '00:00:10',
                'title' => 'Clip', 'description' => '', 'category' => ['name' => 'c'], 'path' => 'https://site.invalid/v.mp4?token=S3cretMedia']]]]);
        }
    } else {
        require dirname(__DIR__) . '/objects/functions.php';
    }
    $credentials = ['user' => 'alice', 'pass' => LOG_TEST_SECRET, 'encoder_pass' => LOG_TEST_ENCODED];
    if ($case === 'format') {
        $_REQUEST = $credentials + ['inputAutoHLS' => 'true', 'note' => "bad\xffbytes"];
        decideFormatOrder();
    } elseif ($case === 'queue') {
        class Encoder { public function __construct($id) {} public function getId() { return 0; } }
        class Login {
            public static function canUpload() { return false; }
            public static function getStreamerUser() { return 'alice'; }
            public static function getStreamerURL() { return 'https://site.invalid/'; }
        }
        $_POST = $credentials + ['fileURI' => 'https://site.invalid/video.mp4', 'note' => "bad\xffbytes"];
        $source = preg_replace('/^[ \t]*require_once .*;\r?$/m', '', file_get_contents(dirname(__DIR__) . '/view/queue.php'));
        eval(substr($source, 5));
    } elseif ($case === 'server') {
        $query = 'base64Url=x&user=alice&pass=' . urlencode(LOG_TEST_SECRET . '&privateTail') . '&page=2';
        $_GET = ['base64Url' => base64_encode('not an address')];
        $_SERVER = ['QUERY_STRING' => $query, 'argv' => ['base64Url=x&pass=S3cret', 'pw'], 'REQUEST_URI' => '/getImage?' . $query,
            'HTTP_REFERER' => 'https://site.invalid/?go=' . urlencode('https://encoder.invalid/?' . $query),
            'HTTP_USER_AGENT' => "bad\xffbytes", 'HTTP_COOKIE' => 'encoder_user=alice; encoder_pass=' . LOG_TEST_ENCODED . '; theme=dark', 'PHP_AUTH_PW' => LOG_TEST_SECRET];
        require dirname(__DIR__) . '/objects/security.php';
    } elseif ($case === 'provider') {
        class ObjectYPT {
            public function __construct($id) {
                $this->json = json_encode([
                    'youtube' => ['json' => ['restream.ypt.me' => ['expires' => []]]],
                    'other' => ['json' => ['restream.ypt.me' => ['accessToken' => ['access_token' => LOG_TEST_ENCODED]]]],
                ]);
            }
        }
        require $dir . '/objects/Streamer.php';
        if (Streamer::getAccessToken(7, 'youtube') !== false) { exit(1); }
    } elseif ($case === 'sql') {
        // Both failure paths of ObjectYPT::save(): an exception, and a false result.
        class LogTestResult {
            private $fields = ['id', 'siteURL', 'user', 'pass'];
            public function fetch_assoc() { $name = array_shift($this->fields); return $name ? ['COLUMN_NAME' => $name] : null; }
        }
        class LogTestDatabase {
            public $errno = 1, $error = 'refused', $throws = true;
            public function real_escape_string($value) { return addslashes((string) $value); }
            public function query($sql) {
                if (strpos($sql, 'SELECT COLUMN_NAME') === 0) { return new LogTestResult(); }
                if ($this->throws) { throw new mysqli_sql_exception('refused'); }
                return false;
            }
        }
        require dirname(__DIR__) . '/objects/Object.php';
        class LogTestStreamer extends ObjectYPT {
            protected $siteURL = 'https://bob:S3cretSite@site.invalid/', $user = 'alice', $pass;
            public function __construct($id, $pass) { $this->id = $id; $this->pass = $pass; }
            public static function getTableName() { return 'streamers'; }
            public static function getSearchFieldsNames() { return []; }
        }
        $global['mysqli'] = new LogTestDatabase();
        (new LogTestStreamer(null, LOG_TEST_SECRET . "'"))->save();
        $global['mysqli']->throws = false;
        (new LogTestStreamer(5, LOG_TEST_ENCODED))->save();
        (new LogTestStreamer(5, '0'))->save();
    } elseif ($case === 'uncaught-login' || $case === 'uncaught-renewal') {
        // PHP writes the arguments of an uncaught exception's trace in the log. Here the database
        // connection is lost while the login waits for the site.
        class LogTestDatabase { public function query($sql) { throw new mysqli_sql_exception('gone away'); } }
        $global['mysqli'] = new LogTestDatabase();
        require dirname(__DIR__) . '/objects/Object.php';
        $source = preg_replace('/^[ \t]*require_once .*;\r?$/m', '', file_get_contents(dirname(__DIR__) . '/objects/Configuration.php'));
        eval(substr($source, 5));
        require $dir . '/objects/Streamer.php';
        if ($case === 'uncaught-login') { Streamer::createIfNotExists('alice', LOG_TEST_SECRET, 'https://site.invalid/'); }
        (new Streamer(0))->setPass(LOG_TEST_SECRET);
    } elseif ($case === 'uncaught-request') {
        class ObjectYPT { public function __construct($id) {} }
        class Configuration {}
        require $dir . '/objects/Streamer.php';
        class LogTestStreamer extends Streamer {
            protected $user = 'alice', $siteURL = 'https://site.invalid/';
            protected function executeSiteRequest($url, #[\SensitiveParameter] array $options) { throw new Error('no curl'); }
        }
        (new LogTestStreamer(1))->refreshAuthentication(LOG_TEST_SECRET);
    } elseif ($case === 'uncaught-connection') {
        require dirname(__DIR__) . '/objects/mysqlConnection.php';
        _mysql_new_connection('127.0.0.1', 'root', LOG_TEST_SECRET, 'encoder', 1);
    } elseif ($case === 'async') {
        function exec($command, &$output = null, &$code = null) {
            $output = ["worker diagnostic\xff", 'worker result: ' . json_encode(['video_id_hash' => 'S3cretHash', 'videos_id' => 7])];
            $code = 0;
            return end($output); // like exec(): the last line, which on Windows is the worker's answer
        }
        function shell_exec($command) { return '4321'; }
        execAsync('php run.php');
        execRun();
        execAsync('php createSpiritsFromVideo.php "https://site.invalid/run.php?token=S3cretMedia"');
    } elseif ($case === 'structured') {
        _error_log(['job' => (object) ['pass' => ['S3cretNested'], 'token' => 897654, 'streamKey' => 'S3cretKey'],
            'videos_id' => 7, 'note' => 'kept']);
        _error_log(['file' => "bad\xffbytes", 'msg' => 'still readable']);
        _error_log(['handle' => STDIN, 'msg' => 'stream opened']);
    } elseif ($case === 'text') {
        $job = json_encode(['return_vars' => json_encode(['video_id_hash' => 'S3cret"Hash', 'videos_id' => 3]), 'msg' => 'kept1']);
        foreach ([
            $job, json_encode(['job' => $job, 'after' => 'kept2']),
            "UPDATE q SET v = '" . addslashes(json_encode(['encoderChunkToken' => 'S3cret', 'id' => 'kept3'])) . "'",
            json_encode(['url' => 'https://h.invalid/v?token=S3cret', 'after' => 'kept4']),
            json_encode(['url' => 'ftp://kept5:S3cret@h.invalid/v', 'after' => 'kept6']),
            'ftp://bob:x"S3cret y@z@kept7.invalid/v', 'https://e.invalid/verify?url=' . urlencode('https://bob:S3cret@kept8.invalid/'),
            "--add-header 'Authorization: Bearer S3cret.a-b_c' kept9",
            'at http://127.0.0.1:8080 mail a@b.c', json_encode(['u' => 'http://h.invalid:81', 'm' => 'a@b.c']), 'http://h.invalid:82/v?user=a@b.c',
            'encoder' . md5('e') . '=S3cret; lang=en', '/videos/' . md5('f') . '.mp4', '{"video_id_hash":"","pass":null}',
        ] as $text) { _error_log($text); }
        error_log(argvToLogString(['ffmpeg', '-i', 'https://h.invalid/v?token=S3cret&t=5', '-y']));
    } elseif ($case === 'ftp') {
        require dirname(__DIR__) . '/objects/FTPDownloader.php';
        FTPDownloader::copy('ftp://bob:S3cretFTP@files.invalid/video.mp4', $dir . '/none.mp4');
    } elseif ($case === 'oauth' || $case === 'job') {
        class ObjectYPT {
            public function __construct($id) { $this->return_vars = json_encode(['videos_id' => 3, 'video_id_hash' => 'S3cretHash', 'encoderChunkToken' => 'S3cretChunk']); }
        }
        class Login {}
        class Format { public function __construct($id) {} }
        class Streamer {
            public function __construct($id) {}
            public function getSiteURL() { return 'http://127.0.0.1:1/'; }
            public function getUser() { return 'alice'; }
            public function getPass() { return LOG_TEST_ENCODED; }
            public static function getAccessToken($id, $provider) { return 'S3cretOAuth'; }
        }
        require dirname(__DIR__) . '/objects/Encoder.php';
        if ($case === 'oauth') {
            $global['youtube-dl'] = 'youtube-dl';
            Encoder::getTitleFromLink('https://www.youtube.com/watch?v=abc', 7, 'youtube');
        } else {
            Encoder::getVideosId(5);
            $response = Encoder::setStreamerLog(5, 'Could not save file ftp://bob:S3cretFTP@files.invalid/v', Encoder::LOG_TYPE_ERROR);
            echo 'SENT:' . $response->postFields['msg'] . "\n";
        }
    } elseif ($case === 'worker' || $case === 'worker-binary') {
        class PHPRequirements { public static function __callStatic($name, $arguments) { return true; } }
        class Login { public static function canUpload() { return true; } }
        class Encoder {
            public static function run() {
                $result = (object) ['error' => false, 'video_id_hash' => 'S3cretHash'];
                if ($GLOBALS['case'] === 'worker-binary') { $result->msg = "bad\xffbytes"; }
                return $result;
            }
        }
        session_id('S3cretSession');
        eval(substr(preg_replace('/^[ \t]*require_once .*;\r?$/m', '', file_get_contents(dirname(__DIR__) . '/view/run.php')), 5));
    } elseif ($case === 'import') {
        class Login {
            public static function canUpload() { return true; }
            public static function getStreamerId() { return 7; }
        }
        class Streamer { public function __construct($id) {} public function getSiteURL() { return 'https://files.invalid/'; } }
        class Encoder { public static function getTitleFromLink($link, $id) { return ['error' => true, 'output' => '']; } }
        $_REQUEST = ['videoURL' => 'https://bob:S3cretURL@files.invalid/a.mp4?token=S3cretToken&t=5', 'videoDownloadedLink' => 'ftp://bob:S3cretFTP@files.invalid/a.mp4'];
        eval(substr(preg_replace('/^[ \t]*require_once .*;\r?$/m', '', file_get_contents(dirname(__DIR__) . '/view/youtubeDl.json.php')), 5));
    } elseif ($case === 'live') {
        class Login {
            public static function isLogged() { return true; }
            public static function isSessionFromSite($site) { return true; }
            public static function canStream() { return true; }
            public static function getStreamerURL() { return 'https://site.invalid/'; }
        }
        class Streamer {
            public static function isURLAllowed($site) { return true; }
            public static function isRegisteredURL($site) { return true; }
        }
        class LogTestDatabase {
            public $num_rows = 1;
            public function prepare($sql) { return $this; }
            public function bind_param($types, ...$values) {}
            public function __call($name, $arguments) {}
        }
        function createWaterMark($site, $path) { return $path . 'none.png'; }
        $global['mysqli'] = new LogTestDatabase();
        $global['systemRootPath'] = $dir . '/';
        // As objects/login.json.php of the Streamer answers: the address has the encoded password
        $_SESSION['login'] = (object) ['streamServerURL' => 'rtmp://site.invalid/live?p=' . LOG_TEST_ENCODED, 'streamKey' => 'S3cretKey'];
        $_REQUEST = ['playlists_id' => 7, 'APISecret' => 'S3cretAPI', 'webSiteRootURL' => 'https://site.invalid/'];
        $source = preg_replace('/^[ \t]*require_once .*;\r?$/m', '', file_get_contents(dirname(__DIR__) . '/view/videosListToLive.php'));
        ob_start();
        // The command that removes the folder of an older live does not run on Windows
        register_shutdown_function(function () { _log('rm -R /HLS/live/' . $_SESSION['login']->streamKey . '_7'); });
        eval(substr(str_replace('function createWaterMark(', 'function unusedWaterMark(', $source), 5));
    } elseif (in_array($case, ['send', 'send-fields', 'send-without-curl'], true)) {
        class ObjectYPT {}
        class Login {}
        class Format { public function __construct($id) {} }
        class Streamer {
            public function __construct($id) {}
            public function getSiteURL() { return 'http://127.0.0.1:1/'; }
            public function getUser() { return 'alice'; }
            public function getPass() { return LOG_TEST_ENCODED; }
        }
        require dirname(__DIR__) . '/objects/Encoder.php';
        class LogTestEncoder extends Encoder {
            public function getFormats_id() { return 1; }
            public function getStreamers_id() { return 1; }
            public function getReturn_vars() { return ''; }
            public function getId() { return 1; }
        }
        if ($case === 'send-fields') {
            function curl_setopt($curl, $option, $value) {
                if ($option === CURLOPT_POSTFIELDS) { $GLOBALS['sentFields'] = $value; }
                return true;
            }
            function curl_exec($curl) { throw new RuntimeException('End of transport fixture'); }
            $address = 'ftp://bob:S3cret' . str_repeat('x', 210) . '@files.invalid/video.mp4';
            $vars = (object) ['videos_id' => 7, 'video_id_hash' => 'S3cretHash', 'encoderChunkToken' => 'S3cretChunk'];
            $response = Encoder::sendToStreamer('objects/aVideoEncoder.json.php', ['videoDownloadedLink' => $address], $vars, new LogTestEncoder());
            if ($sentFields['pass'] !== LOG_TEST_ENCODED || $sentFields['videoDownloadedLink'] !== $address
                || $sentFields['video_id_hash'] !== $vars->video_id_hash || $sentFields['return_vars'] !== json_encode($vars)
                || isset($response->postFields['pass'])) { exit(1); }
            exit;
        }
        if ($case === 'send-without-curl') { // the PHP of the worker can lack the extension
            $response = Encoder::sendToStreamer('objects/aVideoEncoder.json.php', ['note' => 'kept'], false, new LogTestEncoder());
            error_log('callers log the response: ' . json_encode($response));
            exit;
        }
        // The second field list is refused by cURL, which logs the fields.
        foreach ([new CURLFile($dir . '/missing.mp4'), new stdClass()] as $image) {
            Encoder::sendToStreamer('objects/aVideoEncoder.json.php', ['image' => $image, 'note' => 'kept', 'extra' => "bad\xffbytes"], false, new LogTestEncoder());
        }
    }
    exit;
}

$checks = 0;
function expectLog($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}

$dir = sys_get_temp_dir() . '/password-log-' . bin2hex(random_bytes(6));
$failure = null;
try {
    require dirname(__DIR__) . '/objects/functions.php';
    $password = LOG_TEST_SECRET;
    $url = 'https://site.invalid/v?token=S3cretValue';
    $input = ['job' => ['pass' => &$password, 'file' => &$url], 'count' => 3, 'flag' => false, 'empty' => null, 'bytes' => "\x00\xff"];
    $copy = redactPasswordsForLog($input);
    expectLog($password === LOG_TEST_SECRET && str_contains($url, 'S3cretValue'), 'Redacting references leaves the original request intact');
    expectLog($copy === ['job' => ['pass' => '***', 'file' => 'https://site.invalid/v?token=***'],
        'count' => 3, 'flag' => false, 'empty' => null, 'bytes' => "\x00\xff"], 'Nested arrays preserve non-secret scalars and binary data');
    $loop = new stdClass();
    $loop->self = $loop;
    $loop->pass = LOG_TEST_SECRET;
    expectLog(redactPasswordsForLog($loop)['pass'] === '***', 'Recursive objects are bounded');
    // Leave only ten levels available so a regression cannot exhaust memory in this test.
    $loop->again = $loop;
    $recursive = ['note' => 'kept'];
    $recursive['first'] = &$recursive;
    $recursive['second'] = &$recursive;
    foreach ([$loop, $recursive] as $graph) {
        $copy = json_encode(redactPasswordsForLog($graph, 55), JSON_THROW_ON_ERROR);
        expectLog(strlen($copy) < 256 && !str_contains($copy, LOG_TEST_SECRET), 'Repeated cycles stop at the first repeated reference');
    }
    // Reusing a subtree does not form a cycle. Keep this fixture small even without a limit.
    $tree = ['note' => 'kept', 'pass' => LOG_TEST_SECRET, 'id' => 7];
    for ($level = 0; $level < 14; ++$level) {
        $tree = [$tree, $tree];
    }
    $bounded = json_encode(redactPasswordsForLog($tree), JSON_THROW_ON_ERROR);
    expectLog(str_contains($bounded, 'log structure too large') && !str_contains($bounded, LOG_TEST_SECRET),
        'Repeated subtrees are bounded even without circular references');
    $chunk = str_repeat('x', 1024 * 1024);
    $chunks = array_fill(0, 20, $chunk);
    expectLog(redactPasswordsForLog($chunks) === '*** (log structure too large)' && $chunks[19] === $chunk,
        'Repeated large values count toward the limit without modifying the input');
    unset($chunk, $chunks);
    $shared = (object) ['id' => 7];
    expectLog(redactPasswordsForLog([$shared, $shared]) === [['id' => 7], ['id' => 7]], 'Independent siblings keep shared data');
    foreach (['bypass=0 passThrough=1 tokenCount=49 signatureAlgorithm=abc', 'frame=400 fps=30 time=00:00:15.0'] as $normal) {
        expectLog(redactPasswordsForLog($normal) === $normal, 'Normal diagnostic fields stay readable');
    }
    foreach (['S3cret\\', 'S3cret"privateTail', "S3cret\\\\"] as $value) {
        $before = json_encode(['pass' => $value, 'note' => 'kept']);
        $after = json_encode(['pass' => '***', 'note' => 'kept']);
        foreach ([1, 2, 3] as $level) {
            expectLog(redactPasswordsForLog($before) === $after, "Escaped JSON keeps the next field at level $level");
            $before = json_encode(['job' => $before]);
            $after = json_encode(['job' => $after]);
        }
    }
    $query = 'pass=' . urlencode(LOG_TEST_SECRET) . '&page=2';
    $masked = 'pass=***&page=2';
    foreach ([1, 2] as $level) {
        $query = urlencode($query);
        $masked = str_replace('%2A%2A%2A', '***', urlencode($masked));
        expectLog(redactPasswordsForLog($query) === $masked, "Encoded query keeps its delimiters at level $level");
    }
    $list = json_encode(['tokens' => ['one', ['part' => 'two]"']], 'pass' => ['value' => 'three'], 'id' => 7]);
    $safeList = json_encode(['tokens' => '***', 'pass' => '***', 'id' => 7]);
    foreach ([1, 2] as $level) {
        expectLog(redactPasswordsForLog('response=' . $list) === 'response=' . $safeList,
            "Serialized credential collections keep neighboring fields at level $level");
        $list = json_encode(['job' => $list]);
        $safeList = json_encode(['job' => $safeList]);
    }
    foreach (['["S3cret","privateTail', '[{"a":"S3cret"},', '["S3cret",\\x "privateTail"'] as $open) {
        expectLog(redactPasswordsForLog('response={"id":7,"tokens":' . $open) === 'response={"id":7,"tokens":"***"',
            "A credential list that is not closed is masked: $open");
    }
    expectLog(redactPasswordsForLog('passed=4 failed=1') === 'passed=4 failed=1', 'Keep the passed diagnostic count');
    expectLog(redactPasswordsForLog(['passed' => true, 'password' => 'hidden']) === ['passed' => true, 'password' => '***'],
        'Keep the passed flag without changing password handling');
    $longAddress = '//host:' . str_repeat('x', 500000);
    expectLog(redactPasswordsForLog($longAddress) === $longAddress, 'Long text after a colon stays readable');
    expectLog(redactPasswordsForLog($longAddress . '@files.invalid/v') === '//host:***@files.invalid/v',
        'Long address credentials keep the host');
    $longValue = str_repeat('x', 500000);
    foreach (['ftp%3A%2F%2Fbob%3A%s%40files.invalid%2Fv', 'pass=%s&page=2', 'pass%253D%s%2526page%253D2',
        '{"token":"%s","id":7}'] as $format) {
        $message = str_replace('%s', $longValue, $format);
        expectLog(redactPasswordsForLog($message) === str_replace('%s', '***', $format), "Long values keep context in $format");
    }
    $limit = ini_set('pcre.backtrack_limit', '2');
    try {
        expectLog(redactPasswordsForLog('response={"token":"fixture","id":7}') === '*** (this text could not be redacted)',
            'A regex failure never returns the original text');
        expectLog(redactPasswordsForLog(['pass' => 'fixture']) === ['pass' => '***'],
            'A field stays masked even when the key check reaches the regex limit');
    } finally {
        ini_set('pcre.backtrack_limit', $limit);
    }
    // A request field can have any text and is logged, so the time cannot grow with the square of its length.
    foreach (['1, ' => 1000000, '\\"' => 100000, '"' => 100000] as $tail => $times) {
        $start = microtime(true);
        $safe = redactPasswordsForLog(str_repeat('"pass":[', 1000) . str_repeat($tail, $times));
        expectLog(microtime(true) - $start < 0.5, "Open credential lists are read once: $tail");
        expectLog($safe === '"pass":"***"', "Open credential lists are masked: $tail");
    }
    $run = str_repeat('\\', 100000);
    foreach (['backslashes' => "$run:", 'field names' => 'x="' . str_repeat('pass', 100000), 'value' => "pass=$run", 'encoded value' => "pass%3D$run",
        'address' => "//host:$run@files.invalid/v", 'escaping level' => "$run\"pass$run\":$run\"$run"] as $name => $text) {
        $start = microtime(true);
        $safe = redactPasswordsForLog($text . ' kept');
        expectLog(microtime(true) - $start < 0.5, "Long text is redacted in linear time: $name");
        expectLog(str_ends_with($safe, ' kept'), "Long text keeps the rest of the message: $name");
    }
    foreach (['C:\\dir\\x', 'x\\"y'] as $value) {
        expectLog(redactPasswordsForLog("{\"u\":\"h?token=$value\",\"k\":1}") === '{"u":"h?token=***","k":1}',
            'Backslashes and quotes belong to the value until the JSON delimiter');
    }
    expectLog(redactPasswordsForLog('\\"pass":"S3cret"') === '\\"pass":"***"', 'A backslash before the JSON field does not hide it');
    $numeric = json_encode(['token' => 876543, 'videos_id' => 7]);
    expectLog(redactPasswordsForLog('response=' . $numeric) === 'response={"token":"***","videos_id":7}',
        'A numeric credential in an already serialized response is hidden');
    foreach (["'", '"'] as $quote) {
        $command = "ffmpeg -i {$quote}https://site.invalid/v?token=S3cret{$quote} -y";
        expectLog(redactPasswordsForLog($command) === str_replace('S3cret', '***', $command), 'Keep the closing command quote');
    }
    expectLog(redactPasswordsForLog('token=' . str_repeat('x', 65536) . '&page=2') === 'token=***&page=2', 'Long values keep the rest of the message');
    mkdir($dir . '/objects', 0700, true);
    mkdir($dir . '/videos', 0700);
    file_put_contents($dir . '/videos/configuration.php', "<?php\n");
    file_put_contents($dir . '/objects/Configuration.php', "<?php\n");
    foreach (['Login.php', 'Streamer.php'] as $file) { copy(dirname(__DIR__) . '/objects/' . $file, $dir . '/objects/' . $file); }
    // case => text that must still be in the log
    $cases = [
        'text' => ['kept1', 'kept2', 'kept3', 'kept4', 'kept5', 'kept6', 'kept7', 'kept8', 'kept9', '"videos_id', 'http://127.0.0.1:8080 mail a@b.c', ':81","m":"a@b.c"',
            'http://h.invalid:82/v?user=a@b.c', 'lang=en', md5('f') . '.mp4', '{"video_id_hash":"","pass":null}', 'token=***&t=5'],
        'async' => ['execAsync run.php', 'execRun: dispatch result=', 'run.php?token=***'],
        'structured' => ['"pass":"***"', '"token":"***"', '"streamKey":"***"', '"videos_id":7', 'still readable', 'stream opened'],
        'ftp' => ['FTP copy(ftp://bob:***@files.invalid/video.mp4, '],
        'oauth' => ['streamerHasOauth(youtube, 7) accessToken found', 'getTitleFromLink: Get Title:', 'watch?v=abc'],
        'job' => ['Encoder::sendFile done', '"videos_id":3', 'video_id_hash=[redacted]', 'ftp://bob:***@files.invalid/v'],
        'worker' => ['run.php: invoked', 'session=true', 'Encoder::run result={"error":false,'],
        'worker-binary' => ['Encoder::run result={"error":false,', '"video_id_hash":"***"', 'bad\ufffdbytes'],
        'import' => ['Adding video with URL: https://bob:***@files.invalid/a.mp4?token=***&t=5', 'videoDownloadedLink provided: ftp://bob:***@files.invalid/a.mp4',
            'We could not get the title', 'Sending response {'],
        'live' => ['API request: https://site.invalid/plugin/API/get.json.php?APIName=video_from_program&playlists_id=7&APISecret=***', 'v.mp4?token=***',
            'rtmp://site.invalid/live?p=***', 'FFMPEG executed async PID: 4321', 'rm -R /HLS/live/***_7'],
        'uncaught-connection' => ['mysqli_sql_exception', '_mysql_new_connection('],
        'login-plain' => ['no answer from https://site.invalid/login?user=alice&pass=***'],
        'login-encoded' => ['no answer from https://site.invalid/login?user=alice&pass=***'],
        'login-page' => ['Encoder Login Error', 'https://site.invalid/ answered'],
        'format' => ['decideFormatOrder: {', '"user":"alice"', '"pass":"***"', 'inputAutoHLS'],
        'queue' => ['This user can not upload files', '"user":"alice"', '"pass":"***"', 'video.mp4'],
        'server' => ['base64Url attack', 'user=alice', 'pass=***&page=2', 'pass%3D***%26page%3D2', 'encoder_user=alice', 'theme=dark'],
        'provider' => ['streamers_id=7', 'access_token is empty'],
        'sql' => ['INSERT INTO streamers', 'UPDATE streamers', "'alice'", "'***'", 'refused'],
        'send' => ['$return_vars is empty', 'note=kept', 'sendToStreamer(objects/aVideoEncoder.json.php,', '"note":"kept"'],
        'send-fields' => ['videoDownloadedLink=ftp://bob:***@files.invalid/video.mp4', 'video_id_hash=[redacted]'],
        'send-without-curl' => ['callers log the response', 'curl_init'],
        'uncaught-login' => ['gone away', 'createIfNotExists('],
        'uncaught-renewal' => ['gone away', 'setPass('],
        'uncaught-request' => ['no curl', 'requestAuthentication('],
    ];
    if (PHP_OS_FAMILY === 'Windows') {
        $cases['async'][] = 'worker diagnostic';
        $cases['async'][] = 'worker result:';
    }
    if (PHP_VERSION_ID < 80200) { // no SensitiveParameter
        unset($cases['uncaught-connection'], $cases['uncaught-login'], $cases['uncaught-renewal'], $cases['uncaught-request']);
    }
    foreach ($cases as $case => $kept) {
        $log = "$dir/$case.log";
        $disabled = match ($case) {
            'send-fields' => 'curl_setopt,curl_exec',
            'async' => 'exec,shell_exec',
            'send-without-curl', 'job' => 'curl_init',
            default => in_array($case, NO_EXEC, true) ? 'exec' : '',
        };
        $process = proc_open([PHP_BINARY, '-d', 'zend.exception_ignore_args=0', '-d', 'disable_functions=' . $disabled,
            '-d', 'log_errors=1', '-d', 'display_errors=0', '-d', "error_log=$log", '-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED),
            __FILE__, '--child', $case, $dir], [1 => ['pipe', 'w'], 2 => ['file', "$dir/$case.err", 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);
        $text = is_file($log) ? file_get_contents($log) : '';
        if ($case === 'live') {
            $ownLog = file_get_contents($dir . '/videos/videoListToLive.log');
            expectLog(strpos($ownLog, 'APISecret=***') !== false, 'live: the view writes its own log file');
            $text .= $ownLog;
        }
        expectLog($exitCode === (strpos($case, 'uncaught') === 0 ? 255 : 0), "$case: the real code runs (exit $exitCode) $text");
        if ($case === 'sql') {
            expectLog(!str_contains($text, "'0'"), 'A zero string is a non-empty SQL credential');
        }
        foreach ($kept as $expected) { expectLog(strpos($text, $expected) !== false, "$case: the log keeps \"$expected\", got: $text"); }
        foreach (['S3cret', 'privateTail', LOG_TEST_ENCODED] as $secret) { expectLog(strpos($text, $secret) === false, "$case: a password is in the log"); }
        if ($case === 'worker') {
            expectLog(json_decode($output)->video_id_hash === 'S3cretHash', 'The worker still returns the original identifier');
        }
        // What is sent does not change
        foreach (['ftp' => ['ftp://bob:S3cretFTP@files.invalid/video.mp4'], 'oauth' => ['Authorization: Bearer S3cretOAuth'], 'job' => ['SENT:Could not save file ftp://bob:***@files.invalid/v'],
            'live' => ['APISecret=S3cretAPI', 'rtmp://site.invalid/live?p=' . LOG_TEST_ENCODED . '/S3cretKey_7', 'v.mp4?token=S3cretMedia']][$case] ?? [] as $sent) {
            expectLog(strpos($output, $sent) !== false, "$case: \"$sent\" is sent, got: $output");
        }
        if (strpos($case, 'login') === 0) {
            $encoded = $case === 'login-encoded';
            $url = 'https://site.invalid/login?user=alice&pass=' . urlencode($encoded ? LOG_TEST_ENCODED : LOG_TEST_SECRET) . '&encodedPass=' . ($encoded ? '1' : '');
            preg_match_all('/^REQUEST:(.*)$/m', $output, $sent);
            expectLog(count($sent[1]) === ($case === 'login-page' ? 1 : 2) && array_unique($sent[1]) === [$url], "$case: the request to the Streamer does not change");
        }
    }
} catch (Throwable $th) {
    $failure = $th;
} finally {
    if (is_dir($dir)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
        rmdir($dir);
    }
}
if ($failure) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . PHP_EOL);
    exit(1);
}
echo "PASS: $checks password log checks\n";
