<?php
// Standalone regression test for GHSA-96v7-pc9h-f4w7, without an installed database or Streamer.
// php tests/encoder-queue-source-regression.php
// view/queue.php stored any fileURI, and Encoder::downloadFile() copied it (local file, this Encoder's
// videos/, or any internal URL, redirects included) into the public videos/ directory.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

// Child process: runs the real view/queue.php (or another view that queues jobs) source with stub classes and no database.
if (($argv[1] ?? '') === '--queue-child') {
    $queueTestScenario = json_decode(base64_decode($argv[2]), true);
    $global = [
        'systemRootPath' => $queueTestScenario['root'],
        'webSiteRootURL' => 'https://encoder.example.test/',
        'allowPrivateNetworkURLs' => true,
        'allowed' => ['mp4', 'mp3'],
    ];
    require_once dirname(__DIR__) . '/objects/functions.php';
    $queueTestState = ['saved' => null, 'requeued' => false, 'importedBy' => null];
    register_shutdown_function(function () {
        global $queueTestState;
        echo "\nSTATE:" . json_encode($queueTestState) . "\n";
    });

    class Login
    {
        public static function canUpload() { return $GLOBALS['queueTestScenario']['canUpload'] ?? true; }
        public static function canBulkEncode() { return $GLOBALS['queueTestScenario']['canBulkEncode'] ?? false; }
        public static function isAdmin() { return $GLOBALS['queueTestScenario']['isAdmin'] ?? false; }
        public static function getStreamerId() { return $GLOBALS['queueTestScenario']['streamerId'] ?? 1; }
        public static function getStreamerUser() { return 'user'; }
        public static function getStreamerURL() { return $GLOBALS['queueTestScenario']['streamerURL']; }
        public static function run($user, $pass, $site, $encoded, &$loginError = null)
        {
            global $queueTestScenario;
            if (!isset($queueTestScenario['loginId'])) { throw new RuntimeException('Login::run must not be called'); }
            if (!$queueTestScenario['loginId']) {
                // Login::run leaves the previous session intact when the account changes.
                $loginError = 'The Streamer account changed during sign-in. Please sign in again.';
                return false;
            }
            $queueTestScenario['streamerId'] = $queueTestScenario['loginId'];
            $queueTestScenario['streamerURL'] = $site;
        }
    }

    class Streamer
    {
        public function __construct($id) {}
        public function getPriority() { return 1; }
        public function getSiteURL() { return $GLOBALS['queueTestScenario']['streamerURL']; }
    }

    class Format
    {
        public function __construct($id) {}
        public function getExtension() { return 'mp4'; }
    }

    class Encoder
    {
        const AUDIO_EXTENSIONS = ['mp3'];
        const STATUS_QUEUE = 'queue';
        const STATUS_PACKING = 'packing';
        const STATUS_TRANSFERRING = 'transferring';
        private $id = 0;
        private $fields = [];

        public function __construct($id)
        {
            $job = $GLOBALS['queueTestScenario']['job'] ?? null;
            if (!empty($id) && !empty($job) && (int) $id === (int) $job['id']) {
                $this->id = (int) $job['id'];
                $this->fields = $job;
            }
        }
        public function getId() { return $this->id; }
        public function getStatus() { return $this->fields['status'] ?? 'error'; }
        public function getStreamers_id() { return $this->fields['streamers_id'] ?? 0; }
        public function getFormats_id() { return 1; }
        public function setFormats_idFromOrder($order) {}
        public function __call($name, $arguments)
        {
            if (strpos($name, 'set') === 0) {
                $this->fields[lcfirst(substr($name, 3))] = $arguments[0] ?? null;
            }
        }
        public function save()
        {
            global $queueTestState;
            if ($this->id) {
                $queueTestState['requeued'] = true;
                return $this->id;
            }
            $queueTestState['saved'] = $this->fields;
            return 42;
        }
        public static function deleteEncodedOutputFiles($id) {}
        public static function getVideosId($id) { return (object) ['videos_id' => 7]; }
        public static function sendFile($file = '', $data = null, $format = '', $encoder = null)
        {
            // An import has chosen its account here. Stop before any request to the Streamer.
            $GLOBALS['queueTestState']['importedBy'] = $encoder ? $encoder->getStreamers_id() : 0;
            throw new RuntimeException('sendFile must not be called');
        }
    }

    $_GET = ['ignoreCommandLineInterface' => 1];
    // An explicit format, or decideFormatOrder() asks the (unreachable) Streamer through decideFromPlugin().
    $_POST = $queueTestScenario['post'] + ['inputAutoHLS' => 'true'];
    $_REQUEST = $_POST;
    $source = file_get_contents(dirname(__DIR__) . '/view/' . ($queueTestScenario['view'] ?? 'queue.php'));
    $source = preg_replace('/^[ \t]*require_once .*;\r?$/m', '', $source);
    // Never dispatch the real worker from a test.
    $source = str_replace('execRun();', '', $source);
    eval(substr($source, 5));
    exit(0);
}

function expectQueue($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: {$message}\n";
}

function runQueueChild(array $scenario)
{
    $command = [PHP_BINARY, __FILE__, '--queue-child', base64_encode(json_encode($scenario))];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $state = null;
    if (preg_match('/STATE:(.*)$/m', $output, $matches)) {
        $state = json_decode($matches[1], true);
    }
    return ['output' => $output, 'state' => $state];
}

function startQueueTestServer($dir, $name, $body)
{
    $router = $dir . "/{$name}-router.php";
    file_put_contents($router, $body);
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $port = random_int(20000, 60000);
        // An argument list (no shell), so proc_terminate() stops the server itself.
        $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", $router];
        $process = proc_open($command, [1 => ['file', $dir . "/{$name}.out", 'w'], 2 => ['file', $dir . "/{$name}.err", 'w']], $pipes);
        for ($wait = 0; $wait < 50; $wait++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($socket) {
                fclose($socket);
                return [$process, $port];
            }
            usleep(100000);
        }
        proc_terminate($process);
    }
    throw new RuntimeException("Could not start {$name} server");
}

ob_start();
$global = [
    'systemRootPath' => '',
    'webSiteRootURL' => 'https://encoder.example.test/',
    'allowPrivateNetworkURLs' => true,
    'allowed' => ['mp4', 'mp3'],
];
require_once dirname(__DIR__) . '/objects/functions.php';

$testDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'encoder-queue-source-' . bin2hex(random_bytes(8));
mkdir($testDir . '/encoder/videos', 0700, true);
mkdir($testDir . '/bulk', 0700, true);
ini_set('error_log', $testDir . '/test.log');
$global['systemRootPath'] = $testDir . '/encoder/';
file_put_contents($testDir . '/encoder/videos/configuration.php', '<?php $mysqlPass = "secret";');
file_put_contents($testDir . '/encoder/videos/12_tmpFile.mp4', 'another Streamer job');
file_put_contents($testDir . '/bulk/movie.mp4', 'bulk video');
file_put_contents($testDir . '/bulk/notes.php', 'not media');
$servers = [];

try {
    $publicStreamer = 'https://203.0.113.10/';
    $privateStreamer = 'http://10.1.2.3/';

    // Remote URLs
    expectQueue(getQueueSourceFileURI('https://203.0.113.20/media/video.mp4', $publicStreamer, false) === 'https://203.0.113.20/media/video.mp4', 'Public source URL is accepted');
    expectQueue(getQueueSourceFileURI('https://[2606:4700:4700::1111]/video.mp4', $publicStreamer, false) !== false, 'A public IPv6 literal source is accepted');
    expectQueue(getQueueSourceFileURI('http://[::1]/internal', $publicStreamer, false) === false, 'An unrelated IPv6 loopback source is refused');
    expectQueue(getQueueSourceFileURI('http://[::ffff:127.0.0.1]/internal', $publicStreamer, false) === false, 'An IPv4-mapped loopback source is refused');
    expectQueue(getQueueSourceFileURI('http://[::1]/videos/original_video', 'http://[::1]/', false) !== false, 'The job own private IPv6 Streamer remains allowed');
    expectQueue(getQueueSourceFileURI('http://10.1.2.3/videos/original_video_1', $privateStreamer, false) === 'http://10.1.2.3/videos/original_video_1', 'Private Streamer original on its own host is accepted (Video::queue)');
    expectQueue(getQueueSourceFileURI('https://10.1.2.3/videos/original_video_1', $privateStreamer, false) !== false, 'Same private Streamer over https is accepted');
    expectQueue(getQueueSourceFileURI('http://127.0.0.1:9000/admin', $publicStreamer, false) === false, 'Internal service is refused for another Streamer');
    expectQueue(getQueueSourceFileURI('http://169.254.169.254/latest/meta-data/', $publicStreamer, false) === false, 'Cloud metadata address is refused');
    expectQueue(getQueueSourceFileURI('http://10.1.2.3:9000/admin', $privateStreamer, false) === false, 'Another port on the private Streamer host is refused');
    expectQueue(getQueueSourceFileURI('https://encoder.example.test/videos/configuration.php', $publicStreamer, true) === false, 'This Encoder URL is refused (file move out of videos/)');
    $global['allowPrivateNetworkURLs'] = false;
    expectQueue(getQueueSourceFileURI('http://10.1.2.3/videos/original_video_1', $privateStreamer, false) === false, 'allowPrivateNetworkURLs = false still refuses private sources');
    expectQueue(getQueueSourceFileURI('https://203.0.113.20/media/video.mp4', $publicStreamer, false) !== false, 'allowPrivateNetworkURLs = false still accepts public sources');
    expectQueue($global['allowPrivateNetworkURLs'] === false, 'Network setting is left unchanged');
    $global['allowPrivateNetworkURLs'] = true;
    expectQueue(getQueueSourceFileURI('http://127.0.0.1:9000/admin', $publicStreamer, false) === false && $global['allowPrivateNetworkURLs'] === true, 'Network setting is restored after the private check');

    // Local paths (Bulk Encode)
    expectQueue(getQueueSourceFileURI($testDir . '/bulk/movie.mp4', $publicStreamer, true) === $testDir . '/bulk/movie.mp4', 'Bulk Encode media file is accepted');
    expectQueue(getQueueSourceFileURI($testDir . '/bulk/movie.mp4', $publicStreamer, false) === false, 'Local path is refused without Bulk Encode permission');
    expectQueue(getQueueSourceFileURI($testDir . '/bulk/notes.php', $publicStreamer, true) === false, 'Local non-media file is refused');
    expectQueue(getQueueSourceFileURI($testDir . '/encoder/videos/configuration.php', $publicStreamer, true) === false, 'Encoder configuration.php is refused');
    expectQueue(getQueueSourceFileURI($testDir . '/encoder/videos/12_tmpFile.mp4', $publicStreamer, true) === false, 'Another job file in the Encoder videos/ is refused');
    expectQueue(getQueueSourceFileURI($testDir . '/bulk/../encoder/videos/12_tmpFile.mp4', $publicStreamer, true) === false, 'Dot segments do not escape the videos/ check');
    expectQueue(getQueueSourceFileURI('php://filter/resource=' . $testDir . '/bulk/movie.mp4', $publicStreamer, true) === false, 'Stream wrappers are refused');
    expectQueue(getQueueSourceFileURI($testDir . '/bulk/missing.mp4', $publicStreamer, true) === false, 'Missing local file is refused');

    // videoDownloadedLink
    expectQueue(isQueueDownloadLinkAllowed('https://www.youtube.com/watch?v=abc'), 'Remote download link is accepted');
    expectQueue(isQueueDownloadLinkAllowed('ftp://ftp.example.test/video.mp4'), 'FTP download link is accepted');
    expectQueue(!isEncoderImportAllowed('http://10.0.0.3/media', 'https://203.0.113.20/'), 'Unrelated private import is refused');
    expectQueue(!isEncoderImportAllowed('http://[::1]/media', 'https://203.0.113.20/'), 'Loopback import is refused');
    expectQueue(isEncoderImportAllowed('http://10.0.0.3/media', 'https://10.0.0.3/'), 'Private Streamer keeps its own host');
    expectQueue(!isEncoderImportAllowed('http://10.0.0.3:8080/media', 'https://10.0.0.3/'), 'Different service on the same host is refused');
    expectQueue(!isEncoderImportAllowed('ftp://10.0.0.3/media', 'https://10.0.0.3/'), 'FTP does not inherit the web host exception');
    expectQueue(!isEncoderImportAllowed('https://203.0.113.20/logo.PNG?size=1', ''), 'An image URL is not a video import');
    expectQueue(isEncoderImportAllowed('https://203.0.113.20/watch?v=abc', ''), 'Public media page import is accepted');
    expectQueue(!isQueueDownloadLinkAllowed('/var/www/html/Encoder/videos/encoder-version.lock'), 'Local download link is refused');
    expectQueue(!isQueueDownloadLinkAllowed('file:///etc/passwd'), 'file:// download link is refused');

    // Redirect locations
    expectQueue(getRedirectLocations('https://a.test/x', ['HTTP/1.1 302 Found', 'Location: /y', 'HTTP/1.1 301', 'location: //b.test/z', 'Location: http://c.test/w']) === ['https://a.test/y', 'https://b.test/z', 'http://c.test/w'], 'Relative, absolute and protocol-relative redirects are resolved');
    expectQueue(getRedirectLocations('https://a.test/dir/x?old=1', ['Location: ?new=2']) === ['https://a.test/dir/x?new=2'], 'Query-only redirects preserve the current path');
    expectQueue(getRedirectLocations('https://a.test/dir/x', ['Location: ../video.mp4']) === ['https://a.test/dir/../video.mp4'], 'Path-relative redirects preserve their base directory');
    expectQueue(getRedirectLocations('https://a.test/x', ['Location: http://b.test/y', 'Location: /original']) === ['http://b.test/y', 'https://a.test/original'], 'Duplicate Location headers use the response URL as their base');

    // Real download with redirects: a private Streamer on 127.0.0.1 and an internal service on another port.
    [$servers[], $internalPort] = startQueueTestServer($testDir, 'internal', "<?php file_put_contents(__DIR__ . '/internal-hit', 'hit'); echo 'INTERNAL-SECRET';");
    [$servers[], $streamerPort] = startQueueTestServer($testDir, 'streamer', "<?php\n"
        . "\$path = parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH);\n"
        . "if (\$path === '/original') { echo 'VIDEO-BYTES'; return true; }\n"
        . "if (\$path === '/relative') { header('Location: /original', true, 302); return true; }\n"
        . "if (\$path === '/absolute') { header('Location: http://127.0.0.1:' . \$_SERVER['SERVER_PORT'] . '/original', true, 302); return true; }\n"
        . "if (\$path === '/protocol-relative') { header('Location: //127.0.0.1:' . \$_SERVER['SERVER_PORT'] . '/original', true, 307); return true; }\n"
        . "if (\$path === '/path-relative') { header('Location: original', true, 308); return true; }\n"
        . "if (\$path === '/query-only') { if (empty(\$_GET['done'])) { header('Location: ?done=1', true, 302); } else { echo 'VIDEO-BYTES'; } return true; }\n"
        . "if (\$path === '/duplicate') { header('Location: http://127.0.0.1:1/unused', false, 302); header('Location: /original', false, 302); return true; }\n"
        . "if (\$path === '/loop') { header('Location: /loop', true, 302); return true; }\n"
        . "if (\$path === '/large') { echo str_repeat('LARGE-VIDEO-', 400000); return true; }\n"
        . "if (\$path === '/context') { echo \$_SERVER['HTTP_X_QUEUE_TEST'] ?? 'missing'; return true; }\n"
        . "if (\$path === '/chain') { header('Location: /internal?port=' . intval(\$_GET['port']), true, 302); return true; }\n"
        . "if (\$path === '/internal') { header('Location: http://127.0.0.1:' . intval(\$_GET['port']) . '/', true, 302); return true; }\n"
        . "http_response_code(404);\n");
    $streamerURL = "http://127.0.0.1:{$streamerPort}/";
    $destination = $testDir . '/encoder/videos/1_tmpFile.mp4';
    foreach (['original', 'relative', 'absolute', 'protocol-relative', 'path-relative', 'query-only', 'duplicate'] as $path) {
        @unlink($destination);
        expectQueue(downloadQueueSourceURL($streamerURL . $path, $destination, $streamerURL) && file_get_contents($destination) === 'VIDEO-BYTES', "Streamer source is downloaded ({$path})");
    }
    @unlink($destination);
    expectQueue(!downloadQueueSourceURL("{$streamerURL}internal?port={$internalPort}", $destination, $streamerURL) && !file_exists($destination), 'Redirect to an internal service is refused before the body is saved');
    expectQueue(!file_exists($testDir . '/internal-hit'), 'A refused redirect never contacts the internal service');
    expectQueue(!downloadQueueSourceURL("{$streamerURL}chain?port={$internalPort}", $destination, $streamerURL) && !file_exists($testDir . '/internal-hit'), 'Every hop is checked before connecting in a multi-hop redirect');
    expectQueue(!downloadQueueSourceURL($streamerURL . 'loop', $destination, $streamerURL) && !file_exists($destination), 'Redirect loops fail without saving a body');
    expectQueue(!downloadQueueSourceURL($streamerURL . 'missing', $destination, $streamerURL) && !file_exists($destination), 'HTTP errors do not leave an input file');
    expectQueue(!downloadQueueSourceURL("http://127.0.0.1:{$internalPort}/", $destination, $streamerURL) && !file_exists($destination), 'Internal service URL is refused at download time (jobs queued before the fix)');
    expectQueue(downloadQueueSourceURL($streamerURL . 'large', $destination, $streamerURL) && hash_file('sha256', $destination) === hash('sha256', str_repeat('LARGE-VIDEO-', 400000)), 'A multi-megabyte source is copied completely');
    stream_context_set_default(['http' => ['header' => "X-Queue-Test: inherited\r\n"]]);
    $defaultOptions = stream_context_get_options(stream_context_get_default());
    expectQueue(downloadQueueSourceURL($streamerURL . 'context', $destination, $streamerURL) && file_get_contents($destination) === 'inherited', 'Default HTTP stream options are preserved');
    expectQueue(stream_context_get_options(stream_context_get_default()) === $defaultOptions, 'Per-request redirect handling does not change the default context');

    // The real view/queue.php
    $root = $testDir . '/encoder/';
    $base = ['root' => $root, 'streamerURL' => $publicStreamer, 'streamerId' => 1];
    $loginPost = ['user' => 'bob', 'pass' => 'fixture', 'notifyURL' => 'https://203.0.113.20/',
        'fileURI' => 'https://203.0.113.20/media/video.mp4', 'videos_id' => 1];
    $result = runQueueChild($base + ['loginId' => 2, 'post' => $loginPost]);
    expectQueue(($result['state']['saved']['streamers_id'] ?? 0) === 2, 'An explicit queue login uses the newly signed-in account');
    $result = runQueueChild($base + ['loginId' => 0, 'post' => $loginPost]);
    expectQueue($result['state']['saved'] === null, 'A cancelled queue login never saves a job under the previous session');
    expectQueue(strpos($result['output'], 'account changed') !== false, 'A cancelled queue login reports the account change');
    $import = ['view' => 'youtubeDl.json.php', 'post' => ['user' => 'bob', 'pass' => 'fixture', 'webSiteRootURL' => 'https://203.0.113.20/',
        'videoURL' => 'https://203.0.113.20/media/video.mp4', 'videoTitle' => 'video']];
    $result = runQueueChild($base + $import + ['loginId' => 2]);
    expectQueue(($result['state']['importedBy'] ?? 0) === 2, 'An explicit import login uses the newly signed-in account');
    $result = runQueueChild($base + $import + ['loginId' => 0]);
    expectQueue($result['state']['importedBy'] === null && strpos($result['output'], 'account changed') !== false,
        'A cancelled import login never imports under the previous session');
    unset($import['post']['user'], $import['post']['pass']);
    $result = runQueueChild($base + $import);
    expectQueue(($result['state']['importedBy'] ?? 0) === 1, 'An import without credentials keeps using the session account');
    $result = runQueueChild($base + ['canBulkEncode' => true, 'post' => ['fileURI' => $root . 'videos/configuration.php', 'videos_id' => 1]]);
    expectQueue(empty($result['state']['saved']) && strpos($result['output'], 'not allowed') !== false, 'queue.php refuses the Encoder configuration.php path');
    $result = runQueueChild($base + ['post' => ['fileURI' => 'https://encoder.example.test/videos/configuration.php', 'videos_id' => 1]]);
    expectQueue(empty($result['state']['saved']), 'queue.php refuses an Encoder videos/ URL');
    $result = runQueueChild($base + ['post' => ['fileURI' => 'http://127.0.0.1:9000/admin', 'videos_id' => 1]]);
    expectQueue(empty($result['state']['saved']), 'queue.php refuses an internal URL for a public Streamer');
    $result = runQueueChild($base + ['post' => ['fileURI' => '/x/video.mp4', 'videoDownloadedLink' => '/var/www/x-y', 'videos_id' => 1]]);
    expectQueue(empty($result['state']['saved']), 'queue.php refuses a local videoDownloadedLink');
    $result = runQueueChild(['streamerURL' => $privateStreamer] + $base + ['post' => ['fileURI' => 'http://10.1.2.3/videos/original_video_1', 'videos_id' => 1]]);
    expectQueue(($result['state']['saved']['fileURI'] ?? '') === 'http://10.1.2.3/videos/original_video_1', 'queue.php accepts the Streamer original (Video::queue)');
    $result = runQueueChild($base + ['post' => ['fileURI' => 'https://203.0.113.20/import.m3u8', 'videoDownloadedLink' => 'https://203.0.113.20/import.m3u8', 'videos_id' => 1]]);
    expectQueue(($result['state']['saved']['videoDownloadedLink'] ?? '') === 'https://203.0.113.20/import.m3u8', 'queue.php accepts a sendToEncoder() download link');
    $result = runQueueChild($base + ['canBulkEncode' => true, 'post' => ['fileURI' => $testDir . '/bulk/movie.mp4', 'videos_id' => 1]]);
    expectQueue(($result['state']['saved']['fileURI'] ?? '') === $testDir . '/bulk/movie.mp4', 'queue.php accepts a Bulk Encode file');

    $job = ['id' => 12, 'streamers_id' => 2, 'status' => 'error'];
    $result = runQueueChild(['streamerId' => 2, 'loginId' => 0, 'job' => $job, 'post' => ['id' => 12] + $loginPost] + $base);
    expectQueue($result['state']['requeued'] === false && strpos($result['output'], 'account changed') !== false,
        'A cancelled queue login never re-queues a job owned by the previous session');
    $result = runQueueChild($base + ['job' => $job, 'post' => ['id' => 12, 'fileURI' => 'x']]);
    expectQueue(empty($result['state']['requeued']) && strpos($result['output'], 'your own jobs') !== false, "queue.php refuses re-queuing another Streamer's job");
    $result = runQueueChild(['streamerId' => 0] + $base + ['job' => $job, 'post' => ['id' => 12, 'fileURI' => 'x']]);
    expectQueue(empty($result['state']['requeued']), 'queue.php refuses re-queuing without a login');
    $result = runQueueChild(['streamerId' => 2] + $base + ['job' => $job, 'post' => ['id' => 12, 'fileURI' => 'x']]);
    expectQueue(!empty($result['state']['requeued']), 'queue.php re-queues the Streamer own job');
    $result = runQueueChild($base + ['isAdmin' => true, 'job' => $job, 'post' => ['id' => 12, 'fileURI' => 'x']]);
    expectQueue(!empty($result['state']['requeued']), 'queue.php lets an Encoder admin re-queue any job');

    // Load the real Encoder class with no installation configuration or database connection.
    class ObjectYPT {
        public function __construct($id) { $this->streamers_id = (int) $id; }
    }
    class Login {}
    class Format {}
    class Streamer {
        public static $urls = [];
        private $id;
        public function __construct($id) { $this->id = $id; }
        public function getSiteURL() { return self::$urls[$this->id]; }
    }
    $global['systemRootPath'] = dirname(__DIR__) . '/';
    require_once dirname(__DIR__) . '/objects/Encoder.php';
    $global['systemRootPath'] = $root;
    $global['docker_vars'] = $testDir . '/missing-docker-vars';
    Streamer::$urls = [1 => $streamerURL, 2 => "http://127.0.0.1:{$internalPort}/"];
    @unlink($destination);
    expectQueue(Encoder::getVideoFile($streamerURL . 'original', 1, $streamerURL . 'original', $destination) && file_get_contents($destination) === 'VIDEO-BYTES', 'The real getVideoFile downloads the owning Streamer original');
    expectQueue(is_file($root . 'videos/1_tmpFile_downloadProgress.txt'), 'A successful HTTP download writes its progress marker');
    @unlink($destination);
    $otherURL = Streamer::$urls[2] . 'other.mp4';
    expectQueue(Encoder::getVideoFile($otherURL, 1, $otherURL, $destination) === false && !is_file($destination), 'The real getVideoFile refuses another private Streamer source');
    expectQueue(Encoder::getVideoFile($otherURL, 2, $otherURL, $destination) && strpos(file_get_contents($destination), 'INTERNAL-SECRET') === 0, 'A second independent Streamer downloads its own source');
    @unlink($destination);
    $bulkFile = $testDir . '/bulk/movie.mp4';
    expectQueue(Encoder::getVideoFile($bulkFile, 1, $bulkFile, $destination) && is_file($bulkFile), 'Bulk Encode copies and preserves the original media');
    @unlink($destination);
    $uploadFile = $root . 'videos/original_fixture';
    file_put_contents($uploadFile, 'UPLOADED-VIDEO');
    expectQueue(Encoder::getVideoFile('https://encoder.example.test/videos/original_fixture', 1, $uploadFile, $destination) && !is_file($uploadFile) && file_get_contents($destination) === 'UPLOADED-VIDEO', 'Encoder uploads retain their local move path');
    $global['tablesPrefix'] = '';
    $global['mysqli'] = new class {
        public function real_escape_string($value) { return addslashes($value); }
        public function query($sql) {
            $row = ['id' => 12, 'streamers_id' => 1, 'downloadedFileName' => '/private/other-input'];
            if (preg_match('/AND streamers_id = (\d+)/', $sql, $match) && (int) $match[1] !== $row['streamers_id']) {
                $row = null;
            }
            return new class($row) {
                private $row;
                public function __construct($row) { $this->row = $row; }
                public function fetch_assoc() { return $this->row; }
            };
        }
    };
    expectQueue(empty(Encoder::getFromFileURI('https://source.test/original', 2)), 'A cached input from another Streamer is not reused');
    expectQueue(!empty(Encoder::getFromFileURI('https://source.test/original', 1)), 'The owning Streamer can still reuse its downloaded input');
    expectQueue(Encoder::getFromFileURI('https://source.test/original', 0) === false, 'A cache lookup without a Streamer identity fails closed');
    $exitCode = 0;
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . "\n");
    $exitCode = 1;
}
foreach ($servers as $server) {
    proc_terminate($server);
    proc_close($server);
}
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
    $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
}
@rmdir($testDir);
exit($exitCode);
