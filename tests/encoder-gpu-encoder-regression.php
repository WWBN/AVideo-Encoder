<?php
// php tests/encoder-gpu-encoder-regression.php [--gpu]
// Isolated: no database, Streamer, FFmpeg or GPU.
// --gpu also encodes a real sample with the installed ffmpeg and needs a working NVENC card.
if (PHP_SAPI !== 'cli') { exit(1); }

$directory = str_replace('\\', '/', sys_get_temp_dir()) . '/encoder-gpu-' . bin2hex(random_bytes(8));
mkdir($directory . '/videos/job/res720', 0700, true);
mkdir($directory . '/videos/job/res1080', 0700, true);
mkdir($directory . '/videos/job/audio_tracks/Default', 0700, true);
ini_set('error_log', $directory . '/test.log');
$global = ['systemRootPath' => $directory . '/', 'tablesPrefix' => '', 'byPassVideoFileHasErrors' => true];

class ObjectYPT
{
    public static $row = [];
    protected function load($id)
    {
        foreach (self::$row as $key => $value) { $this->$key = $value; }
        return true;
    }
}
class Upload {}
class Encoder
{
    const STATUS_ENCODING = 'encoding';
    public static $rows = [];
    private $row;
    public function __construct($id) { $this->row = self::$rows[$id] ?? []; }
    public function getId() { return $this->row['id'] ?? null; }
    public function getStatus() { return $this->row['status'] ?? null; }
}
function _error_log($message) { error_log($message); }

require_once dirname(__DIR__) . '/objects/Configuration.php';
require_once dirname(__DIR__) . '/objects/Format.php';

function expectGpu($condition, $message)
{
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: {$message}\n";
}

function gpuCommand($videoEncoder, $videoMap = '0:v', $output = 'out.m3u8')
{
    $method = new ReflectionMethod('HLSProcessor', 'getFFmpegCommandForResolution');
    $method->setAccessible(true);
    return $method->invoke(null, $videoMap, 720, 2000, 30, [], 'keyinfo', $output, $videoEncoder);
}

function removeGpuFixture($path)
{
    foreach (array_diff(scandir($path), ['.', '..']) as $name) {
        is_dir("{$path}/{$name}") ? removeGpuFixture("{$path}/{$name}") : unlink("{$path}/{$name}");
    }
    rmdir($path);
}

try {
    // The option is off by default, also before the 8.4 database update adds the column.
    foreach ([[], ['gpuEncoder' => null], ['gpuEncoder' => '0']] as $columns) {
        ObjectYPT::$row = ['version' => '8.3'] + $columns;
        expectGpu(HLSProcessor::getVideoEncoder() === '-c:v h264', 'CPU encoder by default: ' . json_encode($columns));
    }
    ObjectYPT::$row = ['version' => '8.4', 'gpuEncoder' => '1'];
    expectGpu(HLSProcessor::getVideoEncoder() === HLSProcessor::NVENC_VIDEO_ENCODER, 'NVENC when the option is on');

    $config = new Configuration();
    foreach (['true' => true, '1' => true, 'false' => false, '' => false, '0' => false] as $value => $expected) {
        $config->setGpuEncoder((string) $value);
        expectGpu($config->getGpuEncoder() === $expected, "form value '{$value}'");
    }

    // The CPU command must not change; NVENC only replaces the encoder.
    $cpu = gpuCommand(HLSProcessor::CPU_VIDEO_ENCODER);
    $gpu = gpuCommand(HLSProcessor::NVENC_VIDEO_ENCODER);
    expectGpu(strpos($cpu, ' -c:v h264 -profile:v main -pix_fmt yuv420p ') !== false && strpos($cpu, 'nvenc') === false, 'CPU command is unchanged');
    expectGpu(strpos($gpu, '-c:v h264_nvenc ') !== false && strpos($gpu, ' -forced-idr 1 ') !== false, 'NVENC command forces IDR frames, so every HLS segment starts with a keyframe');
    expectGpu(str_replace(HLSProcessor::NVENC_VIDEO_ENCODER, HLSProcessor::CPU_VIDEO_ENCODER, $gpu) === $cpu, 'both commands differ only in the encoder');

    // When a job must be repeated
    $playlist = $directory . '/videos/job/res720/index.m3u8';
    expectGpu(Format::getCPUFallbackCode($gpu, 0, false) === '', 'a successful GPU job is not repeated');
    expectGpu(Format::getCPUFallbackCode($gpu, 1, false) === $cpu, 'a failed GPU job is repeated with the CPU');
    expectGpu(Format::getCPUFallbackCode($cpu, 1, false) === '', 'a failed CPU job is not repeated');
    expectGpu(Format::getCPUFallbackCode($cpu, 0, true) === '', 'invalid CPU output is not repeated');
    expectGpu(Format::getCPUFallbackCode($gpu, 0, true) === $cpu, 'invalid GPU output is repeated with the CPU');

    // The fallback decision reuses the first validation result: the outputs are validated once per attempt.
    $source = file_get_contents(dirname(__DIR__) . '/objects/Format.php');
    $start = strpos($source, '$encoder->exec($code');
    $attempts = substr($source, $start, strpos($source, '$obj->exit_code', $start) - $start);
    expectGpu(substr_count($attempts, 'progressFileHasVideosWithErrors(') === 2 && substr_count($attempts, '$encoder->exec(') === 2, 'one validation per encode attempt');
    $fallback = new ReflectionMethod('Format', 'getCPUFallbackCode');
    expectGpu(strpos(implode('', array_slice(file(dirname(__DIR__) . '/objects/Format.php'), $fallback->getStartLine() - 1, $fallback->getEndLine() - $fallback->getStartLine() + 1)), 'progressFileHasVideosWithErrors') === false, 'the fallback decision does not validate again');

    // The decision uses the queue row as it is now, not the instance loaded before the first attempt.
    Encoder::$rows[7] = ['id' => 7, 'status' => 'encoding'];
    $loadedBefore = new Encoder(7);
    expectGpu(Format::isStillEncoding(7), 'a job that is still encoding is repeated');
    Encoder::$rows[7]['status'] = 'error';
    expectGpu(!Format::isStillEncoding(7), 'a cancelled job is not repeated');
    unset(Encoder::$rows[7]);
    expectGpu($loadedBefore->getStatus() === 'encoding' && !Format::isStillEncoding(7), 'a deleted job is not repeated, although the old instance still says encoding');

    // Partial files are removed, everything written before the video stays.
    $destination = $directory . '/videos/job/';
    $keep = ['index.m3u8', 'keyinfo', 'enc_1.key', 'audio_tracks/Default/audio.m3u8'];
    foreach (array_merge($keep, ['res720/index0.ts', 'res1080/index0.ts', 'res1080/index.m3u8']) as $name) {
        file_put_contents($destination . $name, 'x');
    }
    Format::removePartialRenditions($destination);
    expectGpu(glob($destination . 'res*/*') === [], 'partial renditions are removed');
    expectGpu(is_dir($destination . 'res720') && is_dir($destination . 'res1080'), 'rendition folders stay for the second run');
    foreach ($keep as $name) { expectGpu(is_file($destination . $name), "{$name} stays"); }

    if (in_array('--gpu', $argv, true)) {
        file_put_contents($destination . 'enc_1.key', random_bytes(16));
        file_put_contents($destination . 'keyinfo', "../enc_1.key\n{$destination}enc_1.key");
        $input = $directory . '/source.mp4';
        exec("ffmpeg -nostdin -v error -f lavfi -i testsrc2=s=1280x720:r=30 -t 20 -c:v libx264 -preset ultrafast {$input} 2>&1", $lines, $exit);
        expectGpu($exit === 0, 'sample created');
        $method = new ReflectionMethod('HLSProcessor', 'getFFmpegCommandForResolution');
        $method->setAccessible(true);
        foreach (['NVENC' => HLSProcessor::NVENC_VIDEO_ENCODER, 'CPU' => HLSProcessor::CPU_VIDEO_ENCODER] as $name => $videoEncoder) {
            Format::removePartialRenditions($destination);
            exec("ffmpeg -nostdin -i {$input} " . $method->invoke(null, '0:v', 720, 2000, 30, [], $destination . 'keyinfo', $playlist, $videoEncoder) . " 2>&1", $lines, $exit);
            expectGpu($exit === 0, "{$name}: sample encoded");
            $segments = preg_match_all('/^index(\d+)\.ts$/m', file_get_contents($playlist));
            expectGpu($segments >= 4, "{$name}: {$segments} segments");
            $header = "#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:8\n";
            for ($index = 0; $index < $segments; $index++) {
                // Read each segment alone: its first packet must be a keyframe.
                file_put_contents($destination . 'res720/one.m3u8', $header . "#EXT-X-MEDIA-SEQUENCE:{$index}\n#EXT-X-KEY:METHOD=AES-128,URI=\"../enc_1.key\"\n#EXTINF:6,\nindex{$index}.ts\n#EXT-X-ENDLIST\n");
                $flags = trim((string) strtok((string) shell_exec("ffprobe -v error -allowed_extensions ALL -select_streams v -show_entries packet=flags -of csv=p=0 {$destination}res720/one.m3u8"), "\n"));
                expectGpu(strpos($flags, 'K') === 0, "{$name}: segment {$index} starts with a keyframe");
            }
        }
    }
    echo "All GPU encoder tests passed.\n";
} finally {
    removeGpuFixture($directory);
}
