<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__) . '/';
$global = ['systemRootPath' => $root];
require_once $root . 'objects/functions.php';
$source = file_get_contents($root . 'objects/include_config.php');
$start = strpos($source, "if (!isset(\$global['allowPrivateNetworkURLs']))");
$end = strpos($source, 'header(', $start);
if ($start === false || $end === false) {
    throw new RuntimeException('Missing network defaults');
}
$defaults = substr($source, $start, $end - $start);
eval($defaults);
if ($global['allowPrivateNetworkURLs'] !== false ||
    getExternalHttpUrlForShell('http://127.0.0.1/media') !== false ||
    getExternalHttpUrlForShell('http://[::1]/media') !== false ||
    getExternalHttpUrlForShell('https://203.0.113.10/media') === false) {
    throw new RuntimeException('Unexpected restricted media policy');
}
$global['trustedPrivateDomains'] = ['media.example.test'];
if (getExternalHttpUrlForShell('https://media.example.test/clip') === false) {
    throw new RuntimeException('Explicit media trust was lost');
}
$global['allowPrivateNetworkURLs'] = true;
eval($defaults);
if (!$global['allowPrivateNetworkURLs']) {
    throw new RuntimeException('Explicit configuration was overwritten');
}
echo "PASS: restricted media defaults and explicit network policy\n";
