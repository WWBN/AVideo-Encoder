<?php
// Renders view/streamerResources/info.php without a database or Streamer.
// php tests/streamer-info-escape-regression.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}

class Login
{
    public static $user = '';
    public static $site = 'https://site.invalid/';
    public static function getStreamerURL() { return self::$site; }
    public static function getStreamerUser() { return self::$user; }
    public static function isAdmin() { return false; }
}
function __($text) { return $text; }
function get_max_file_size() { return '1 GB'; }

function renderStreamerInfo($user)
{
    Login::$user = $user;
    ob_start();
    include dirname(__DIR__) . '/view/streamerResources/info.php';
    return ob_get_clean();
}

function expectInfo($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

foreach (['https://site.invalid/' => true, 'HTTP://site.invalid:8080/sub/' => true, 'ftp://archive.invalid/' => false, '' => false] as $site => $clickable) {
    Login::$site = $site;
    $html = renderStreamerInfo('alice');
    expectInfo(strpos($html, $site) !== false && ($clickable ? strpos($html, 'href="' . $site . '"') !== false : strpos($html, 'href=') === false),
        'Only HTTP and HTTPS Streamer addresses are clickable: ' . $site);
}
expectInfo(strpos(renderStreamerInfo('alice'), '</strong> alice') !== false, 'A normal user name is unchanged');
$html = renderStreamerInfo('<b class="injected">&');
expectInfo(strpos($html, '<b class=') === false, 'Markup characters in the user name are not rendered as HTML');
// The Streamer's login.json.php returns the user name through htmlentities().
$html = renderStreamerInfo(htmlentities("Ren\u{e9}e & Co"));
expectInfo(strpos(html_entity_decode($html, ENT_QUOTES, 'UTF-8'), "</strong> Ren\u{e9}e & Co") !== false, 'A user name the Streamer already encoded is not encoded twice');
$html = renderStreamerInfo('<b class="injected">&');
expectInfo(strpos($html, '&lt;b class=&quot;injected&quot;&gt;&amp;') !== false, 'The user name is shown as text');
