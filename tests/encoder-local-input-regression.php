<?php
// Exercises the execution path used by mod_php builds without pcntl. When pcntl_fork is available
// (CI runs every regression with plain `php <test>`), the test re-runs itself with
// -d disable_functions=pcntl_fork so that path is still the one being checked.
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run this test from the PHP CLI.\n");
    exit(1);
}
if (function_exists('pcntl_fork')) {
    if (getenv('ENCODER_LOCAL_INPUT_NO_PCNTL') === '1') {
        fwrite(STDERR, "Could not disable pcntl_fork; run with -d disable_functions=pcntl_fork.\n");
        exit(1);
    }
    putenv('ENCODER_LOCAL_INPUT_NO_PCNTL=1');
    $command = escapeshellarg(PHP_BINARY) . ' -d disable_functions=pcntl_fork ' . escapeshellarg(__FILE__);
    foreach (array_slice($argv, 1) as $argument) {
        $command .= ' ' . escapeshellarg($argument);
    }
    passthru($command, $exitCode);
    exit($exitCode);
}
class ObjectYPT
{
    public static $formatCode = '';
    public static $row = ['id' => 1, 'status' => 'encoding', 'streamers_id' => 1,
        'return_vars' => '{}', 'status_obs' => '', 'title' => 'fixture'];
    public function __construct($id = 0) {
        if ($this instanceof Format) { $this->code = self::$formatCode; }
        else { $this->load($id); }
    }
    protected function load($id) {
        foreach (self::$row as $name => $value) { $this->$name = $value; }
        return true;
    }
    public function save() { return 1; }
}
class Login {}
class Streamer {}
$global = ['systemRootPath' => rtrim($argv[1] ?? dirname(__DIR__), '/\\') . '/',
    'webSiteRootURL' => 'https://encoder.example.test/', 'docker_vars' => __DIR__ . '/missing'];
require $global['systemRootPath'] . 'objects/Encoder.php';
$dir = sys_get_temp_dir() . '/encoder-local-input-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
mkdir($dir . '/videos');
$global['systemRootPath'] = $dir . '/';
ini_set('error_log', $dir . '/test.log');
$checks = 0;
ob_start();
function expectLocalInput($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
try {
    foreach (['source.mp4', "'source.mp4'", '"source.mp4"'] as $input) {
        $command = replaceFFMPEG('ffmpeg -i ' . $input . ' -f null -');
        expectLocalInput(strpos($command, '-user_agent') === false, 'local input must not receive an HTTP option');
        expectLocalInput(strpos(replaceFFMPEG($command), '-user_agent') === false, 'repeated normalization must not restore the HTTP option');
    }
    foreach (['https://example.test/source.mp4', "'http://example.test/source.mp4'"] as $input) {
        expectLocalInput(strpos(replaceFFMPEG('ffmpeg -i ' . $input . ' -f null -'), '-user_agent') !== false,
            'HTTP input retains the AVideo user agent');
    }
    $source = $dir . '/videos/source.mp4';
    $create = removeUserAgentIfNotURL(get_ffmpeg(true) . ' -v error -y -f lavfi -i testsrc2=size=160x90:rate=25 -t 2 -c:v libx264 ' . escapeshellarg($source));
    exec($create . ' 2>&1', $output, $code);
    expectLocalInput($code === 0, 'real source fixture generation');
    $encoder = new Encoder(1);
    $media = $dir . '/videos/media.m3u8';
    $log = $dir . '/videos/1_tmpFile_progress.txt';
    $encoder->exec('ffmpeg -y -i ' . escapeshellarg($source) . ' -c copy -f hls -hls_playlist_type vod '
        . escapeshellarg($media) . ' > ' . escapeshellarg($log) . ' 2>&1', $output, $code);
    expectLocalInput($code === 0 && is_file($media), 'real Encoder::exec fallback converts a local file to HLS');
    expectLocalInput(!Format::progressFileHasVideosWithErrors($log), 'real HLS output passes decode validation');

    $method = new ReflectionMethod(Format::class, 'exec');
    $method->setAccessible(true);
    // The HLS packing path must not turn a failed conversion into a successful ZIP.
    ObjectYPT::$formatCode = 'ffmpeg -i {$pathFileName} -invalid_option_for_regression';
    $failed = $dir . '/videos/failed.zip';
    $result = $method->invoke(null, 29, $source, $failed, 1, 1);
    expectLocalInput($result->error && !is_file($failed), 'nonzero FFmpeg exit is not packed or reported as success');
    ObjectYPT::$formatCode = 'true';
    $empty = $dir . '/videos/empty.zip';
    $result = $method->invoke(null, 29, $source, $empty, 1, 1);
    expectLocalInput($result->error && !is_file($empty), 'zero exit without media output is not packed or reported as success');
    expectLocalInput(Format::progressFileHasVideosWithErrors($dir . '/missing.log'), 'missing output log fails validation');
    ob_end_clean();
    echo "PASS: {$checks} local input, real FFmpeg and failed HLS packaging checks\n";
} catch (Throwable $error) {
    ob_end_clean();
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    $failedTest = true;
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($dir);
}
exit(empty($failedTest) ? 0 : 1);
