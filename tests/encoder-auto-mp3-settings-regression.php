<?php
// php tests/encoder-auto-mp3-settings-regression.php
// Exercise the optional post-encode step without a database, media or network.
if (PHP_SAPI !== 'cli') { exit(1); }

class ObjectYPT {}
class Upload {}
class Encoder {
    public static $lookups = [];
    public function __construct($id) {
        self::$lookups[] = $id;
        if ($id === 42) { throw new mysqli_sql_exception('Queue lookup unavailable'); }
    }
    public function getStreamers_id() { return 2; }
    public static function getTmpFileName($id, $extension) { return 'output.mp4'; }
}
function _error_log($message) {}
function getAdvancedCustomizedObjectData($streamersId = false) {
    $GLOBALS['settingsLookups'][] = $streamersId;
    return (object) ['autoConvertVideosToMP3' => false];
}
$settingsLookups = [];
$global = ['multiResolutionOrder' => []];
require_once dirname(__DIR__) . '/objects/Format.php';

class CompletedVideoFormat extends Format {
    protected $order = 7;
    public static function execOrder($order, $source, $destination, $id) {
        return (object) ['error' => false];
    }
}

$format = new CompletedVideoFormat();
if ($format->run(__FILE__, 42)->error || Encoder::$lookups !== [42] || $settingsLookups !== []) {
    throw new RuntimeException('An unavailable MP3 lookup must preserve the completed video without using browser settings');
}
if ($format->run(__FILE__, 43)->error || $settingsLookups !== [2]) {
    throw new RuntimeException('The next video must still use its own MP3 settings');
}
echo "PASS: an optional MP3 lookup failure preserves the completed video and the next job\n";
