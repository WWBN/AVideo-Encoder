<?php
// php tests/encoder-source-framerate-regression.php
// Isolated: no database or Streamer. Uses the installed ffmpeg/ffprobe for two small samples.
if (PHP_SAPI !== 'cli') { exit(1); }

function get_ffprobe() { return 'ffprobe'; }
function _error_log($message) {}
require_once dirname(__DIR__) . '/objects/HLSProcessor.php';

function expectFramerate($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new RuntimeException("{$message}: expected " . json_encode($expected) . ', got ' . json_encode($actual));
    }
    echo "PASS: {$message}\n";
}

function framerateStream($base, $average, $fieldOrder = 'progressive')
{
    return ['r_frame_rate' => $base, 'avg_frame_rate' => $average, 'field_order' => $fieldOrder];
}

foreach (['24000/1001', '24/1', '25/1', '30000/1001', '30/1', '50/1', '60000/1001', '60/1', '120/1'] as $rate) {
    expectFramerate($rate, VideoFramerate::choose(framerateStream($rate, $rate)), "{$rate} is kept");
}
expectFramerate('30/1', VideoFramerate::choose(framerateStream('30/1', '25/1')), 'a variable rate uses its highest value');
expectFramerate('25/1', VideoFramerate::choose(framerateStream('50/1', '25/1', 'tt')), 'interlaced video uses the frame rate, not the field rate');
expectFramerate('30000/1001', VideoFramerate::choose(framerateStream('1000/1', '2997/100')), 'a time base of 1000 is not a frame rate');
expectFramerate('25/1', VideoFramerate::choose(framerateStream('90000/1', '25/1')), 'a time base of 90000 is not a frame rate');
expectFramerate('30/1', VideoFramerate::choose(framerateStream('120/1', '30/1')), 'a high rate that the average does not confirm is not used');
expectFramerate('120/1', VideoFramerate::choose(framerateStream('240/1', '240/1')), 'the maximum is 120');
foreach ([[], framerateStream('0/0', '0/0'), framerateStream('N/A', '')] as $unknown) {
    expectFramerate('30', VideoFramerate::choose($unknown), 'unknown rate falls back to 30: ' . json_encode($unknown));
}

foreach (['24/1' => 4000, '25/1' => 4000, '30/1' => 4000, '50/1' => 5333, '60/1' => 6000, '120/1' => 6000] as $rate => $bitrate) {
    expectFramerate($bitrate, VideoFramerate::scaleBitrate(4000, $rate), "bitrate at {$rate}");
}

// Each rendition keeps the family of the source rate: below 720p at most 30 fps, from 720p at most 60 fps
$renditionRates = [
    ['24000/1001', 240, '24000/1001'], ['25/1', 360, '25/1'], ['30000/1001', 480, '30000/1001'], ['30', 240, '30'],
    ['50/1', 480, '25/1'], ['50/1', 720, '50/1'], ['50/1', 1080, '50/1'],
    ['60000/1001', 360, '30000/1001'], ['60000/1001', 1080, '60000/1001'], ['60/1', 540, '30/1'], ['60/1', 720, '60/1'],
    ['48/1', 480, '24/1'], ['100/1', 480, '25/1'], ['100/1', 1080, '50/1'], ['120/1', 360, '30/1'], ['120/1', 2160, '60/1'],
    ['120000/1001', 1080, '60000/1001'],
];
foreach ($renditionRates as list($source, $height, $expected)) {
    expectFramerate($expected, VideoFramerate::forResolution($source, $height), "{$source} source at {$height}p");
}
// 25 fps must never become 30 fps: that repeats frames and the movement stutters
foreach ([240, 360, 480, 540, 720, 1080, 1440, 2160] as $height) {
    $rate = VideoFramerate::toFloat(VideoFramerate::forResolution('50/1', $height));
    expectFramerate(true, in_array($rate, [25.0, 50.0], true), "50 fps source stays in the 25/50 family at {$height}p");
}
expectFramerate(4000, VideoFramerate::scaleBitrate(4000, VideoFramerate::forResolution('60/1', 480)), 'low resolutions keep their bitrate');

expectFramerate('29.970', VideoFramerate::toPlaylistAttribute('30000/1001'), 'FRAME-RATE for 29.97 fps');
expectFramerate('50.000', VideoFramerate::toPlaylistAttribute('50/1'), 'FRAME-RATE for 50 fps');
expectFramerate('30.000', VideoFramerate::toPlaylistAttribute('30'), 'FRAME-RATE for the default');
expectFramerate('', VideoFramerate::toPlaylistAttribute('0/0'), 'no FRAME-RATE when unknown');

$method = new ReflectionMethod('HLSProcessor', 'getFFmpegCommandForResolution');
$method->setAccessible(true);
$sample = sys_get_temp_dir() . '/encoder-framerate-' . bin2hex(random_bytes(8)) . '.mp4';
try {
    foreach (['25', '50'] as $rate) {
        exec("ffmpeg -nostdin -y -v error -f lavfi -i testsrc=s=320x180:r={$rate} -t 2 -c:v mpeg4 " . escapeshellarg($sample) . ' 2>&1', $output, $exitCode);
        expectFramerate(0, $exitCode, "sample with {$rate} fps created");
        $framerate = VideoFramerate::get(escapeshellarg($sample));
        expectFramerate("{$rate}/1", $framerate, "{$rate} fps is read from the file");
        $command = $method->invoke(null, 'in.mp4', 720, 2000, $framerate, [], 'keyinfo', 'out.m3u8');
        expectFramerate(1, substr_count($command, " -r {$rate}/1 "), "{$rate} fps is given to ffmpeg");
    }
} finally {
    if (is_file($sample)) { unlink($sample); }
}
echo "All source frame rate tests passed.\n";
