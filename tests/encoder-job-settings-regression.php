<?php
// php tests/encoder-job-settings-regression.php
// Real settings loader and HLS output selection, with local site fixtures and no media or HTTP.
if (PHP_SAPI !== 'cli') { exit(1); }
class Streamer {
    private $id;
    public function __construct($id) {
        if ($id === 3) { throw new mysqli_sql_exception('Row lookup unavailable'); }
        $this->id = $id;
    }
    public function getId() { return $this->id; }
    public function getSiteURL() { return $GLOBALS['settingsRoot'] . '/' . $this->id . '/'; }
}
class Login {
    public static function getStreamerURL() { return (new Streamer(1))->getSiteURL(); }
}
class Encoder {
    private $site;
    public function __construct($site) { $this->site = $site; }
    public function getId() { return 100 + $this->site; }
    public function getStreamers_id() { return $this->site; }
    public static function nextStage($encoder, $message) {}
}
class MP4Processor {
    public static $jobs = [];
    public static function createMP4($source, $destination, $id) { self::$jobs[] = $id; }
}
$global = ['webSiteRootURL' => 'https://encoder.invalid/', 'docker_vars' => __DIR__ . '/nonexistent-docker-vars'];
require_once dirname(__DIR__) . '/objects/HLSProcessor.php';

$settingsRoot = sys_get_temp_dir() . '/encoder-job-settings-' . bin2hex(random_bytes(6));
try {
    foreach ([1, 2] as $id) {
        $dir = "$settingsRoot/$id/plugin/CustomizeAdvanced";
        mkdir($dir, 0700, true);
        file_put_contents("$dir/advancedCustom.json.php", json_encode([
            'autoConvertToMp4' => $id === 2, 'autoConvertVideosToMP3' => false
        ]));
    }
    $helpers = dirname(__DIR__) . '/objects/functions.php';
    if (!ini_get('allow_url_fopen')) {
        // The cURL fallback expects URLs. Use the local reader for the fixture paths only.
        function readSettingsFixture($file) { return file_get_contents($file); }
        $source = str_replace('url_get_contents($site .', 'readSettingsFixture($site .', file_get_contents($helpers));
        $helpers = "$settingsRoot/functions.php";
        file_put_contents($helpers, $source);
    }
    require_once $helpers;

    // A temporary non-object response must not disable MP4 for later jobs on B.
    $siteBFile = "$settingsRoot/2/plugin/CustomizeAdvanced/advancedCustom.json.php";
    $settingsB = file_get_contents($siteBFile);
    file_put_contents($siteBFile, json_encode(['Temporary site error']));
    HLSProcessor::createMP3AndPM4IfNeed('source', 'output/', new Encoder(2));
    if (MP4Processor::$jobs !== []) {
        throw new RuntimeException('An invalid response must not start an optional conversion');
    }
    // The cURL transport can return a JSON error body even for an HTTP error.
    file_put_contents($siteBFile, json_encode(['error' => true, 'msg' => 'Try again later']));
    if (getAdvancedCustomizedObjectData(2) !== null) {
        throw new RuntimeException('A temporary site error must not be cached as job settings');
    }
    file_put_contents($siteBFile, $settingsB);

    // The browser remains on A. Only B wants an MP4 alongside its HLS output.
    HLSProcessor::createMP3AndPM4IfNeed('source', 'output/', new Encoder(2));
    $browser = getAdvancedCustomizedObjectData();
    if (($browser->autoConvertToMp4 ?? null) !== false || (getAdvancedCustomizedObjectData(1)->autoConvertToMp4 ?? null) !== false) {
        throw new RuntimeException('Both the browser and the job must load the explicit MP4 setting from site A');
    }
    foreach ([1, 2] as $id) {
        HLSProcessor::createMP3AndPM4IfNeed('source', 'output/', new Encoder($id));
    }
    if (MP4Processor::$jobs !== [102, 102]) {
        throw new RuntimeException('HLS must use the job site for MP4 selection, got ' . json_encode(MP4Processor::$jobs));
    }
    if (getAdvancedCustomizedObjectData(0) !== null || getAdvancedCustomizedObjectData(3) !== null) {
        throw new RuntimeException('Missing or unavailable rows must not use browser settings');
    }
    // A queue row deleted while its worker still runs has no streamers_id.
    if (getAdvancedCustomizedObjectData((new Encoder(null))->getStreamers_id()) !== null) {
        throw new RuntimeException('A deleted job must not use browser settings');
    }
    if (getAdvancedCustomizedObjectData() !== $browser || $browser->autoConvertToMp4) {
        throw new RuntimeException('The job must leave browser settings unchanged');
    }
    echo "PASS: HLS uses the settings of each job independently of the browser\n";
} finally {
    foreach ([1, 2] as $id) {
        $dir = "$settingsRoot/$id/plugin/CustomizeAdvanced";
        unlink("$dir/advancedCustom.json.php");
        rmdir($dir);
        rmdir("$settingsRoot/$id/plugin");
        rmdir("$settingsRoot/$id");
    }
    if (is_file("$settingsRoot/functions.php")) { unlink("$settingsRoot/functions.php"); }
    rmdir($settingsRoot);
}
