<?php

header('Set-Cookie: cross-site-cookie=name; SameSite=None; Secure');
if (!class_exists('Login')) {
    require_once dirname(__FILE__) . '/../videos/configuration.php';
    require_once dirname(__FILE__) . '/Streamer.php';

    class Login {

        private static function modifyUrl($url) {
            $url = str_ireplace(array('rtmp://'), array(''), $url);
            $url = str_ireplace(array('https://https://'), array('https://'), $url);
            if (strpos($url, '/live?p=') !== false) {
                $parsedUrl = parse_url($url);
                $path = isset($parsedUrl['path']) ? $parsedUrl['path'] : '';

                // Remove everything after the last '/' before '/live?p='
                $path = substr($path, 0, strrpos($path, '/live?p='));

                return $parsedUrl['scheme'] . '://' . $parsedUrl['host'] . $path . '/';
            }
            return $url;
        }

        // Successful job logins made by this process, per streamers_id
        private static $jobLogins = array();

        // This request already logged a user in (or tried to), so do not try the login cookies
        private static $userLoginTried = false;

        static function run(
            $user,
            #[\SensitiveParameter]
            $pass,
            $aVideoURL,
            $encodedPass = false,
            &$loginError = null
        ) {
            self::$userLoginTried = true;
            // Only for a login request: a worker keeps its own limits while it encodes
            ini_set('memory_limit', '50M');
            ini_set('max_execution_time', 10);
            $loginError = null;
            $object = self::requestLogin($user, $pass, $aVideoURL, $encodedPass, null, $loginError);
            if ($object === false) {
                return false;
            }
            _session_start();
            $object->PHPSESSID = session_id(); // to allow cross domain logins
            $_SESSION['login'] = $object;
            error_log("Login:: done session_login ");
        }

        /**
         * Log in on the site without changing the session. Only user logins set cookies.
         * @return object|false false on failed verification or a refused job login
         */
        private static function requestLogin(
            $user,
            #[\SensitiveParameter]
            $pass,
            $aVideoURL,
            $encodedPass,
            ?Streamer $jobStreamer = null,
            &$loginError = null
        ) {
            global $_runLogin, $global;
            $isUserLogin = $jobStreamer === null;
            $aVideoURL = self::modifyUrl($aVideoURL);

            if (empty(getExternalHttpUrlForShell($aVideoURL, 'Login::run'))) {
                _error_log("Login::run blocked by URL safety validation. URL=({$aVideoURL}) allowPrivateNetworkURLs=" . (!empty($global['allowPrivateNetworkURLs']) ? 'true' : 'false'));
                $object = new stdClass();
                $object->streamer = false;
                $object->streamers_id = 0;
                $object->isLogged = false;
                $object->isStreamerAdmin = false;
                $object->isAdmin = false;
                $object->canUpload = false;
                $object->canComment = false;
                $object->canCreateCategory = false;
                $object->theme = '';
                $object->categories = array();
                $object->userGroups = array();
                $object->error = 'blocked_by_url_safety_validation';
                return $object;
            }

            $index = "$user, $pass, $aVideoURL";
            if (!isset($_runLogin)) {
                $_runLogin = array();
            }
            if (empty($_runLogin[$index])) {
                // Decode HTML entities in username (e.g. &oacute; -> ó) to handle
                // special characters sent from remote AVideo sites
                $user = html_entity_decode($user, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                _error_log("Login::run ($user, ***, $aVideoURL, $encodedPass)");
                global $global;
                $agent = getSelfUserAgent();
                $aVideoURL = trim($aVideoURL);
                if (substr($aVideoURL, -1) !== '/') {
                    $aVideoURL .= "/";
                }
                $postdata = http_build_query(
                        array(
                            'user' => $user,
                            'pass' => $pass,
                            'encodedPass' => $encodedPass
                        )
                );

                // Por padrão, não verifica SSL (true). Somente verifica se explicitamente setado para false
                $disableSSLVerification = !isset($global['disableSSLVerification']) || $global['disableSSLVerification'] !== false;
                $opts = array(
                    "ssl" => array(
                        "verify_peer" => !$disableSSLVerification,
                        "verify_peer_name" => !$disableSSLVerification,
                        "allow_self_signed" => $disableSSLVerification
                    ),
                    'http' => array(
                        'method' => 'POST',
                        'header' => array(
                            "Content-type: application/x-www-form-urlencoded\r\n",
                            "User-Agent: {$agent}\r\n"),
                        'content' => $postdata
                    ),
                );

                $context = stream_context_create($opts);
                $url = $aVideoURL . 'login?user=' . urlencode($user) . '&pass=' . urlencode($pass) . '&encodedPass=' . urlencode($encodedPass);

                //echo $url;exit;
                error_log("Login::run request login user ($user)");
                $result = url_get_contents($url, $context);
                error_log("Login::run request login complete user ($user)");
                if (empty($result)) {
                    error_log("Get Login fail, try again user ($user)");
                    $result = url_get_contents($url);
                }

                //error_log("Login::run response: ($result)");
                if (empty($result)) {
                    $object = new stdClass();
                    $object->streamer = false;
                    $object->streamers_id = 0;
                    $object->isLogged = false;
                    $object->isStreamerAdmin = false;
                    $object->isAdmin = false;
                    $object->canUpload = false;
                    $object->canComment = false;
                    $object->canCreateCategory = false;
                    $object->theme = '';
                    $object->categories = array();
                    $object->userGroups = array();
                    error_log("Login::run Error on Login context");
                    // Never log $url: it has the password
                    _error_log("Login::run no answer from {$aVideoURL}login?user=" . urlencode($user) . '&pass=***');
                } else {
                    $result = remove_utf8_bom($result);
                    $object = json_decode($result);
                    if (!$isUserLogin && empty($object->isLogged)) {
                        return false;
                    }
                    if (is_object($object)) {
                        error_log("Login::run got an object");
                        if(!empty($object->streamer)){
                            $object->streamerDetails = $object->streamer;
                        }else{
                            $object->streamerDetails = false;
                        }
                        $object->streamer = $aVideoURL;
                        $object->streamers_id = 0;
                        if (!empty($object->canUpload) || !empty($object->isAdmin)) {
                            if ($isUserLogin) {
                                $object->streamers_id = Streamer::createIfNotExists($user, $pass, $aVideoURL, $encodedPass);
                            } elseif (Streamer::isURLAllowed($aVideoURL)) {
                                // A forced URL changes the destination, not the row that owns the job.
                                $object->streamers_id = $jobStreamer->getId();
                            }
                        }
                        if ($object->streamers_id) {
                            $s = $jobStreamer ?? new Streamer($object->streamers_id);
                            $resultV = $s->verify();
                            if (!empty($resultV) && !$resultV->verified) {
                                $verificationMessage = '';
                                if (!empty($resultV->msg)) {
                                    $verificationMessage = is_array($resultV->msg) ? implode(' ', $resultV->msg) : (string) $resultV->msg;
                                }
                                $siteUnavailable = !empty($resultV->isPrivate)
                                    || preg_match('/does not respond|not accessible|unreachable|timed out|timeout|could not connect|connection failed/i', $verificationMessage);
                                if (!$siteUnavailable) {
                                    error_log("Error on Login not verified");
                                    return false;
                                }
                                _error_log("Verification unavailable; allowing login for {$aVideoURL}: {$verificationMessage}");
                            }

                            if (!$encodedPass || $encodedPass === 'false') {
                                $pass = encryptPassword($pass, $aVideoURL);
                            }
                            // Only renew the credential the job used. A user login can replace a job renewal.
                            if (is_string($object->pass ?? null) && $object->pass !== '') {
                                $s->replacePass($s->getPass(), $object->pass, $isUserLogin);
                            }
                            // A skipped write can mean either a concurrent renewal or a reassigned row.
                            // Check the account after the write, before using it for the session or job.
                            $current = new Streamer($object->streamers_id);
                            if (!$current->isSameAccount($s)) {
                                $loginError = 'The Streamer account changed during sign-in. Please sign in again.';
                                return false;
                            }
                            $object->isStreamerAdmin = $object->isAdmin;
                            $object->isAdmin = $current->getIsAdmin();
                            // Only set cookies for browser requests; CLI workers do not need headers.
                            if ($isUserLogin && !isCommandLineInterface() && !headers_sent()) {
                                // Page scripts never read these cookies, so keep them out of JavaScript's reach.
                                // SameSite is left to the browser default, as before.
                                $cookieOptions = array(
                                    'expires' => time() + 3600 * 24 * 2, // 2 day
                                    'path' => '/',
                                    // Secure only when this request itself came over HTTPS, so plain HTTP setups keep working.
                                    'secure' => !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off',
                                    'httponly' => true,
                                );
                                setcookie("encoder_user", $user, $cookieOptions);
                                setcookie("encoder_pass", $pass, $cookieOptions);
                                setcookie("encoder_aVideoURL", $aVideoURL, $cookieOptions);
                            } else {
                                error_log("Login::run skip setcookie (cli=" . (isCommandLineInterface() ? 'true' : 'false') . ", headers_sent=" . (headers_sent() ? 'true' : 'false') . ")");
                            }
                            error_log("Login:: almost done");
                        }
                    } else {
                        $object = new stdClass();
                        // Do not log the answer: it may have the login URL or a password
                        _error_log("Encoder Login Error: " . json_error() . " {$aVideoURL} answered " . strlen($result) . " bytes that are not a login object");
                    }
                }
                if (empty($object->streamers_id)) {
                    // Without a local streamers record, never trust the privileges in the remote answer
                    $object->isStreamerAdmin = false;
                    $object->isAdmin = false;
                    $object->canUpload = false;
                }
                $object->aVideoURL = $url;
                $object->result = '';
            } else {
                $object = $_runLogin[$index];
            }
            return $object;
        }

        static function logoff() {
            error_log("logoff:: done");
            unset($_SESSION['login']);
            self::clearLoginCookies();
        }

        private static function clearLoginCookies() {
            if (!isCommandLineInterface() && !headers_sent()) {
                setcookie('encoder_user', '', -1, "/");
                setcookie('encoder_pass', '', -1, "/");
                setcookie('encoder_aVideoURL', '', -1, "/");
            }
            unset($_COOKIE['encoder_user']);
            unset($_COOKIE['encoder_pass']);
            unset($_COOKIE['encoder_aVideoURL']);
        }

        /**
         * Log in with the cookies of an earlier login, at most once per request.
         */
        private static function loginFromCookies() {
            // run() and Streamer::verify() set short limits for a login request, but this request goes on
            // (it can be an upload). Do not hold it for long either when the site does not answer.
            $limits = array();
            foreach (array('memory_limit', 'max_execution_time', 'default_socket_timeout') as $name) {
                $limits[$name] = ini_get($name);
            }
            ini_set('default_socket_timeout', 10);
            try {
                $result = Login::run($_COOKIE['encoder_user'], $_COOKIE['encoder_pass'], $_COOKIE['encoder_aVideoURL'], true);
            } finally {
                foreach ($limits as $name => $value) {
                    ini_set($name, $value);
                }
            }
            $isLogged = !empty($_SESSION['login']->isLogged);
            if ($result === false || (!$isLogged && !empty($_SESSION['login']->streamer))) {
                // The site refused them. Repeating it on each request would block the account there.
                self::clearLoginCookies();
            }
            return $isLogged;
        }

        static function isLogged() {
            global $global;
            $isLogged = !empty($_SESSION['login']->isLogged);
            if (!$isLogged && !self::$userLoginTried && !empty($_COOKIE['encoder_user']) && !empty($_COOKIE['encoder_pass']) && !empty($_COOKIE['encoder_aVideoURL'])) {
                self::$userLoginTried = true;
                if (!is_string($_COOKIE['encoder_user']) || !is_string($_COOKIE['encoder_pass']) || !is_string($_COOKIE['encoder_aVideoURL'])) {
                    self::clearLoginCookies();
                    return false;
                }
                if (!Streamer::isURLAllowed($_COOKIE['encoder_aVideoURL']) || empty(getExternalHttpUrlForShell($_COOKIE['encoder_aVideoURL'], 'Login::isLogged cookie URL'))) {
                    _error_log("Login::isLogged blocked cookie auto-login by URL validation. URL=(" . $_COOKIE['encoder_aVideoURL'] . ") allowPrivateNetworkURLs=" . (!empty($global['allowPrivateNetworkURLs']) ? 'true' : 'false'));
                    self::clearLoginCookies();
                    return false;
                }
                error_log("isLogged: Login::run");
                $isLogged = self::loginFromCookies();
            } else if (!$isLogged && !empty($_SESSION['login'])) {
                error_log("isLogged: false ");
            }
            if (!empty($_GET['justLogin'])) {
                //$_GET['justLogin'] = $_SESSION['login']->isLogged;
                //error_log("isLogged:: session_login = " . json_encode($_SESSION['login']->isLogged));
            }
            return $isLogged;
        }

        static function isAdmin() {
            return !empty($_SESSION['login']->isAdmin);
        }

        static function isStreamerAdmin() {
            return !empty($_SESSION['login']->isStreamerAdmin);
        }

        static function canBulkEncode() {
            global $global;
            if (!self::isLogged()) {
                return false;
            }
            if (self::isAdmin()) {
                return true;
            }
            if (empty($global['disableBulkEncode']) && self::canUpload()) {
                return true;
            }
            return false;
        }

        static function canUpload() {
            //error_log("canUpload: ". json_encode($_SESSION['login']));
            return self::isAdmin() || self::isStreamerAdmin() || (self::isLogged() && !empty($_SESSION['login']->canUpload));
        }

        static function canStream() {
            //error_log("canUpload: ". json_encode($_SESSION['login']));
            return self::isAdmin() || self::isStreamerAdmin() || (self::isLogged() && !empty($_SESSION['login']->canStream));
        }

        static function canComment() {
            return !empty($_SESSION['login']->canComment);
        }

        static function canCreateCategory() {
            return self::isStreamerAdmin() || !empty($_SESSION['login']->canCreateCategory);
        }

        static function getTheme() {
            return !empty($_SESSION['login']->theme);
        }

        static function getStreamerURL() {
            return Streamer::getStreamerURL();;
        }

        /**
         * The site this session logged in to, or an empty string. Use it wherever the session's
         * user and password are sent: unlike getStreamerURL(), it never follows the request's
         * webSiteRootURL.
         */
        static function getSessionStreamerURL() {
            global $global;
            $site = !empty($global['forceStreamerSiteURL']) ? $global['forceStreamerSiteURL'] : ($_SESSION['login']->streamer ?? '');
            $site = is_string($site) ? trim($site) : '';
            return !empty($site) ? addLastSlash($site) : '';
        }

        /**
         * The site whose scripts and styles a page loads, or an empty string. The password is typed
         * on the sign-in page, so without a session it is a configured address, never the request's.
         */
        static function getAssetsStreamerURL() {
            global $global;
            // canUpload() also tries the login cookies
            if (self::canUpload() || self::isLogged() || !empty($global['forceStreamerSiteURL'])) {
                return self::getSessionStreamerURL();
            }
            return Streamer::getFirstAllowedURL();
        }

        /**
         * Host, explicit port and path of a site address, or an empty string when it is not one.
         * http and https are the same site.
         */
        private static function getSiteIdentity($siteURL) {
            if (!is_string($siteURL)) {
                return '';
            }
            $parts = parse_url(trim($siteURL));
            if (empty($parts['host']) || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
                || isset($parts['query']) || isset($parts['fragment'])) {
                return '';
            }
            $defaultPort = strtolower($parts['scheme']) === 'https' ? 443 : 80;
            $port = isset($parts['port']) && $parts['port'] !== $defaultPort ? ':' . $parts['port'] : '';
            return strtolower($parts['host']) . $port . addLastSlash(rtrim($parts['path'] ?? '', '/'));
        }

        /**
         * Whether the session login was made on this site. It reads the session because
         * getStreamerURL() returns the webSiteRootURL of the request when there is one.
         */
        static function isSessionFromSite($siteURL) {
            $requestedSite = self::getSiteIdentity($siteURL);
            return $requestedSite !== '' && $requestedSite === self::getSiteIdentity($_SESSION['login']->streamer ?? '');
        }

        static function getStreamerUser() {
            if (!static::isLogged()) {
                return false;
            }
            global $global;
            return $_SESSION['login']->user;
        }

        static function getStreamerPass() {
            if (!static::isLogged()) {
                return false;
            }
            global $global;
            return $_SESSION['login']->pass;
        }

        static function getStreamerUserId() {
            if (!static::isLogged()) {
                return false;
            }
            return intval($_SESSION['login']->id);
        }

        static function getStreamerId() {
            if (!static::isLogged()) {
                return 0;
            }
            return intval($_SESSION['login']->streamers_id);
        }

        /**
         * Get the resolutions allowed for a streamers row (the owner of a job). The session can
         * belong to another Streamer, so it is used only when it is a login of that same row;
         * otherwise the row logs in with its own credentials, once per process.
         * @return array|null Array of allowed resolutions or null if not set
         */
        static function getAllowedResolutions($streamersId) {
            $streamersId = intval($streamersId);
            $sessionLogin = $_SESSION['login'] ?? null;
            if ($streamersId && !empty($sessionLogin->isLogged) && intval($sessionLogin->streamers_id ?? 0) === $streamersId
                && !empty($sessionLogin->allowedResolutions) && is_array($sessionLogin->allowedResolutions)) {
                _error_log("Login::getAllowedResolutions - streamers_id=$streamersId from the session: " . json_encode($sessionLogin->allowedResolutions));
                return $sessionLogin->allowedResolutions;
            }

            // Keep the current site available to CLI callers without replacing a command's own login.
            $followsJob = isCommandLineInterface() && (empty($sessionLogin->isLogged) || in_array($sessionLogin, self::$jobLogins, true));
            $login = self::$jobLogins[$streamersId] ?? null;
            $jobSite = false;
            if ($login === null) {
                $login = self::retryLoginWithDatabaseCredentials($streamersId, $jobSite);
                // A remote login can supply restrictions even if the Encoder refused the local row.
                // Only a login bound to the job may persist in the cache or CLI session.
                if (!empty($login->isLogged) && (int) $login->streamers_id === $streamersId) {
                    self::$jobLogins[$streamersId] = $login;
                }
            }
            if ($followsJob) {
                $_SESSION['login'] = self::$jobLogins[$streamersId] ?? (object) array('isLogged' => false, 'streamer' => $jobSite);
            }
            if (empty($login->isLogged)) {
                _error_log("Login::getAllowedResolutions - streamers_id=$streamersId could not log in, no allowedResolutions");
                return null;
            }
            $resolutions = $login->allowedResolutions ?? null;
            $resolutions = !empty($resolutions) && is_array($resolutions) ? $resolutions : null;
            _error_log("Login::getAllowedResolutions - streamers_id=$streamersId from its own login: " . json_encode($resolutions));
            return $resolutions;
        }

        /**
         * Log in with the credentials stored in a streamers row, for a job of that row.
         * It never changes the session and never sets cookies.
         * @return object|false The site's login answer, or false on failure
         */
        private static function retryLoginWithDatabaseCredentials($streamersId, &$streamerURL) {
            try {
                if (!$streamersId) {
                    _error_log("Login::retryLoginWithDatabaseCredentials - No streamers_id found");
                    return false;
                }

                // Load streamer from database
                require_once __DIR__ . '/Streamer.php';
                $streamer = new Streamer($streamersId);
                if (!$streamer->getId()) {
                    _error_log("Login::retryLoginWithDatabaseCredentials - Streamer not found in database: $streamersId");
                    return false;
                }

                $user = $streamer->getUser();
                $pass = $streamer->getPass(); // This should be the encoded password
                // The row's own site (getSiteURL() honors forceStreamerSiteURL). The static
                // getStreamerURL() would follow the request, session or first row instead.
                $streamerURL = $streamer->getSiteURL();

                if (empty($user) || empty($pass) || empty($streamerURL)) {
                    _error_log("Login::retryLoginWithDatabaseCredentials - Missing credentials: user=$user, password is " . (empty($pass) ? 'empty' : 'set') . ", url=$streamerURL");
                    return false;
                }

                _error_log("Login::retryLoginWithDatabaseCredentials - Attempting re-login with user: $user, url: $streamerURL");

                // Streamer::verify() sets a short timeout even when it uses its cache.
                $socketTimeout = ini_get('default_socket_timeout');
                try {
                    $login = self::requestLogin($user, $pass, $streamerURL, true, $streamer);
                } finally {
                    ini_set('default_socket_timeout', $socketTimeout);
                }
                return $login;

            } catch (Exception $e) {
                _error_log("Login::retryLoginWithDatabaseCredentials - Exception: " . $e->getMessage());
                return false;
            }
        }    }

}
