<?php
// php tests/videos-list-epg-stream-key-regression.php
// Runs the real view/videosListEPG.php, Login and Streamer classes in child processes over a temporary
// videosListToLive tree. The cURL functions are disabled and replaced, so the network is never used.
// Only the site that confirms the posted API secret gets the stream keys, and only its own.
if (PHP_SAPI !== 'cli') { exit(1); }

if (($argv[1] ?? '') === '--child') {
    $GLOBALS['childDir'] = $argv[2];
    $GLOBALS['childCase'] = json_decode(base64_decode($argv[3]), true);
    $_COOKIE = $_SESSION = [];
    $_POST = $GLOBALS['childCase']['post'] ?? [];
    $_GET = $GLOBALS['childCase']['get'] ?? [];
    $_REQUEST = $_GET + $_POST;
    // PHP allows declaring the functions named in disable_functions
    if (!function_exists('curl_init')) {
        eval('function curl_init($url) { return (object) ["url" => $url, "options" => []]; }
        function curl_setopt_array($curl, $options) { $curl->options = $options; return true; }
        function curl_exec($curl) { return answerAsSite($curl); }
        function curl_getinfo($curl, $option) { return $option === CURLINFO_HTTP_CODE ? $curl->status : ($curl->redirectURL ?? ""); }
        function curl_close($curl) {}');
    }
    require $argv[2] . '/view/videosListEPG.php';
    exit;
}

$configuration = <<<'CONFIG'
<?php
class ObjectYPT { public function __construct($id) {} }
class Configuration {
    public function getAllowedStreamersURL() { return $GLOBALS['childCase']['allowed'] ?? ''; }
}
class EPGTestDatabase {
    public $num_rows = 0;
    public function prepare($sql) { return $this; }
    public function bind_param($types, ...$params) {
        $this->num_rows = (int) in_array(strtolower($params[0]), array_map('strtolower', array_keys(EPG_TEST_SITES)), true);
        return true;
    }
    public function execute() { return true; }
    public function store_result() { return true; }
    public function close() {}
}
// The answers of plugin/API/get.json.php?APIName=isAPISecretValid of each site
function answerAsSite($curl) {
    file_put_contents($GLOBALS['childDir'] . '/requests.log', json_encode([$curl->url, $curl->options[CURLOPT_POSTFIELDS] ?? '',
        $curl->options[CURLOPT_FOLLOWLOCATION] ?? null, $curl->options[CURLOPT_SSL_VERIFYPEER] ?? null]) . "\n", FILE_APPEND);
    if (isset($GLOBALS['childCase']['redirects'][$curl->url])) {
        $curl->status = 301;
        $curl->redirectURL = $GLOBALS['childCase']['redirects'][$curl->url];
        return '{"error":false,"message":"APISecret is valid"}';
    }
    $curl->status = $GLOBALS['childCase']['status'] ?? 200;
    if (isset($GLOBALS['childCase']['body'])) { return $GLOBALS['childCase']['body']; }
    parse_str($curl->options[CURLOPT_POSTFIELDS], $fields);
    foreach (EPG_TEST_SITES as $site => $secret) {
        if ($curl->url === $site . 'plugin/API/get.json.php' && $fields['APIName'] === 'isAPISecretValid') {
            $valid = trim($fields['APISecret']) === $secret;
            return json_encode(['error' => !$valid, 'message' => $valid ? 'APISecret is valid' : 'APISecret is invalid']);
        }
    }
    $curl->status = 404;
    return '';
}
function get_domain($url) { return strtolower((string) parse_url($url, PHP_URL_HOST)); }
function addLastSlash($word) { return $word . (substr($word, -1) === '/' ? '' : '/'); }
function getExternalHttpUrlForShell($url, $context = '') { return filter_var($url, FILTER_VALIDATE_URL) ? $url : false; }
function getSelfUserAgent() { return 'AVideoEncoder regression'; }
function remove_utf8_bom($text) { return $text; }
function _error_log($message) { error_log($message); }
if (!empty($GLOBALS['childCase']['databaseDown'])) { throw new Exception('no database'); }
date_default_timezone_set('Asia/Tokyo'); // as include_config.php can do
$global = ['tablesPrefix' => '', 'mysqli' => new EPGTestDatabase(), 'systemRootPath' => dirname(__DIR__) . '/'];
CONFIG;

$one = 'https://one.invalid/';
$two = 'https://two.invalid/';
$onePath = 'https://one.invalid/second/';
$onePort = 'https://one.invalid:8443/';
$blank = 'https://blank.invalid/';
$plain = 'http://plain.invalid/'; // registered with http, and its server sends every request to https
$secrets = [$one => 'SecretOne', $two => 'SecretTwo', $onePath => 'SecretPath', $onePort => 'SecretPort', $blank => '',
    $plain => 'SecretPlain', 'http://plain.invalid:80/' => 'SecretPlain', 'https://plain.invalid/' => 'SecretPlain'];
$configuration .= "\nconst EPG_TEST_SITES = " . var_export($secrets, true) . ";\n";
// EPG file => [site, playlists_id, key]
$epgFiles = [
    'one.invalid/epg/channel_1_playlist_11.json' => [$one, 11, 'KeyOne'],
    'one.invalid/epg/channel_2_playlist_12.json' => [$onePath, 12, 'KeyPath'],
    'one.invalid/epg/channel_3_playlist_13.json' => [$onePort, 13, 'KeyPort'],
    'two.invalid/epg/channel_1_playlist_11.json' => [$two, 11, 'KeyTwo'],
    'plain.invalid/epg/channel_1_playlist_11.json' => [$plain, 11, 'KeyPlain'],
];

$root = dirname(__DIR__);
$testDir = sys_get_temp_dir() . '/videos-list-epg-' . bin2hex(random_bytes(6));
$failures = [];
$checks = 0;
$check = function ($condition, $message) use (&$failures, &$checks) {
    ++$checks;
    if (!$condition) { $failures[] = $message; }
};
$run = function ($case) use ($testDir) {
    $command = [PHP_BINARY, '-d', 'disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo,curl_close',
        '-d', 'allow_url_fopen=0', '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'date.timezone=UTC',
        '-d', 'error_log=' . $testDir . '/test.log', '-d', 'sys_temp_dir=' . $testDir . '/tmp',
        __FILE__, '--child', $testDir, base64_encode(json_encode($case))];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    return $output;
};
$requests = function () use ($testDir) {
    return is_file($testDir . '/requests.log') ? array_map('json_decode', file($testDir . '/requests.log')) : [];
};
// The keys in the answer. liveDir must come and go together with its key.
$keysOf = function ($output) use ($check, $epgFiles) {
    $keys = [];
    $entries = 0;
    foreach (json_decode($output, true)['sites'] ?? [] as $site) {
        foreach ($site['channels'] as $channel) {
            foreach ($channel['playlists'] as $playlist) {
                ++$entries;
                $check(isset($playlist['key']) === isset($playlist['liveDir']), 'key and liveDir must be returned together');
                if (isset($playlist['key'])) { $keys[] = $playlist['key']; }
            }
        }
    }
    $check($entries === count($epgFiles), "the schedule must always have every playlist, got $entries: " . substr($output, 0, 300));
    sort($keys);
    return $keys;
};
$forgetVerifications = function () use ($testDir) {
    foreach (array_merge(glob($testDir . '/tmp/*'), glob($testDir . '/requests.log')) as $file) { unlink($file); }
};
$credential = function ($site, $secret) { return ['webSiteRootURL' => $site, 'APISecret' => $secret]; };

try {
    foreach (['', '/objects', '/videos', '/view', '/tmp', '/videos/videosListToLive', '/videos/videosListToLive/one.invalid',
        '/videos/videosListToLive/two.invalid', '/videos/videosListToLive/one.invalid/epg', '/videos/videosListToLive/two.invalid/epg',
        '/videos/videosListToLive/plain.invalid', '/videos/videosListToLive/plain.invalid/epg'] as $dir) {
        mkdir($testDir . $dir, 0700);
    }
    file_put_contents($testDir . '/videos/configuration.php', $configuration);
    file_put_contents($testDir . '/objects/Configuration.php', "<?php\n");
    foreach (['objects/Login.php', 'objects/Streamer.php', 'view/videosListEPG.php'] as $file) {
        copy($root . '/' . $file, $testDir . '/' . $file);
    }
    $created = time() - 60;
    foreach ($epgFiles as $file => [$site, $playlists_id, $key]) {
        $link = "{$site}live/0/My Channel?playlists_id_live={$playlists_id}";
        file_put_contents($testDir . '/videos/videosListToLive/' . $file, json_encode(['users_id' => 1, 'name' => 'My Channel', 'icon' => 'i',
            'bg' => 'b', 'link' => $link, 'embedlink' => $link . '&embed=1', 'playlists_id' => $playlists_id, 'key' => $key, 'live_servers_id' => 0,
            'created' => $created, 'programme' => [['id' => $playlists_id, 'title' => 'Movie', 'duration_seconds' => 3600]]]));
    }

    // [name, expected keys, case]
    $cases = [
        ['anonymous', [], []],
        ['site one', ['KeyOne'], ['post' => $credential($one, 'SecretOne')]],
        ['site two', ['KeyTwo'], ['post' => $credential($two, 'SecretTwo')]],
        ['no trailing slash', ['KeyOne'], ['post' => $credential('https://one.invalid', 'SecretOne')]],
        ['another path of the same host', ['KeyPath'], ['post' => $credential($onePath, 'SecretPath')]],
        ['another port of the same host', ['KeyPort'], ['post' => $credential($onePort, 'SecretPort')]],
        ['allowed site', ['KeyOne'], ['post' => $credential($one, 'SecretOne'), 'allowed' => $one]],
        ['invalid secret', [], ['post' => $credential($one, 'Wrong')]],
        ['secret of the other site', [], ['post' => $credential($one, 'SecretTwo')]],
        ['site outside the allowlist', [], ['post' => $credential($two, 'SecretTwo'), 'allowed' => $one]],
        ['unregistered site', [], ['post' => $credential('https://other.invalid/', 'SecretOne')]],
        ['blank secret of a site without one', [], ['post' => $credential($blank, ' ')]],
        ['secret only', [], ['post' => ['APISecret' => 'SecretOne']]],
        ['site only', [], ['post' => ['webSiteRootURL' => $one]]],
        ['credential in the URL', [], ['get' => $credential($one, 'SecretOne')]],
        ['lists instead of text', [], ['post' => ['webSiteRootURL' => [$one], 'APISecret' => ['SecretOne']]]],
        ['query in the site address', [], ['post' => $credential($one . '?a=', 'SecretOne')]],
        ['redirect', [], ['post' => $credential($one, 'SecretOne'), 'status' => 302, 'body' => '{"error":false,"message":"APISecret is valid"}']],
        ['server error', [], ['post' => $credential($one, 'SecretOne'), 'status' => 500, 'body' => '{"error":false,"message":"APISecret is valid"}']],
        ['API plugin disabled', [], ['post' => $credential($one, 'SecretOne'), 'body' => '{"error":true,"message":"API Plugin disabled"}']],
        ['answer without error field', [], ['post' => $credential($one, 'SecretOne'), 'body' => '{"message":"ok"}']],
        ['generic success without confirmation', [], ['post' => $credential($one, 'Wrong'), 'body' => '{"error":false}']],
        ['contradictory answer', [], ['post' => $credential($one, 'Wrong'), 'body' => '{"error":false,"message":"APISecret is invalid"}']],
        ['network failure', [], ['post' => $credential($one, 'SecretOne'), 'status' => 0, 'body' => false]],
        ['answer that is not JSON', [], ['post' => $credential($one, 'SecretOne'), 'body' => '<html></html>']],
        ['database down', [], ['post' => $credential($one, 'SecretOne'), 'databaseDown' => true]],
    ];
    foreach ($cases as [$name, $expected, $case]) {
        $forgetVerifications();
        $keys = $keysOf($run($case));
        $check($keys === $expected, "$name: expected " . json_encode($expected) . ', got ' . json_encode($keys));
        foreach ($requests() as [$url, $fields, $follow, $verifyTLS]) {
            $check(!str_contains($url, 'Secret') && !str_contains($url, '?'), "$name: the secret must not be in the URL");
            $check($follow === false && $verifyTLS === true, "$name: no redirects, and TLS is verified");
        }
    }

    // A site registered with http can send every request to https: only that same address gets the secret, once.
    $api = 'plugin/API/get.json.php';
    foreach ([
        ['same address with https', ['KeyPlain'], $plain, 'SecretPlain', ["https://plain.invalid/$api"]],
        ['same address with the default port', ['KeyPlain'], $plain, 'SecretPlain', ["https://plain.invalid:443/$api"]],
        ['same address with explicit HTTP port', ['KeyPlain'], 'http://plain.invalid:80/', 'SecretPlain', ["https://plain.invalid/$api"]],
        ['non-default HTTPS port 80', [], 'http://plain.invalid:80/', 'SecretPlain', ["https://plain.invalid:80/$api"]],
        ['same address with the host in capitals', ['KeyPlain'], $plain, 'SecretPlain', ["https://PLAIN.invalid/$api"]],
        ['the same address again', [], $plain, 'SecretPlain', ["http://plain.invalid:80/$api"]],
        ['same address with https, wrong secret', [], $plain, 'Wrong', ["https://plain.invalid/$api"]],
        ['another host', [], $plain, 'SecretPlain', ["https://two.invalid/$api"]],
        ['another path', [], $plain, 'SecretPlain', ["https://plain.invalid/other/$api"]],
        ['another port', [], $plain, 'SecretPlain', ["https://plain.invalid:8443/$api"]],
        ['an added query', [], $plain, 'SecretPlain', ["https://plain.invalid/$api?a=1"]],
        ['a second redirect', [], $plain, 'SecretPlain', ["https://plain.invalid/$api", "https://plain.invalid/$api"]],
        ['https to http', [], $two, 'SecretTwo', ["http://two.invalid/$api"]],
    ] as [$name, $expected, $site, $secret, $targets]) {
        $forgetVerifications();
        $redirects = [$site . $api => $targets[0]] + (isset($targets[1]) ? [$targets[0] => $targets[1]] : []);
        $check($keysOf($run(['post' => $credential($site, $secret), 'redirects' => $redirects])) === $expected, "redirect to $name");
        $urls = array_column($requests(), 0);
        $check($urls === array_merge([$site . $api], str_starts_with($name, 'same') || isset($targets[1]) ? ["https://plain.invalid/$api"] : []),
            "redirect to $name: requests " . json_encode($urls));
        $check(array_unique(array_column($requests(), 2)) === [false], "redirect to $name: cURL must not follow it");
    }

    // Without a credential the answer is the same except for key and liveDir, also with date_default_timezone
    $forgetVerifications();
    foreach ([[], ['date_default_timezone' => 'America/Sao_Paulo']] as $get) {
        $withKeys = json_decode($run(['get' => $get, 'post' => $credential($one, 'SecretOne')]), true);
        $anonymous = json_decode($run(['get' => $get]), true);
        $playlist = $withKeys['sites']['one.invalid']['channels'][1]['playlists'][11];
        $check(($playlist['liveDir'] ?? '') === '/HLS/live/KeyOne_11/', 'liveDir of the own playlist');
        $timezone = new DateTimeZone($get['date_default_timezone'] ?? 'UTC');
        $startDate = (new DateTime('@' . $created))->setTimezone($timezone)->format('Y-m-d H:i:s');
        $check($playlist['programme'][0]['start_date'] === $startDate, 'the dates use the requested timezone');
        unset($withKeys['sites']['one.invalid']['channels'][1]['playlists'][11]['key'], $withKeys['sites']['one.invalid']['channels'][1]['playlists'][11]['liveDir']);
        foreach ([&$withKeys, &$anonymous] as &$answer) {
            // They depend on the second of the request
            array_walk_recursive($answer, function (&$value, $name) {
                if (in_array($name, ['generated', 'generated_date', 'current', 'seconds_left_to_finish'], true)) { $value = 0; }
            });
        }
        unset($answer);
        $check($withKeys === $anonymous, 'the rest of the answer must not change');
    }

    // A confirmation is reused for the same site and secret only, and it expires
    $forgetVerifications();
    $keysOf($run(['post' => $credential($one, 'SecretOne')]));
    $check($keysOf($run(['post' => $credential($one, 'SecretOne')])) === ['KeyOne'], 'cached confirmation');
    $check(count($requests()) === 1, 'the second request must use the cached confirmation');
    $check($keysOf($run(['post' => $credential($one, 'Wrong')])) === [], 'another secret must not use the cached confirmation');
    $check($keysOf($run(['post' => $credential($two, 'SecretOne')])) === [], 'another site must not use the cached confirmation');
    $check($keysOf($run(['post' => $credential($one, 'SecretOne'), 'allowed' => $two])) === [], 'a site removed from the allowlist must not use it');
    $check(count($requests()) === 3, 'only a confirmed answer is cached');
    foreach (glob($testDir . '/tmp/encoder_api_secret_ok_*') as $file) {
        $check(!str_contains(file_get_contents($file), 'SecretOne'), 'the cache must not have the secret');
        touch($file, time() - 301);
    }
    $check($keysOf($run(['post' => $credential($one, 'SecretOne'), 'status' => 500])) === [], 'an expired confirmation must not be used');

    // Hiding the key from the answer must never remove it from the EPG file.
    foreach ($epgFiles as $file => [$site, $playlists_id, $key]) {
        $check(json_decode(file_get_contents($testDir . '/videos/videosListToLive/' . $file))->key === $key, "$file must keep its key");
    }
    $log = is_file($testDir . '/test.log') ? file_get_contents($testDir . '/test.log') : '';
    $check(!preg_match('/Secret(One|Two|Path|Port|Plain)/', $log), 'the secrets must not be logged');

    // The same files must not be downloadable from the web server
    preg_match('/RewriteRule (\S*videosListToLive\S*json\S*) - \[F,L,NC\]/', file_get_contents($root . '/.htaccess'), $rule);
    $check(!empty($rule[1]) && preg_match('~' . $rule[1] . '~i', 'videos/videosListToLive/one.invalid/epg/channel_1_playlist_11.json') === 1,
        '.htaccess must deny the EPG files');
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    unset($files, $file);
    rmdir($testDir);
}
if ($failures) {
    fwrite(STDERR, 'FAIL: ' . implode(PHP_EOL . 'FAIL: ', array_unique($failures)) . PHP_EOL);
    exit(1);
}
echo "PASS: $checks videosListEPG stream key checks\n";
