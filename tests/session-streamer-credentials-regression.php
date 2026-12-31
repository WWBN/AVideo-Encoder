<?php
// php tests/session-streamer-credentials-regression.php
// The session's user and password must only go to the site the session logged in to
// ($_SESSION['login']->streamer, or $global['forceStreamerSiteURL']), never to the request's
// webSiteRootURL. Real Login, Streamer and LocalEncoderPromotion code and the real views;
// curl and the configuration are stubbed, so no request leaves the machine.
namespace {
    if (PHP_SAPI !== 'cli') { exit(1); }

    class ObjectYPT {
        public function __construct($id) {}
    }
    class Encoder { public static function getAllQueue() { return []; } }
    class Configuration {
        public static $allowedStreamersURL = '';
        public function getAutodelete() { return false; }
        public function getAllowedStreamersURL() { return self::$allowedStreamersURL; }
    }
    class Format { public static function getAvailableResolutionsInfoForUser($id) { return []; } }
    function getCSSAnimationClassAndStyle($name) { return ''; }
    function fixAdvancedCustom(&$settings) {}
    function getUpdatesFiles() { return []; }
    function addLastSlash($word) { return $word . (substr($word, -1) === '/' ? '' : '/'); }
    function getExternalHttpUrlForShell($url, $context = '') { return $url; }
    function isCommandLineInterface() { return true; }
    function _error_log($message) {}
    function getSelfUserAgent() { return 'AVideoEncoder regression'; }
    function getAdvancedCustomizedObjectData() { return (object) ['showLocalEncoder' => true]; }
    function getEncoderAdminCSRFToken() { return 'csrf-regression'; }
    function __($text) { return $text; }
    function get_max_file_size() { return '1 MB'; }

    // Run the real helpers without loading the other, stubbed functions.
    $helpers = file_get_contents(dirname(__DIR__) . '/objects/functions.php');
    foreach (['getCategoriesSelect', 'getPHPSessionIDURL'] as $helper) {
        $start = strpos($helpers, "function $helper(");
        eval(substr($helpers, $start, strpos($helpers, "\n}", $start) + 2 - $start));
    }

    $sessionCredsDir = sys_get_temp_dir() . '/session-streamer-creds-' . bin2hex(random_bytes(6));
    // Login.php loads ../videos/configuration.php and view/localEncoder.php loads its siblings,
    // so run copies beside empty ones.
    foreach (['/objects', '/videos', '/view/jquery-file-upload', '/view/js', '/view/css', '/locale'] as $dir) { mkdir($sessionCredsDir . $dir, 0700, true); }
    file_put_contents($sessionCredsDir . '/videos/configuration.php', "<?php\n");
    file_put_contents($sessionCredsDir . '/objects/Configuration.php', "<?php\n");
    file_put_contents($sessionCredsDir . '/objects/Encoder.php', "<?php\n");
    file_put_contents($sessionCredsDir . '/objects/Format.php', "<?php\n");
    file_put_contents($sessionCredsDir . '/locale/function.php', "<?php\n");
    foreach (['objects/Login.php', 'objects/Streamer.php', 'objects/LocalEncoderPromotion.php', 'view/localEncoder.php',
        'view/index.php', 'view/index.header.php', 'view/index_shareVideos.php', 'view/index_configurations.php',
        'view/jquery-file-upload/form.php', 'view/js/encoderDataTable.js', 'view/css/update.css', 'view/css/monitor.css',
        'view/css/signIn.css'] as $file) {
        copy(dirname(__DIR__) . '/' . $file, $sessionCredsDir . '/' . $file);
    }
    $global = ['tablesPrefix' => '', 'webSiteRootURL' => 'https://encoder.invalid/', 'disableSSLVerification' => false];
    $_COOKIE = [];
    require $sessionCredsDir . '/objects/Login.php';
}

namespace SessionStreamerCredentialsRegression {
    // requestLoginCode() runs here so its curl calls are recorded instead of sent.
    class Login extends \Login {}
    function curl_init($url) { $GLOBALS['sessionCredsHTTP'][] = ['url' => $url]; return count($GLOBALS['sessionCredsHTTP']) - 1; }
    function curl_setopt_array($handle, $options) { $GLOBALS['sessionCredsHTTP'][$handle]['options'] = $options; }
    function curl_exec($handle) { return json_encode(['error' => false, 'code' => str_repeat('c', 64)]); }
    function curl_getinfo($handle, $kind) { return 200; }
    function curl_close($handle) {}
    eval('namespace ' . __NAMESPACE__ . ';' . substr(file_get_contents(dirname(__DIR__) . '/objects/LocalEncoderPromotion.php'), 5));
}

namespace {
    $checks = 0;
    function expectSessionSite($condition, $message) {
        global $checks;
        if (!$condition) { throw new RuntimeException($message); }
        ++$checks;
    }
    function setSessionSite($site, $requestSite, $forced = '') {
        global $global;
        $_SESSION = [];
        if ($site !== null) {
            $_SESSION['login'] = (object) ['isLogged' => true, 'canUpload' => true, 'isAdmin' => false,
                'isStreamerAdmin' => false, 'streamer' => $site, 'streamers_id' => 1, 'id' => 7,
                'user' => 'alice', 'pass' => 'encoded-pass-a'];
        }
        $_REQUEST = $requestSite === '' ? [] : ['webSiteRootURL' => $requestSite];
        unset($global['forceStreamerSiteURL']);
        if ($forced !== '') { $global['forceStreamerSiteURL'] = $forced; }
    }
    function requestedLoginCodeURLs() {
        $GLOBALS['sessionCredsHTTP'] = [];
        $grant = SessionStreamerCredentialsRegression\EncoderLocalEncoderPromotion::requestLoginCode(str_repeat('a', 43));
        return [$grant, array_column($GLOBALS['sessionCredsHTTP'], 'url')];
    }
    function renderView($file) {
        global $global;
        if ($file === 'view/index.header.php') {
            $streamerURL = Streamer::getStreamerURL();
        }
        $advancedCustom = new stdClass();
        unset($GLOBALS['releaseDateJSandCSSAdded']);
        ob_start();
        include dirname(__DIR__) . '/' . $file;
        return ob_get_clean();
    }
    // The address the autocomplete posts to, read back from the rendered JavaScript.
    function autocompleteURL($html) {
        return preg_match('/url:\s*("[^"]*")/', $html, $match) ? json_decode($match[1]) : '';
    }
    function renderedThemes($html) {
        preg_match_all('~<link\b[^>]*href="([^"]*view/theme\.css\.php)"~', $html, $matches);
        return $matches[1];
    }
    function renderManagerIndex() {
        $_SESSION['login']->isStreamerAdmin = true;
        $_SESSION['login']->categories = [(object) ['id' => 5, 'hierarchyAndName' => 'Music']];
        $_SESSION['login']->userGroups = [(object) ['id' => 6, 'group_name' => 'Audio <Mix> & "Video"']];
        return renderIndex();
    }
    function renderIndex() {
        global $global, $sessionCredsDir;
        $cwd = getcwd();
        chdir($sessionCredsDir . '/view');
        unset($GLOBALS['releaseDateJSandCSSAdded']);
        set_error_handler(static function ($severity, $message) {
            if (error_reporting() & $severity) {
                throw new RuntimeException($message);
            }
            return false;
        }, E_WARNING);
        ob_start();
        try {
            include $sessionCredsDir . '/view/index.php';
            return ob_get_contents();
        } finally {
            ob_end_clean();
            restore_error_handler();
            chdir($cwd);
        }
    }

    $siteA = 'https://a.invalid/sub/';
    $siteB = 'https://b.invalid/';
    $global += ['systemRootPath' => dirname(__DIR__) . '/', 'webSiteRootPath' => '/', 'allowed' => ['mp4']];
    $loginPath = 'plugin/CustomizeAdvanced/localEncoderLogin.json.php';
    $failure = null;
    $previousLog = ini_get('error_log');
    ini_set('error_log', $sessionCredsDir . '/test.log');
    try {
        // Session for site A, request names site B.
        setSessionSite($siteA, $siteB);
        expectSessionSite(Login::getStreamerURL() === $siteB, 'getStreamerURL() still follows the request for display and links');
        expectSessionSite(Login::getSessionStreamerURL() === $siteA, 'getSessionStreamerURL() is the session site');
        $head = renderView('view/index.header.php');
        expectSessionSite(strpos($head, 'src="' . $siteA . 'view/js/script.js"') !== false && strpos($head, 'b.invalid') === false,
            'The authenticated page loads its shared scripts from the session site');
        list($grant, $urls) = requestedLoginCodeURLs();
        expectSessionSite($urls === [$siteA . $loginPath], 'requestLoginCode() must call only the session site');
        expectSessionSite(is_array($grant) && $grant['error'] === false, 'The session site still issues the sign-in code');
        parse_str($GLOBALS['sessionCredsHTTP'][0]['options'][CURLOPT_POSTFIELDS], $posted);
        expectSessionSite($posted['user'] === 'alice' && $posted['pass'] === 'encoded-pass-a', 'The session credentials are sent unchanged');

        $html = renderView('view/streamerResources/videosId.php');
        expectSessionSite(autocompleteURL($html) === $siteA . 'objects/videos.json.php?rowCount=6', 'The autocomplete posts to the session site');
        expectSessionSite(strpos($html, 'b.invalid') === false, 'The autocomplete never contains the request site');
        expectSessionSite(strpos($html, '"encoded-pass-a"') !== false, 'The autocomplete still sends the session password');
        $_SESSION['login']->user = 'Renée & Co';
        $_SESSION['login']->pass = '00123';
        $html = renderView('view/streamerResources/videosId.php');
        foreach (['user', 'pass'] as $key) {
            expectSessionSite(preg_match('/\b' . $key . ':\s*("[^"]*")/', $html, $match)
                && json_decode($match[1]) === $_SESSION['login']->$key, "Autocomplete keeps the $key string unchanged");
        }
        expectSessionSite(strpos($html, "'<?php") === false && strpos($html, 'url: \'') === false, 'The address is JSON-encoded, not a raw echo');

        // The Streamer info panel still shows the request site, encoded for HTML.
        $_REQUEST['webSiteRootURL'] = $siteB . '?a="<b>';
        $html = renderView('view/streamerResources/info.php');
        expectSessionSite(strpos($html, '"<b>') === false && strpos($html, 'href="' . $siteB . '?a=&quot;&lt;b&gt;/"') !== false,
            'The Streamer info panel encodes the request site');
        $_REQUEST['webSiteRootURL'] = $siteB;
        expectSessionSite(strpos(renderView('view/streamerResources/info.php'), 'href="' . $siteB . '"') !== false,
            'The Streamer info panel still links to the request site');

        $html = renderView('view/releaseDate.php');
        expectSessionSite(strpos($html, '.datetimepicker(') !== false, 'The release date picker is initialized with its library');
        expectSessionSite(strpos($html, 'src="' . $siteA . 'js/bootstrap-datetimepicker/js/bootstrap-datetimepicker.min.js"') !== false,
            'The upload form loads the date picker from the session site');
        expectSessionSite(strpos($html, 'b.invalid') === false, 'The upload form never loads a script from the request site');

        // Several independent Streamers: a session for B with a request naming A goes to B.
        setSessionSite($siteB, $siteA);
        expectSessionSite(strpos(renderView('view/index.header.php'), 'src="' . $siteB . 'view/js/script.js"') !== false,
            'The second session uses its own shared scripts');
        list(, $urls) = requestedLoginCodeURLs();
        expectSessionSite($urls === [$siteB . $loginPath], 'A session for B only calls B');
        expectSessionSite(autocompleteURL(renderView('view/streamerResources/videosId.php')) === $siteB . 'objects/videos.json.php?rowCount=6',
            'A session for B only posts to B');

        // forceStreamerSiteURL wins over both the session and the request.
        setSessionSite($siteA, $siteB, 'https://forced.invalid');
        expectSessionSite(strpos(renderView('view/index.header.php'), 'src="https://forced.invalid/view/js/script.js"') !== false,
            'The shared scripts honor a forced site without a trailing slash');
        list(, $urls) = requestedLoginCodeURLs();
        expectSessionSite($urls === ['https://forced.invalid/' . $loginPath], 'requestLoginCode() honors forceStreamerSiteURL');
        expectSessionSite(autocompleteURL(renderView('view/streamerResources/videosId.php')) === 'https://forced.invalid/objects/videos.json.php?rowCount=6',
            'The autocomplete honors forceStreamerSiteURL');

        // A logged-in session without a site sends nothing.
        setSessionSite('', $siteB);
        list($grant, $urls) = requestedLoginCodeURLs();
        expectSessionSite($grant === false && $urls === [], 'A session without a site never calls the request site');
        $html = renderView('view/streamerResources/videosId.php');
        expectSessionSite(strpos($html, 'videos.json.php') === false && strpos($html, 'encoded-pass-a') === false,
            'A session without a site renders no autocomplete');
        expectSessionSite(strpos(renderView('view/releaseDate.php'), 'b.invalid') === false, 'A session without a site loads no script from the request');
        expectSessionSite(strpos(renderView('view/releaseDate.php'), '.datetimepicker(') === false,
            'Do not initialize a date picker without its library');
        expectSessionSite(strpos(renderView('view/index.header.php'), 'b.invalid') === false,
            'An authenticated page without a site does not use the request for shared scripts');
        $index = renderIndex();
        expectSessionSite(strpos($index, 'id="fileupload"') !== false && strpos($index, '.selectpicker()') === false
            && strpos($index, "Cookies.set('format'") === false && strpos($index, 'encoderDataTable("#grid"') === false
            && strpos($index, "url: streamerURL + 'status'") === false && strpos($index, '.datetimepicker(') === false,
            'Without a site, keep file upload without initializing controls that require Streamer libraries');
        $form = renderView('view/jquery-file-upload/form.php');
        expectSessionSite(strpos($form, 'id="fileupload"') !== false && strpos($form, 'id="videoEditorToggle"') === false
            && strpos($form, 'Cookies.get(') === false, 'Without a site, keep file upload but omit the editor and its Streamer dependency');
        $head = renderView('view/index.header.php');
        expectSessionSite(!preg_match('~(?:src|href|content)="(?:view/|videos/|node_modules/)~', $head)
            && strpos($head, 'https://encoder.invalid/node_modules/jquery/dist/jquery.min.js') !== false,
            'Without a site, keep local assets but do not request missing Streamer files from the Encoder');
        $manager = renderManagerIndex();
        expectSessionSite(strpos($manager, 'id="downloadForm"') === false && strpos($manager, 'href="#download"') === false,
            'Without Streamer dialogs, do not offer the import form');
        expectSessionSite(strpos($manager, 'id="categories_id_upload"') !== false && strpos($manager, 'class="usergroups_id"') !== false
            && strpos($manager, 'onclick="addNewCategory(') === false && strpos($manager, 'onclick="addNewUserGroup(') === false,
            'Keep existing choices without offering unavailable Streamer dialogs');
        setSessionSite('', $siteB);
        $_SESSION['login']->canUpload = false;
        $signIn = renderIndex();
        expectSessionSite(strpos($signIn, 'id="loginForm"') !== false && strpos($signIn, 'swal(') === false
            && strpos($signIn, 'role="alert"') !== false, 'A missing site does not prevent displaying a login error');
        $_SESSION['login']->isAdmin = true;
        $monitor = renderView('view/monitorTab.php');
        expectSessionSite(strpos($monitor, 'window.avideoToastSuccess?.(') !== false
            && strpos($monitor, 'window.avideoToastError?.(') !== false && !preg_match('/avideoToast(?:Success|Error)\(/', $monitor),
            'Monitor actions do not require Streamer notifications');
        setSessionSite(" \t ", $siteB);
        expectSessionSite(Login::getSessionStreamerURL() === '', 'A blank session site must not become a relative address');
        setSessionSite($siteA, $siteB, " \t ");
        expectSessionSite(Login::getSessionStreamerURL() === '', 'A blank forced site must not become a relative address');

        $_SESSION['login']->categories = [
            (object) ['id' => '5suffix', 'hierarchyAndName' => 'Rock &amp; Roll'],
            (object) ['id' => 6, 'hierarchyAndName' => 'Rock & Roll'],
            (object) ['id' => 7, 'hierarchyAndName' => 'Arts & Crafts/&lt;Jazz&gt; &quot;Live&quot;'],
        ];
        ob_start();
        getCategoriesSelect('categories_id_upload');
        $select = ob_get_clean();
        foreach ([5, 6] as $id) {
            expectSessionSite(strpos($select, '<option value="' . $id . '">Rock &amp; Roll</option>') !== false,
                "Category $id renders its integer id and exactly one level of encoding");
        }
        expectSessionSite(strpos($select, '<option value="7">Arts &amp; Crafts/&lt;Jazz&gt; &quot;Live&quot;</option>') !== false,
            'Mixed parent and child category names stay text');

        // A link alone still needs an explicitly configured destination to submit on page load.
        foreach ([
            ['public', '', '', $siteB, false],
            ['blank', " \r\n ", '', $siteB, false],
            ['listed', "$siteA\r\n https://b.invalid ", '', $siteB, true],
            ['unlisted', $siteA, '', $siteB, false],
            ['forced', '', $siteA, $siteB, true],
            ['http', 'http://b.invalid', '', 'http://b.invalid/', true],
            ['listed without scheme', 'b.invalid', '', $siteB, true],
            ['different path', $siteB . 'studio/', '', $siteB, false],
            ['different port', 'https://b.invalid:8443/', '', $siteB, false],
            ['implicit local exception', $siteA, '', 'http://localhost/AVideo/', false],
            ['explicit local entry', 'http://localhost/AVideo/', '', 'http://localhost/AVideo/', true],
        ] as [$case, $allowed, $forced, $requested, $submit]) {
            Configuration::$allowedStreamersURL = $allowed;
            setSessionSite($siteA, $requested, $forced);
            $_GET = $_REQUEST += ['user' => 'bob', 'pass' => 'encoded-b', 'encodedPass' => '1'];
            $html = renderIndex();
            expectSessionSite(!isset($_SESSION['login']) && strpos($html, 'value="' . ($forced ?: $requested) . '" required') !== false
                && strpos($html, 'value="bob" required') !== false && strpos($html, 'value="encoded-b"') !== false
                && strpos($html, 'var encodedPass = true;') !== false, "$case link logs off and prefills the correct form");
            expectSessionSite((strpos($html, "$('#loginForm').submit()") !== false) === $submit
                && (strpos($html, 'id="loginForm" hidden') !== false) === $submit
                && (strpos($html, "$('#mainButton').focus()") !== false) === !$submit
                && (strpos($html, 'Check the Streamer Site, then click Sign in.') !== false) === !$submit,
                "$case link uses the expected confirmation policy");
            $logo = rtrim($forced ?: $requested, '/') . '/videos/userPhoto/logo.png';
            expectSessionSite($submit ? strpos($html, 'src="' . $logo . '"') !== false : strpos($html, 'id="signInLogo"') === false,
                "$case link only uses the automatic sign-in site's custom logo");
            if ($submit) {
                expectSessionSite(renderedThemes($html) === [rtrim($forced ?: $requested, '/') . '/view/theme.css.php'],
                    "$case link uses only the selected Streamer's theme while signing in");
            }
        }
        // The upload menu posts the site and both credentials together. An open Encoder can
        // recognize its own origin without trusting every site that posts a form to it.
        $encoderOrigin = 'https://encoder.invalid';
        $global['webSiteRootURL'] = $encoderOrigin . '/Encoder/';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        foreach ([
            ['upload menu', $encoderOrigin, $encoderOrigin . '/', '', true],
            ['subdirectory', $encoderOrigin, $encoderOrigin . '/studio/', '', true],
            ['explicit default port', $encoderOrigin, 'https://encoder.invalid:443/', '', true],
            ['separate configured Streamer', 'https://b.invalid', $siteB, $siteB, true],
            ['second configured Streamer', 'https://b.invalid', $siteB, "$siteA\n$siteB", true],
            ['other Streamer on an open Encoder', 'https://b.invalid', $siteB, '', false],
            ['other form origin', 'https://b.invalid', $encoderOrigin . '/', '', false],
            ['other destination', $encoderOrigin, $siteB, '', false],
            ['other port', $encoderOrigin, 'https://encoder.invalid:8443/', '', false],
            ['other scheme', $encoderOrigin, 'http://encoder.invalid/', '', false],
            ['no origin', '', $encoderOrigin . '/', '', false],
            ['opaque origin', 'null', $encoderOrigin . '/', '', false],
            ['unlisted local site', $encoderOrigin, $encoderOrigin . '/', $siteB, false],
        ] as [$case, $origin, $requested, $allowed, $submit]) {
            Configuration::$allowedStreamersURL = $allowed;
            setSessionSite($siteA, $requested);
            $_SERVER['HTTP_ORIGIN'] = $origin;
            $_GET = [];
            $_POST = $_REQUEST += ['user' => 'bob', 'pass' => 'encoded-b', 'playlists_id' => 15];
            $html = renderIndex();
            $themeSite = $submit ? $requested : Streamer::getFirstAllowedURL();
            expectSessionSite(renderedThemes($html) === ($themeSite === '' ? [] : [$themeSite . 'view/theme.css.php'])
                && (strpos($html, 'id="signInTheme"') !== false) === $submit,
                "$case POST loads one theme from the automatic sign-in destination or the configured fallback");
            $scriptSite = Streamer::getFirstAllowedURL();
            expectSessionSite($scriptSite === '' ? strpos($html, 'view/js/script.js') === false
                : strpos($html, 'src="' . $scriptSite . 'view/js/script.js"') !== false,
                "$case POST keeps shared JavaScript independent of the theme");
            expectSessionSite(substr_count($html, "$('#loginForm').submit()") === (int) $submit
                && (strpos($html, 'id="loginForm" hidden') !== false) === $submit
                && (strpos($html, "$('#mainButton').focus()") !== false) === !$submit,
                "$case POST uses the expected confirmation policy without flashing the sign-in form");
            expectSessionSite(strpos($html, 'id="pleaseWaitDialog" class="modal encoder-sign-in' . ($submit ? ' in' : '') . '"') !== false
                && strpos($html, 'id="signInStatus" role="status">Signing in...</p>') !== false
                && strpos($html, $global['webSiteRootURL'] . 'view/css/signIn.css?') !== false
                && strpos($html, 'aria-labelledby="signInStatus"') !== false,
                "$case POST shows the waiting screen immediately only when signing in automatically");
            $dialog = substr($html, strpos($html, 'id="pleaseWaitDialog"'), strpos($html, '</p>') - strpos($html, 'id="pleaseWaitDialog"'));
            expectSessionSite(stripos($dialog, 'AVideo') === false && strpos($dialog, 'view/img/favicon.png') === false
                && ($submit ? strpos($dialog, 'src="' . $requested . 'videos/userPhoto/logo.png"') !== false
                    && strpos($dialog, 'referrerpolicy="no-referrer"') !== false : strpos($dialog, '<img') === false),
                "$case POST keeps sign-in white-label and never uses another site's logo");
            expectSessionSite(!isset($_SESSION['login']) && strpos($html, 'var encodedPass = true;') !== false
                && strpos($html, "url.searchParams.append('playlists_id', 15)") !== false,
                "$case POST keeps the playlist and encoded login separate from the previous session");
        }
        Configuration::$allowedStreamersURL = '';
        setSessionSite(null, $encoderOrigin . '/');
        $_SERVER['HTTP_ORIGIN'] = $encoderOrigin;
        $_GET = ['pass' => 'encoded-b'];
        $_POST = $_REQUEST += ['user' => 'bob'];
        $_REQUEST += $_GET;
        expectSessionSite(strpos(renderIndex(), "$('#mainButton').focus()") !== false, 'A password from the query cannot complete the button POST');
        $_POST['pass'] = 'other-value';
        expectSessionSite(strpos(renderIndex(), "$('#mainButton').focus()") !== false, 'The form must use the exact credentials from the POST');
        $_POST = $_REQUEST;
        $_GET = ['justLogin' => 1];
        $html = renderIndex();
        expectSessionSite(strpos($html, 'id="loginForm" hidden') === false && strpos($html, "$('#loginForm').submit()") === false,
            'A return without a usable session allows a manual retry without looping');
        $_POST = $_GET = [];
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_ORIGIN']);
        $global['webSiteRootURL'] = $encoderOrigin . '/';
        Configuration::$allowedStreamersURL = $siteA;
        setSessionSite(null, $siteB);
        $_REQUEST += ['user' => 'bob', 'pass' => 'encoded-b'];
        $_GET = ['webSiteRootURL' => $siteA, 'user' => 'bob', 'pass' => 'encoded-b'];
        expectSessionSite(strpos(renderIndex(), "$('#loginForm').submit()") === false,
            'The trust check uses the site in the form even when the query and request differ');
        unset($_GET['webSiteRootURL']);
        expectSessionSite(strpos(renderIndex(), "$('#mainButton').focus()") === false, 'Credentials alone are not a complete sign-in link');
        setSessionSite($siteA, $siteB);
        $_GET = $_REQUEST += ['user' => 'bob', 'pass' => 'encoded-b', 'justLogin' => '1'];
        $uploadPage = renderIndex();
        expectSessionSite(strpos($uploadPage, 'id="fileupload"') !== false && Login::getStreamerId() === 1,
            'The return after login does not log off or submit again');
        expectSessionSite(strpos($uploadPage, 'id="pleaseWaitDialog"') === false && strpos($uploadPage, 'view/css/signIn.css') === false,
            'The upload page retains its regular progress dialog');
        expectSessionSite(renderedThemes($uploadPage) === [$siteA . 'view/theme.css.php'],
            'The upload page still gets the theme from the authenticated site');
        $_GET = [];

        // No session at all.
        setSessionSite(null, $siteB);
        // The password is typed on the sign-in page: the request only prefills the site field.
        $unsafeSite = $siteB . '"><script src="https://b.invalid/x.js"></script>';
        foreach ([
            ['forceStreamerSiteURL', 'https://forced.invalid', "$siteA\nhttps://c.invalid/", 'https://forced.invalid/'],
            ['the first allowed site', '', "\r\n https://a.invalid/sub \r\nhttps://c.invalid/", $siteA],
            ['an empty allowlist', '', '', ''],
            ['a first entry without a scheme', '', "a.invalid/sub/\nhttps://c.invalid/", ''],
        ] as list($case, $forced, $allowed, $expectedSite)) {
            Configuration::$allowedStreamersURL = $allowed;
            foreach ([$siteB, $unsafeSite] as $requestSite) {
                setSessionSite(null, $requestSite, $forced);
                $_GET = ['webSiteRootURL' => $requestSite, 'user' => 'alice'];
                $signIn = renderIndex();
                $_GET = [];
                $field = $forced !== '' ? $forced : htmlspecialchars(substr($requestSite, -1) === '/' ? $requestSite : $requestSite . '/', ENT_QUOTES, 'UTF-8');
                expectSessionSite(strpos($signIn, 'id="loginForm"') !== false && strpos($signIn, 'value="' . $field . '" required') !== false,
                    "Sign-in with $case prefills the encoded site");
                expectSessionSite(!preg_match('~(?:src|href|action|content)\s*=\s*["\'][^"\'>]*b\.invalid~i', $signIn)
                    && !preg_match('~(?:url:|webSiteRootURL =)\s*["\'][^"\']*b\.invalid~', $signIn), "Sign-in with $case loads nothing from the request site");
                expectSessionSite(strpos($signIn, 'https://encoder.invalid/node_modules/jquery/dist/jquery.min.js') !== false,
                    "Sign-in with $case keeps the Encoder's own jQuery");
                expectSessionSite(strpos($signIn, 'var webSiteRootURL = ' . json_encode($expectedSite, JSON_HEX_TAG)) !== false,
                    "Sign-in with $case uses the configured address in its JavaScript");
                preg_match_all('~(?:src|href)="(https?://[^"]*)"~', $signIn, $assets);
                $streamerAssets = array_values(array_filter($assets[1], static function ($url) { return strpos($url, 'https://encoder.invalid/') !== 0; }));
                expectSessionSite($expectedSite === '' ? $streamerAssets === []
                    : in_array($expectedSite . 'view/js/script.js', $streamerAssets, true)
                        && count(preg_grep('~^' . preg_quote($expectedSite, '~') . '~', $streamerAssets)) === count($streamerAssets),
                    "Sign-in with $case loads the Streamer assets only from the configured address");
                expectSessionSite((strpos($signIn, 'swal(') !== false) === ($expectedSite !== '') && strpos($signIn, 'role="alert"') !== false,
                    "Sign-in with $case can show a login error, also when the Streamer assets do not load");
            }
        }
        // A refused login leaves a session that is not logged in; its site is not trusted either.
        Configuration::$allowedStreamersURL = $siteA;
        setSessionSite($siteB, $siteB);
        $_SESSION['login']->isLogged = $_SESSION['login']->canUpload = false;
        expectSessionSite(strpos(renderView('view/index.header.php'), 'b.invalid') === false, 'A refused login does not choose the script site');
        $_SESSION['login']->siteLogo = $siteB . 'view/img/logo.png';
        $signIn = renderIndex();
        expectSessionSite(strpos($signIn, 'src="' . $siteB . 'view/img/logo.png') === false
            && strpos($signIn, 'value="' . $siteB . '" required') !== false, 'A refused login cannot supply the sign-in logo');
        Configuration::$allowedStreamersURL = '';
        setSessionSite(null, $siteB);
        list($grant, $urls) = requestedLoginCodeURLs();
        expectSessionSite($grant === false && $urls === [], 'No session sends nothing');
        expectSessionSite(strpos(renderView('view/streamerResources/videosId.php'), 'videos.json.php') === false, 'No session renders no autocomplete');

        setSessionSite($siteA, $siteB);
        $_SESSION['login']->canUpload = false;
        $_SESSION['login']->siteLogo = $siteA . 'view/img/logo.png';
        $signIn = renderIndex();
        expectSessionSite(strpos($signIn, 'src="' . $siteA . 'view/img/logo.png?') !== false,
            'An authenticated non-uploader keeps the session logo');
        expectSessionSite(strpos($signIn, 'swal(') !== false, 'The sign-in form keeps Streamer dialogs when available');
        expectSessionSite(strpos($signIn, 'src="' . $siteA . 'view/js/script.js"') !== false
            && strpos($signIn, 'value="' . $siteB . '" required') !== false,
            'A signed-in non-uploader can select another site without changing the script source');

        setSessionSite($siteA, $siteB);
        $index = renderIndex();
        expectSessionSite(strpos($index, '.selectpicker()') !== false && strpos($index, "Cookies.set('format'") !== false
            && strpos($index, 'encoderDataTable("#grid"') !== false && strpos($index, "url: streamerURL + 'status'") !== false
            && substr_count($index, 'bootstrap-datetimepicker.min.js') === 1 && substr_count($index, '.datetimepicker(') === 3,
            'The authenticated upload page keeps its Streamer controls');
        $manager = renderManagerIndex();
        expectSessionSite(strpos($manager, 'id="downloadForm"') !== false && strpos($manager, 'href="#download"') !== false
            && strpos($manager, 'data-site="' . $siteA . '"') !== false
            && strpos($manager, 'onclick="addNewCategory(') !== false && strpos($manager, 'onclick="addNewUserGroup(') !== false,
            'With the site, keep import and management controls available');
        expectSessionSite(substr_count($manager, 'Audio &lt;Mix&gt; &amp; &quot;Video&quot;') === 2
            && strpos($manager, 'name="usergroups_id[]" value="6"') !== false,
            'The group label and tooltip preserve the complete name and checkbox value');
        // The upload panel shows the request's callback values as text and forwards them unchanged.
        $callback = '{"note":"<b>A & \\"B\\"</b>","order":12,"nested":{"key":"<i>"}}';
        $_REQUEST['callback'] = $callback;
        $index = renderIndex();
        expectSessionSite(strpos($index, '<b>A') === false && strpos($index, '<i>"') === false
            && strpos($index, '<strong>note</strong>: &lt;b&gt;A &amp; &quot;B&quot;&lt;/b&gt;<br>') !== false,
            'The upload panel encodes the callback values');
        expectSessionSite(strpos($index, '<strong>order</strong>: 12<br>') !== false
            && strpos($index, '<strong>nested</strong>: {&quot;key&quot;:&quot;&lt;i&gt;&quot;}<br>') !== false,
            'The upload panel shows plain and nested callback values');
        expectSessionSite(preg_match('/id="callback" value="([^"]*)"/', $index, $match)
            && json_decode(base64_decode($match[1])) == json_decode($callback), 'The callback is forwarded unchanged');
        unset($_REQUEST['callback']);
        // The session id of the request goes into the page's JavaScript addresses.
        $_GET['PHPSESSID'] = "id'<b>";
        $index = renderIndex();
        expectSessionSite(strpos($index, "id'<b>") === false && strpos($index, "'queue?PHPSESSID=id%27%3Cb%3E'") !== false,
            'The upload page encodes the request session id');
        $_GET['PHPSESSID'] = 'abc,DEF-123';
        parse_str(getPHPSessionIDURL(), $parsed);
        expectSessionSite($parsed === ['PHPSESSID' => 'abc,DEF-123'], 'A session id reaches the Encoder unchanged');
        unset($_GET['PHPSESSID']);
        // The Update tab is part of the same page for an Encoder admin. The file does not exist, so no query runs.
        $_POST['updateFile'] = 'missing-<b>"A"</b>.sql';
        $previousDisplay = ini_set('display_errors', '0');
        $update = renderView('update/update.php');
        ini_set('display_errors', (string) $previousDisplay);
        unset($_POST['updateFile']);
        expectSessionSite(strpos($update, '<b>') === false && strpos($update, 'missing-&lt;b&gt;&quot;A&quot;&lt;/b&gt;.sql') !== false,
            'The Update tab encodes the requested file name');

        // The jQuery upload form sends #user and #pass to the session site its form renders.
        $uploadJS = file_get_contents(dirname(__DIR__) . '/view/jquery-file-upload/js/main.js');
        $uploadForm = file_get_contents(dirname(__DIR__) . '/view/jquery-file-upload/form.php');
        expectSessionSite(strpos($uploadJS, 'webSiteRootURL +') === false, 'The upload form never sends credentials to the request site');
        expectSessionSite(strpos($uploadJS, "sessionStreamerURL + 'objects/videoAddNew.json.php'") !== false
            && strpos($uploadJS, "sessionStreamerURL + 'view/managerVideosLight2.php") !== false, 'The upload form uses the session site');
        expectSessionSite(strpos($uploadForm, 'id="sessionStreamerURL" value="<?php echo htmlspecialchars(Login::getSessionStreamerURL()') !== false,
            'The upload form renders the session site');

        setSessionSite("https://a.invalid/art&design/studio's/", $siteB);
        $form = renderView('view/jquery-file-upload/form.php');
        expectSessionSite(strpos($form, 'id="videoEditorToggle"') !== false && strpos($form, 'function isEditorEnabled()') !== false,
            'A session site keeps the editor preference available');
        expectSessionSite(strpos($form, 'id="sessionStreamerURL" value="https://a.invalid/art&amp;design/studio&#039;s/"') !== false,
            'The rendered URL is escaped for a quoted HTML attribute');
        expectSessionSite(strpos($form, 'id="sessionStreamerURL"') < strpos($form, 'view/jquery-file-upload/js/main.js'),
            'The site field is present before the upload script loads');
        // The Streamer sends the user name through htmlentities(); the browser must read back the plain name.
        foreach ([['alice', 'encoded-pass-a', 'alice'], [htmlentities('Renée & Co'), '_user_hash_1', 'Renée & Co'],
            ['a"b<i>\'c', 'p"q<i>\'r', 'a"b<i>\'c']] as list($user, $pass, $expectedUser)) {
            $_SESSION['login']->user = $user;
            $_SESSION['login']->pass = $pass;
            $form = renderView('view/jquery-file-upload/form.php');
            foreach (['user' => $expectedUser, 'pass' => $pass] as $id => $expected) {
                expectSessionSite(preg_match('/<input type="hidden" id="' . $id . '" value="([^"]*)">/', $form, $match)
                    && strpos($match[1], '<') === false && html_entity_decode($match[1], ENT_QUOTES, 'UTF-8') === $expected,
                    "The upload form keeps the complete $id value inside its attribute");
            }
        }

        // Local Encoder page: its launcher script and site come from the session (rendered last: it declares a function).
        setSessionSite($siteA, $siteB);
        ob_start();
        include $sessionCredsDir . '/view/localEncoder.php';
        $html = ob_get_clean();
        expectSessionSite(strpos($html, 'src="' . $siteA . 'plugin/CustomizeAdvanced/localEncoderLauncher.js?v=2"') !== false,
            'The Local Encoder page loads its launcher from the session site');
        expectSessionSite(strpos($html, 'b.invalid') === false, 'The Local Encoder page never uses the request site');
    } catch (Throwable $th) {
        $failure = $th;
    } finally {
        ini_set('error_log', (string) $previousLog);
        foreach (['/objects', '/videos', '/view/jquery-file-upload', '/view/js', '/view/css', '/view', '/locale', ''] as $dir) {
            foreach (glob($sessionCredsDir . $dir . '/*') as $file) { if (is_file($file)) { unlink($file); } }
            rmdir($sessionCredsDir . $dir);
        }
    }
    if ($failure) {
        fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . PHP_EOL);
        exit(1);
    }
    echo "PASS: $checks session site credential checks\n";
}
