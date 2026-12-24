<?php
// php tests/format-resolution-labels-login-once-regression.php
// Real Format class; Login, Configuration and the database are stubbed, so no request leaves
// the machine. Login::getAllowedResolutions() does not cache a failed login, so each call is a
// new login request with its own timeout: building the labels of the upload page must ask it
// once, with the same labels as always, and must not keep the answer for another Streamer.
if (PHP_SAPI !== 'cli') { exit(1); }

class ObjectYPT {}
class Upload {}
class Configuration {
    public static $selected = [];
    public function getSelectedResolutions() { return self::$selected; }
}
class Login {
    public static $answers = [];
    public static $asked = [];
    public static function getAllowedResolutions($streamersId) {
        self::$asked[] = $streamersId;
        return self::$answers[$streamersId] ?? null;
    }
}
function _error_log($message) {}
$global = [];
require_once dirname(__DIR__) . '/objects/Format.php';

$checks = 0;
function expectLabels($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
// $colors: resolution => Bootstrap label color, in the expected order.
function expectedInfo($colors) {
    $quality = [720 => 'HD', 1080 => 'FHD', 1440 => 'FHD+', 2160 => '4K'];
    $info = [];
    foreach ($colors as $resolution => $color) {
        $badge = isset($quality[$resolution]) ? "<span class=\"label label-danger\">{$quality[$resolution]}</span>" : '';
        $info[] = [
            'resolutionChecked' => 'checked',
            'label' => "<span class='label label-{$color}'>{$resolution}p {$badge} </span>",
            'resolution' => $resolution,
        ];
    }
    return $info;
}
function expectOneLogin($streamersId, $colors, $case) {
    Login::$asked = [];
    $info = Format::getAvailableResolutionsInfoForUser($streamersId);
    expectLabels($info === expectedInfo($colors), "$case: unexpected labels " . json_encode($info));
    expectLabels(Login::$asked === [$streamersId],
        "$case: the allowed resolutions must be asked once, for this Streamer (asked " . json_encode(Login::$asked) . ')');
}

$all = array_fill_keys([240, 360, 480, 540, 720, 1080, 1440, 2160], 'success');
Configuration::$selected = array_keys($all);

// The site is down: the login fails and every resolution is still listed in green.
expectOneLogin(1, $all, 'Failed login');

Login::$answers = [1 => []];
expectOneLogin(1, $all, 'No restriction');

// Two Streamers on one Encoder, one after the other: each one gets its own answer.
Login::$answers = [1 => [480, 720], 2 => [1080]];
expectOneLogin(1, [480 => 'success', 720 => 'success'], 'Streamer A');
expectOneLogin(2, [1080 => 'success'], 'Streamer B');
expectOneLogin(3, $all, 'Streamer C with a failed login');
expectOneLogin(1, [480 => 'success', 720 => 'success'], 'Streamer A again');

// A failed login is not remembered: the next call asks again and gets the restriction.
Login::$answers = [];
expectOneLogin(1, $all, 'Site down');
Login::$answers = [1 => [720]];
expectOneLogin(1, [720 => 'success'], 'Site back');

// Nothing in common with the Encoder: its own resolutions are used, in gray.
Configuration::$selected = [480, 1080];
Login::$answers = [1 => [240]];
expectOneLogin(1, [480 => 'default', 1080 => 'default'], 'No common resolution');

Login::$answers = [1 => [240, 1080]];
expectOneLogin(1, [1080 => 'success'], 'Partly in common');

echo "PASS: $checks resolution label checks\n";
