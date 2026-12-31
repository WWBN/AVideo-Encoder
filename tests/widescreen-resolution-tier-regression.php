<?php
// php tests/widescreen-resolution-tier-regression.php
// Real VideoTier, HLSProcessor, MP4Processor and Format command builders. FFmpeg and FFprobe
// are replaced by a small PHP script that answers with the size written in the file name, so
// no media is read or encoded. A widescreen 1080p master (1920x1040, 1920x800) must get its
// 1080p version; 16:9, 4:3, portrait and rotated sources must keep the height-only selection.
if (PHP_SAPI !== 'cli') { exit(1); }

class ObjectYPT {
    public static $template;
    public function __construct($id = 0) {
        if (!$this instanceof Format) { return; }
        $this->extension = $id === 32 ? 'webm' : 'mp4';
        $this->code = self::$template ?? '-vf scale=-2:{$resolution} -b:v {$bitrate}k -y {$destinationFile}';
    }
}
class Upload {}
class Configuration {
    public static $selected = [];
    public static $gpu = false;
    public function getGpuEncoder() { return self::$gpu; }
    public function getSelectedResolutions() { return self::$selected; }
}
class Login {
    public static function getAllowedResolutions($streamersId) { return $streamersId === 2 ? [720] : null; }
}
class Encoder {
    private $site;
    public function __construct($id) { $this->site = $id; }
    public function getId() { return 1; }
    public function getStreamers_id() { return $this->site; }
    public static function nextStage($encoder, $message) {}
    // The stub produces no progress log, so validation stops before packaging.
    public function exec($command, &$output, &$exit) { $exit = 0; }
    public static function getTmpFileName($id, $format, $resolution = '') {
        if ($id === 3) {
            // A job deleted during encoding no longer has a streamers_id.
            static $attempts = 0;
            if (++$attempts > 1) { throw new RuntimeException('Repeated a missing destination without advancing'); }
            return false;
        }
        return "out_{$resolution}.{$format}";
    }
}
$tierSettings = new stdClass();
function getAdvancedCustomizedObjectData($streamersId) { return $GLOBALS['tierSettings']; }
function _error_log($message) {}
function removeUserAgentIfNotURL($command) { return $command; }
function replaceFFMPEG($command) { return $command; }
function getFFprobeArgv() { return ['fixture-ffprobe']; }
function execArgv(array $args, &$lines = null) {
    if (array_shift($args) !== 'fixture-ffprobe' || $args[count($args) - 2] !== '-i') {
        throw new RuntimeException('Use getFFprobeArgv() and a single literal input argument');
    }
    $process = proc_open(array_merge([PHP_BINARY, '-n', $GLOBALS['tierDir'] . '/tool.php', 'ffprobe'], $args),
        [1 => ['pipe', 'w']], $pipes);
    $lines = [stream_get_contents($pipes[1])];
    fclose($pipes[1]);
    return proc_close($process);
}
function get_ffmpeg() { return $GLOBALS['tierTool'] . ' ffmpeg'; }

$tierDir = str_replace('\\', '/', sys_get_temp_dir()) . '/encoder-tier-' . bin2hex(random_bytes(6));
mkdir("$tierDir/videos", 0700, true);
$tierLog = "$tierDir/probe.log";
$tierTool = escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$tierDir/tool.php");
file_put_contents("$tierDir/tool.php", '<?php
if ($argv[1] !== "ffprobe") {
    $input = $argv[array_search("-i", $argv, true) + 1];
    file_put_contents(__DIR__ . "/ffmpeg.log", $input . "\n", FILE_APPEND);
    exit(0);
}
$file = end($argv);
file_put_contents(__DIR__ . "/probe.log", basename($file) . "\n", FILE_APPEND);
if (!is_file($file)) { exit(1); }
// FFprobe 4.x: "No match for section \'stream_side_data\'"
if (preg_match("/(^|:)stream_side_data(=|:|$)/", implode(" ", $argv))) { exit(1); }
$audio = ["codec_type" => "audio", "index" => 3, "tags" => ["language" => "eng", "title" => "English"]];
if (basename($file) === "audio.mp4") { echo json_encode(["streams" => [$audio]]); exit(0); }
if (basename($file) === "empty.mp4") { echo json_encode(["streams" => []]); exit(0); }
if (!preg_match("/(\d+)x(\d+)(?:_(tag|side)(-?\d+))?/", basename($file) . " " . file_get_contents($file), $m)) { exit(1); }
$stream = ["codec_type" => "video", "width" => (int) $m[1], "height" => (int) $m[2]];
if (($m[3] ?? "") === "tag") { $stream["tags"] = ["rotate" => $m[4]]; }
if (($m[3] ?? "") === "side") { $stream["side_data_list"] = [["side_data_type" => "x"], ["rotation" => (int) $m[4]]]; }
if (preg_match("/fps(\d+)/", $file, $fps)) { $stream["r_frame_rate"] = $stream["avg_frame_rate"] = $fps[1] . "/1"; }
$streams = [$stream];
if (strpos($file, "with-audio") !== false) { $streams = [$audio, $stream, $audio]; }
// FFprobe leaves codec_type out of the JSON for a stream of an unknown type (common in TS recordings)
if (strpos($file, "unknown-stream") !== false) { $streams = [["index" => 0], $stream, $audio]; }
if (strpos($file, "cover") !== false) {
    $cover = ["disposition" => ["attached_pic" => 1], "r_frame_rate" => "90000/1", "avg_frame_rate" => "0/0"] + $stream;
    $streams = [$audio, $cover];
    if (strpos($file, "movie") !== false) { $streams[] = ["width" => 1920, "height" => 1040] + $stream; }
}
$format = strpos($file, "still") !== false ? "png_pipe" : "mov,mp4,m4a,3gp,3g2,mj2";
echo json_encode(["format" => ["format_name" => $format], "streams" => $streams]);
');

$global = ['systemRootPath' => "$tierDir/"];
require_once dirname(__DIR__) . '/objects/Format.php';

$checks = 0;
function expectTier($expected, $actual, $message) {
    global $checks;
    if ($expected !== $actual) {
        throw new RuntimeException("$message: expected " . json_encode($expected) . ', got ' . json_encode($actual));
    }
    ++$checks;
}
function tierSource($name) {
    global $tierDir;
    $file = "$tierDir/$name.mp4";
    file_put_contents($file, 'x');
    return $file;
}
function probeCount() {
    return is_file($GLOBALS['tierLog']) ? count(file($GLOBALS['tierLog'])) : 0;
}
// folder => [RESOLUTION of the master playlist, height given to FFmpeg]
function hlsOutputs($file) {
    static $job = 0;
    $dir = $GLOBALS['tierDir'] . '/hls' . ++$job;
    list($output, $command) = HLSProcessor::createHLSWithAudioTracks($file, "$dir.mp4", 1);
    preg_match_all('~RESOLUTION=(\d+x\d+),FRAME-RATE=[\d.]+\s+(res\d+)/index\.m3u8~', file_get_contents("{$output}index.m3u8"), $playlist);
    preg_match_all('~scale=-2:(\d+) .*?/(res\d+)/index\.m3u8~', $command, $scales);
    expectTier($playlist[2], $scales[2], 'The playlist and the FFmpeg command must have the same folders');
    $outputs = [];
    foreach ($playlist[2] as $i => $folder) {
        expectTier(true, is_dir($output . $folder), "$folder must exist");
        $outputs[$folder] = [$playlist[1][$i], (int) $scales[1][$i]];
    }
    return $outputs;
}
// tier in the file name => height given to FFmpeg (null: no scale, original size)
function dynamicOutputs($file, $formatId, $site = 1) {
    $method = new ReflectionMethod('Format', 'getDynamicCommandFromFormat');
    $method->setAccessible(true);
    $command = $method->invoke(null, $file, $site, $formatId);
    preg_match_all('~(?:scale=-2:(\d+) |-codec:v libx264 )[^{]*?out_(\d+)\.(?:mp4|webm)~', $command, $m);
    $outputs = [];
    foreach ($m[2] as $i => $tier) { $outputs[$tier] = $m[1][$i] === '' ? null : (int) $m[1][$i]; }
    return $outputs;
}
function singleOutput($file, $max) {
    $result = MP4Processor::createMP4MaxResolutionFromQueueId($file, 1, $max);
    preg_match('~scale=-2:(\d+) .*out_(\d+)\.mp4~', $result->code, $m);
    return [(int) $m[2], (int) $m[1]];
}

try {
    Configuration::$selected = [1080];
    $method = new ReflectionMethod('Format', 'getDynamicCommandFromFormat');
    expectTier('', $method->invoke(null, tierSource('deleted1920x800'), 3, 31), 'Stop when the destination is missing');
    Configuration::$selected = [720, 1080];

    // source => folder => [RESOLUTION, FFmpeg height]
    $cases = [
        // Wider than 16:9: chosen by width, inside the 16:9 frame of the tier
        '1920x1040' => ['res720' => ['1278x692', 692], 'res1080' => ['1920x1040', 1040]],
        '1920x800' => ['res720' => ['1276x532', 532], 'res1080' => ['1920x800', 800]],
        '1916x1036' => ['res720' => ['1280x692', 692], 'res1080' => ['1916x1036', 1036]],
        '2560x1080' => ['res720' => ['1280x540', 540], 'res1080' => ['1920x810', 810]],
        '1919x1037' => ['res720' => ['1276x690', 690], 'res1080' => ['1918x1036', 1036]],
        '1919x800' => ['res720' => ['1276x532', 532], 'res1080' => ['1914x798', 798]],
        '1921x1080' => ['res720' => ['1280x720', 720], 'res1080' => ['1918x1078', 1078]],
        '1882x800' => ['res720' => ['1280x544', 544], 'res1080' => ['1882x800', 800]],
        '3840x1600' => ['res720' => ['1276x532', 532], 'res1080' => ['1920x800', 800]],
        // More than 2% narrower than 1920: not a 1080p master
        '1880x800' => ['res720' => ['1278x544', 544]],
        '1280x536' => ['res720' => ['1280x536', 536]],
        // Height-only tier selection and scale stay unchanged. RESOLUTION must match
        // the actual even width after FFmpeg autorotation and scale=-2:height.
        '1920x1080' => ['res720' => ['1280x720', 720], 'res1080' => ['1920x1080', 1080]],
        '1440x1080' => ['res720' => ['960x720', 720], 'res1080' => ['1440x1080', 1080]],
        '1080x1920' => ['res720' => ['406x720', 720], 'res1080' => ['608x1080', 1080]],
        '1920x800_tag90' => ['res720' => ['300x720', 720]],
        '1920x800_side-90' => ['res720' => ['300x720', 720]],
        '1920x1040_side180' => ['res720' => ['1330x720', 720]],
        '1920x800_tag45' => ['res720' => ['1728x720', 720]],
        'still1920x800' => ['res720' => ['1728x720', 720]],
        '1920x1080_side90' => ['res720' => ['406x720', 720], 'res1080' => ['608x1080', 1080]],
        // 16:9 rounded up to an even width must not lose one or two lines
        '1366x768' => ['res720' => ['1280x720', 720]],
    ];
    foreach ($cases as $name => $expected) {
        $file = tierSource($name);
        $before = probeCount();
        expectTier(0, HLSProcessor::countAudioTracks($file), "Stage count $name");
        expectTier($expected, hlsOutputs($file), "HLS $name");
        $heights = [];
        foreach ($expected as $folder => $size) { $heights[substr($folder, 3)] = $size[1]; }
        expectTier($heights, dynamicOutputs($file, 31), "Dynamic MP4 $name");
        expectTier($heights, dynamicOutputs($file, 32), "Dynamic WebM $name");
        $tier = max(array_map('intval', array_keys($heights)));
        expectTier([$tier, $heights[$tier]], singleOutput($file, 1080), "Single MP4 $name");
        expectTier([720, $heights[720]], singleOutput($file, 720), "Single MP4 limited to 720 $name");
        expectTier(1, probeCount() - $before, "The size of $name must be probed once");
    }

    foreach (array_keys(Format::ENCODING_SETTINGS) as $tier) {
        $firstWidth = (int) ceil($tier * 16 * 98 / 900);
        expectTier($tier, VideoTier::getTierHeight(tierSource($firstWidth . 'x200')), "Exact 2% boundary for $tier");
        expectTier(true, VideoTier::getTierHeight(tierSource(($firstWidth - 1) . 'x200')) < $tier, "Outside 2% for $tier");
    }
    Configuration::$selected = [2160];
    expectTier(['res2160' => ['3840x1600', 1600]], hlsOutputs(tierSource('3840x1600')), '4K wide master');
    Configuration::$selected = [480];
    expectTier(['res480' => ['854x480', 480]], hlsOutputs(tierSource('854x480')), 'HLS 854x480');

    // Below every enabled resolution: the lowest folder is used and a widescreen source is not enlarged
    Configuration::$selected = [720, 1080];
    expectTier(['res720' => ['640x272', 272]], hlsOutputs(tierSource('640x272')), 'HLS fallback');
    expectTier(['res720' => ['960x720', 720]], hlsOutputs(tierSource('320x240')), 'HLS fallback, 4:3 as before');
    expectTier(['360' => null], dynamicOutputs(tierSource('640x272'), 31), 'Dynamic MP4 fallback');
    expectTier(['360' => 274], dynamicOutputs(tierSource('700x301'), 31), 'Odd MP4 fallback fits its frame');
    $webm = $method->invoke(null, tierSource('700x301'), 1, 32);
    expectTier(true, str_contains($webm, 'scale=-2:274') && !str_contains($webm, 'libx264'),
        'Odd WebM fallback uses a WebM codec and an even scale');
    ObjectYPT::$template = 'source={$height} scale=-2:{$resolution} rate={$minrate}/{$bitrate}/{$maxrate}/{$bufsize}/{$audioBitrate} {$destinationFile}';
    $custom = $method->invoke(null, tierSource('1920x800'), 1, 31);
    expectTier(true, str_contains($custom, 'source=800 scale=-2:800 rate=3000/4000/4000/8000/128 out_1080.mp4'),
        'Custom templates keep the original source height, tier bitrates and destination');
    ObjectYPT::$template = null;

    $file = tierSource('shared1920x800');
    $before = probeCount();
    expectTier([720 => 532, 1080 => 800], dynamicOutputs($file, 31), 'Unrestricted Streamer');
    expectTier([720 => 532], dynamicOutputs($file, 31, 2), 'Restricted Streamer with the same source');
    expectTier([720 => 532, 1080 => 800], dynamicOutputs($file, 31), 'Restriction stays with the job site');
    expectTier(1, probeCount() - $before, 'Only the file facts are shared');

    // "Save the original video resolution" must not repeat the version of the source size
    $tierSettings->saveOriginalVideoResolution = true;
    expectTier(['720' => 692, '1080' => 1040], dynamicOutputs(tierSource('1920x1040'), 31), 'Original already created');
    Configuration::$selected = [720];
    expectTier(['720' => 692, '1080' => null], dynamicOutputs(tierSource('1920x1040'), 31), 'Original added');
    unset($tierSettings->saveOriginalVideoResolution);

    // Every output height is even and never larger than the source
    foreach (['1919x801', '1919x800', '1920x1039', '1921x1080', '3840x1607', '4096x2160'] as $name) {
        $file = tierSource($name);
        [$sourceWidth, $sourceHeight] = array_map('intval', explode('x', $name));
        foreach (array_keys(Format::ENCODING_SETTINGS) as $tier) {
            $height = VideoTier::getOutputHeight($file, $tier);
            expectTier(true, $height % 2 === 0 && $height <= $tier && $height <= $sourceHeight,
                "Output height $height of $name for $tier");
            $width = 2 * round($height * $sourceWidth / $sourceHeight / 2);
            expectTier(true, $width <= $sourceWidth && $width <= 2 * round($tier * 8 / 9), "Output width $width of $name for $tier");
        }
    }

    // Another file written with the same name is probed again
    $file = tierSource('replaced1920x1040');
    VideoTier::getDimensions($file);
    $before = probeCount();
    VideoTier::getDimensions($file);
    file_put_contents($file, 'another file');
    VideoTier::getDimensions($file);
    VideoTier::getDimensions($file);
    expectTier(1, probeCount() - $before, 'A replaced file must be probed again, once');

    $file = tierSource('retry');
    file_put_contents($file, '1920x800');
    touch($file, 1700000000);
    expectTier(1080, VideoTier::getTierHeight($file), 'First download');
    file_put_contents($file, '1280x536');
    touch($file, 1700000000);
    expectTier(720, VideoTier::getTierHeight($file), 'Same path, size and timestamp after a retry');
    $before = probeCount();
    VideoTier::forget($file);
    VideoTier::getDimensions($file);
    expectTier(1, probeCount() - $before, 'A new download invalidates even an identical file signature');

    foreach (['audio', 'empty'] as $name) {
        $file = tierSource($name);
        $before = probeCount();
        expectTier(0, VideoTier::getTierHeight($file), "No video for $name");
        expectTier(1080, VideoTier::getTierHeight($file, 1080), "Dynamic default for $name");
        expectTier(720, VideoTier::getOutputHeight($file, 720), "No scaling change for $name");
        expectTier($name === 'empty' ? 0 : 1, HLSProcessor::countAudioTracks($file), "Audio count for $name");
        expectTier(1, probeCount() - $before, "Cache successful probe without video for $name");
    }

    // Audio with cover art: the cover is the encoded picture, by height as before, never enlarged
    Configuration::$selected = [240, 480, 720, 1080];
    expectTier([240 => 240, 480 => 480], dynamicOutputs(tierSource('cover500x500'), 31), 'Cover art must not be enlarged');
    expectTier(800, VideoTier::getTierHeight(tierSource('cover1920x800')), 'Wide cover art is not a widescreen video');
    expectTier(1080, VideoTier::getTierHeight(tierSource('cover500x500movie')), 'The video is used instead of its cover');
    foreach (['cover500x500movie' => '0:V', 'cover500x500' => '0:v'] as $name => $map) {
        $file = tierSource($name);
        $before = probeCount();
        VideoTier::forget($file);
        [, $command] = HLSProcessor::createHLSWithAudioTracks($file, "$tierDir/$name.mp4", 1);
        preg_match_all('~ -map (0:\w+) ~', $command, $maps);
        expectTier(array_fill(0, $map === '0:V' ? 4 : 2, $map), $maps[1],
            "HLS includes the cover only when there is no movie: $name");
        expectTier(1, probeCount() - $before, "HLS shares the stream probe for $name");
    }

    // The GPU and CPU commands use the same real dimensions and the frame rate of the movie, not of its cover
    Configuration::$selected = [480, 1080];
    foreach (['fps50 1920x800', 'cover500x500movie fps50'] as $name) {
        $file = tierSource($name);
        $wide = $name === 'fps50 1920x800';
        $commands = [];
        foreach ([true, false] as $gpu) {
            Configuration::$gpu = $gpu;
            $before = probeCount();
            VideoTier::forget($file);
            [$output, $command] = HLSProcessor::createHLSWithAudioTracks($file, "$tierDir/gpu" . (int) $gpu . (int) $wide . '.mp4', 1);
            expectTier(1, probeCount() - $before, "Dimensions and frame rate share one probe: $name");
            preg_match_all('~scale=-2:(\d+) -b:v (\d+)k -r (\S+) .*?(-c:v .*?) -profile:v~', $command, $m, PREG_SET_ORDER);
            $encoder = $gpu ? HLSProcessor::NVENC_VIDEO_ENCODER : HLSProcessor::CPU_VIDEO_ENCODER;
            $rate = VideoFramerate::scaleBitrate(Format::ENCODING_SETTINGS[1080]['maxrate'], '50/1');
            expectTier([$wide ? '354' : '462', '25/1', $encoder], [$m[0][1], $m[0][3], $m[0][4]], "480p rendition of $name");
            expectTier([$wide ? '800' : '1040', (string) $rate, '50/1', $encoder], array_slice($m[1], 1), "1080p rendition of $name");
            preg_match_all('~RESOLUTION=(\S+?),FRAME-RATE=([\d.]+)~', file_get_contents("{$output}index.m3u8"), $playlist);
            expectTier([$wide ? '1920x800' : '1920x1040', ['25.000', '50.000']], [$playlist[1][1], $playlist[2]], "Playlist of $name");
            $commands[] = str_replace($output, '', $command);
        }
        expectTier($commands[1], Format::getCPUFallbackCode($commands[0], 1, false), "CPU fallback keeps the dimensions of $name");
    }
    Configuration::$gpu = false;

    $file = tierSource('with-audio 1920x800');
    $before = probeCount();
    expectTier(2, HLSProcessor::countAudioTracks('"' . $file . '"'), 'Quoted path and multiple audio streams');
    expectTier(1080, VideoTier::getTierHeight("'" . $file . "'"), 'Single-quoted input path');
    expectTier(1080, VideoTier::getTierHeight($file), 'Video after an audio stream');
    expectTier(1, probeCount() - $before, 'Stage count and video dimensions share one probe across quoting styles');

    $file = tierSource('unknown-stream 1920x800');
    $warnings = [];
    set_error_handler(function ($severity, $message) use (&$warnings) { $warnings[] = $message; return true; });
    $tier = VideoTier::getTierHeight($file);
    $tracks = HLSProcessor::countAudioTracks($file);
    restore_error_handler();
    expectTier([1080, 1, []], [$tier, $tracks, $warnings], 'A stream without codec_type is ignored without PHP warnings');

    // Shell characters in the name stay inside one argument
    $file = tierSource("a b & \$(c) ' ; 1920x800");
    expectTier(1080, VideoTier::getTierHeight($file), 'Escaped file name');
    expectTier(1080, VideoTier::getTierHeight(escapeshellarg($file)), 'Already escaped file name');
    expectTier(1080, VideoTier::getTierHeight(tierSource('100% wow! 1920x800')), 'Literal percent and exclamation mark');
    // On Windows escapeshellarg() replaces both characters with spaces. Check the actual argv.
    $file = tierSource('unknown-stream 100% wow! %TEMP% 1920x800');
    file_put_contents("$tierDir/ffmpeg.log", '');
    [, $command] = HLSProcessor::createHLSWithAudioTracks('"' . $file . '"', "$tierDir/literal-input.mp4", 1);
    exec($command);
    MP4Processor::createMP4MaxResolutionFromQueueId($file, 1);
    expectTier([$file, $file, $file], file("$tierDir/ffmpeg.log", FILE_IGNORE_NEW_LINES),
        'HLS audio, HLS video and single MP4 must open the same literal input as FFprobe');
    $file = tierSource('path with spaces 1920x800');
    $argument = ' -i ' . escapeshellarg($file) . ' ';
    [, $command] = HLSProcessor::createHLSWithAudioTracks($file, "$tierDir/spaces.mp4", 1);
    expectTier(true, str_contains($command, $argument), 'HLS passes the complete source path to FFmpeg');
    $mp4 = MP4Processor::createMP4MaxResolutionFromQueueId($file, 1);
    expectTier(true, str_contains($mp4->code, $argument), 'Single MP4 passes the complete source path to FFmpeg');
    $file = tierSource('literal $format_id 1920x800');
    $exec = new ReflectionMethod(Format::class, 'exec');
    $result = $exec->invoke(null, 30, $file, "$tierDir/literal.mp4", 1);
    expectTier(true, str_contains($result->code, escapeshellarg($file)), 'Built HLS input must not be evaluated as a format variable');

    // A failed probe is not remembered and keeps the defaults of each caller
    $file = tierSource('unreadable');
    $before = probeCount();
    expectTier(0, VideoTier::getTierHeight($file), 'Unknown size');
    expectTier(1080, VideoTier::getTierHeight($file, 1080), 'Unknown size with default');
    expectTier(2, probeCount() - $before, 'A failed probe must be tried again');
    expectTier(720, VideoTier::getOutputHeight($file, 720), 'Unknown size keeps the resolution');

    echo "PASS: $checks widescreen resolution checks\n";
} finally {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tierDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($tierDir);
}
