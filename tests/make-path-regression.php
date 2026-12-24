<?php
// php tests/make-path-regression.php
// A path ending in "/" names a directory on every OS; without it only the parent is created.
if (PHP_SAPI !== 'cli') { exit(1); }
$global = ['systemRootPath' => dirname(__DIR__) . '/', 'webSiteRootURL' => 'http://localhost/'];
require_once $global['systemRootPath'] . 'objects/functions.php';

$makePathDir = sys_get_temp_dir() . '/encoder-make-path-' . bin2hex(random_bytes(8));
mkdir($makePathDir, 0700);
$makePathFailed = false;
function expectMakePath($condition, $message)
{
    global $makePathFailed;
    $makePathFailed = $makePathFailed || !$condition;
    fwrite($condition ? STDOUT : STDERR, ($condition ? 'PASS: ' : 'FAIL: ') . $message . PHP_EOL);
}

expectMakePath(make_path($makePathDir . '/slash/240/') && is_dir($makePathDir . '/slash/240'), 'a trailing "/" creates the full directory');
expectMakePath(make_path($makePathDir . '/slash/240/') === true, 'an existing directory is accepted');
expectMakePath(make_path($makePathDir . '/native/240' . DIRECTORY_SEPARATOR) && is_dir($makePathDir . '/native/240'), 'a trailing DIRECTORY_SEPARATOR creates the full directory');
expectMakePath(make_path($makePathDir . '/file/video.mp4') && is_dir($makePathDir . '/file') && !file_exists($makePathDir . '/file/video.mp4'), 'a path without a trailing separator creates only the parent directory');
if (DIRECTORY_SEPARATOR === '/') {
    expectMakePath(make_path($makePathDir . '/linux/name\\') && is_dir($makePathDir . '/linux') && !file_exists($makePathDir . '/linux/name\\'), 'on Linux a trailing "\\" stays part of the file name');
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($makePathDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($files as $file) {
    $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
}
rmdir($makePathDir);
exit($makePathFailed ? 1 : 0);
