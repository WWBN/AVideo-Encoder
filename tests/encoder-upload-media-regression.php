<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
class Login
{
    public static function getStreamerId() { return 17; }
}
require_once dirname(__DIR__) . '/objects/functions.php';
require_once dirname(__DIR__) . '/view/jquery-file-upload/server/php/UploadHandler.php';

class MediaUploadTestHandler extends UploadHandler
{
    public $headers = [];
    public $body = '';
    protected function header($str) { $this->headers[] = $str; }
    protected function readfile($path) { $this->body = file_get_contents($path); }
    public function save($name, $bytes, $offset, $total)
    {
        $this->options['input_stream'] = 'data://application/octet-stream;base64,' . base64_encode($bytes);
        $_SERVER['CONTENT_LENGTH'] = strlen($bytes);
        return $this->handle_file_upload(null, $name, $total, 'video/mp4', 0, 0,
            ['', $offset, $offset + strlen($bytes) - 1, $total]);
    }
}
function checkMediaUpload($ok, $msg)
{
    if (!$ok) {
        throw new RuntimeException($msg);
    }
    echo "PASS: $msg\n";
}
$dir = sys_get_temp_dir() . '/encoder-media-' . bin2hex(random_bytes(8));
$global = ['systemRootPath' => $dir . '/', 'webSiteRootURL' => 'https://encoder.example.test/', 'allowed' => ['mp4', 'wav']];
$_SERVER['HTTP_HOST'] = 'encoder.example.test';
$_SERVER['SCRIPT_NAME'] = '/view/jquery-file-upload/server/php/index.php';
$staging = $dir . '/videos/chunk/17';
mkdir($staging, 0700, true);
try {
    $handler = new MediaUploadTestHandler(null, false);
    $handler->save('bad.mp4', '<?p', 0, 16);
    $bad = $handler->save('bad.mp4', 'hp /* inert */', 3, 17);
    checkMediaUpload(isset($bad->error) && !file_exists($staging . '/bad.mp4'), 'Split PHP marker rejected and removed');
    $path = $dir . '/valid.mp4';
    $rc = execArgv(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=size=64x64:rate=5', '-t', '1', '-c:v', 'mpeg4', $path]);
    checkMediaUpload($rc === 0 && UploadMedia::hasMediaStream($path), 'Local MP4 recognized by ffprobe');
    $bytes = file_get_contents($path);
    $handler->save('clip.mp4', substr($bytes, 0, 128), 0, strlen($bytes));
    $clip = $handler->save('clip.mp4', substr($bytes, 128), 128, strlen($bytes));
    checkMediaUpload(!isset($clip->error) && str_contains($clip->url, 'download=1') &&
        file_get_contents($staging . '/clip.mp4') === $bytes, 'Resumed MP4 is intact and uses the authenticated handler');
    $_GET = ['download' => 1, 'file' => 'clip.mp4', 'version' => '..'];
    $handler->get();
    checkMediaUpload($handler->body === '', 'Unexpected version refused');
    unset($_GET['version']);
    $handler->get();
    checkMediaUpload($handler->body === $bytes, 'Own staged file is downloadable');
} finally {
    foreach ([$path ?? '', $staging . '/bad.mp4', $staging . '/clip.mp4'] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach ([$staging, dirname($staging), dirname($staging, 2), $dir] as $folder) {
        rmdir($folder);
    }
}
