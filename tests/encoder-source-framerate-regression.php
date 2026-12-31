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
