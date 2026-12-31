<?php

if (!class_exists('Streamer')) {
    require_once dirname(__FILE__) . '/Configuration.php';

    class Streamer extends ObjectYPT
    {
        const RESTREAMER_URL = 'https://restream.ypt.me/';
        const API_SECRET_CACHE_SECONDS = 300;
        protected $id, $siteURL, $user, $pass, $priority, $isAdmin, $json, $created, $modified;

        static function getSearchFieldsNames()
        {
            return array('siteURL');
        }

        static function getTableName()
        {
            global $global;
            return $global['tablesPrefix'] . 'streamers';
        }

        private static function get($user, $siteURL)
        {
            global $global;
            if (empty($global)) {
                $global = [];
            }
            $sql = "SELECT * FROM " . static::getTableName() . " WHERE user = ? AND lower(siteURL) = lower(?) LIMIT 1";
            /**
             * @var array $global
             * @var object $global['mysqli']
             */
            $stmt = $global['mysqli']->prepare($sql);
            if (!$stmt) {
                _error_log('Streamer::get prepare failed: (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
                return false;
            }

            $stmt->bind_param('ss', $user, $siteURL);
            if (!$stmt->execute()) {
                _error_log('Streamer::get execute failed: (' . $stmt->errno . ') ' . $stmt->error);
                $stmt->close();
                return false;
            }

            $res = $stmt->get_result();
            if (!$res) {
                _error_log('Streamer::get result failed: (' . $stmt->errno . ') ' . $stmt->error);
                $stmt->close();
                return false;
            }

            $row = $res->fetch_assoc();
            $res->free();
            $stmt->close();
            return $row ?: false;
        }

        private static function getFirst()
        {
            global $global;
            if (empty($global)) {
                $global = [];
            }
            $sql = "SELECT * FROM  " . static::getTableName() . " LIMIT 1";

            /**
             * @var array $global
             * @var object $global['mysqli']
             */
            $res = $global['mysqli']->query($sql);
            if ($res) {
                return $res->fetch_assoc();
            } else {
                die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
            }
            return false;
        }

        static function getFirstURL()
        {
            global $global;
            if (!empty($global['forceStreamerURL'])) {
                return $global['forceStreamerURL'];
            }
            $row = static::getFirst();
            return $row['siteURL'];
        }

        static function getStreamerURL()
        {
            global $global;
            if (!empty($global['forceStreamerSiteURL'])) {
                return $global['forceStreamerSiteURL'];
            }
            $streamerURL = @$_REQUEST['webSiteRootURL'];
            if (empty($streamerURL)) {
                if (!empty($_SESSION['login']) && !empty($_SESSION['login']->streamer)) {
                    $streamerURL = $_SESSION['login']->streamer;
                } else {
                    $streamerURL = Streamer::getFirstURL();
                }
            }
            $streamerURL = addLastSlash($streamerURL);
            return $streamerURL;
        }

        static function createIfNotExists($user, #[\SensitiveParameter] $pass, $siteURL, $encodedPass = false)
        {
            error_log("createIfNotExists:: $user");
            if (substr($siteURL, -1) !== '/') {
                $siteURL .= "/";
            }
            // Also refuse an existing row: its site may have been removed from "Allowed Streamers"
            if (!static::isURLAllowed($siteURL)) {
                return false;
            }
            if (!$encodedPass || $encodedPass === 'false') {
                $pass = encryptPassword($pass, $siteURL);
            }
            if ($row = static::get($user, $siteURL)) {
                if (!empty($row['id'])) {
                    return $row['id'];
                }
            }

            $config = new Configuration();
            $s = new Streamer('');
            $s->setUser($user);
            $s->setPass($pass);
            $s->setSiteURL($siteURL);
            $s->setIsAdmin(0);
            $s->setPriority($config->getDefaultPriority());
            return $s->save();
        }

        protected function requestAuthentication(#[\SensitiveParameter] $credential, $encoded)
        {
            return $this->requestSiteJSON('objects/login.json.php', ['user' => $this->getUser(), 'pass' => $credential, 'encodedPass' => $encoded ? 1 : 0]);
        }

        public function getJobStatus($videosId, $hash, $withCredentials = false)
        {
            if (strtolower((string) parse_url($this->getSiteURL(), PHP_URL_SCHEME)) !== 'https') {
                return (object) ['error' => true, 'code' => 'status_endpoint_unavailable'];
            }
            $fields = ['videos_id' => (int) $videosId, 'video_id_hash' => $hash];
            if ($withCredentials) {
                $fields['user'] = $this->getUser();
                $fields['pass'] = $this->getPass();
                $fields['encodedPass'] = 1;
            }
            return $this->requestSiteJSON('objects/aVideoEncoderStatus.json.php', $fields);
        }

        protected function requestSiteJSON($endpoint, #[\SensitiveParameter] $fields)
        {
            global $global;
            $url = addLastSlash($this->getSiteURL()) . $endpoint;
            if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https'
                || empty(getExternalHttpUrlForShell($url, 'Streamer::refreshAuthentication'))) {
                return false;
            }
            list($body, $status, $redirectURL) = $this->executeSiteRequest($url, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($fields),
                CURLOPT_USERAGENT => getSelfUserAgent(),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $endpoint === 'objects/aVideoEncoderStatus.json.php' ? 3 : 10,
                CURLOPT_TIMEOUT => $endpoint === 'objects/aVideoEncoderStatus.json.php' ? 8 : 30,
                CURLOPT_SSL_VERIFYPEER => $endpoint === 'objects/aVideoEncoderStatus.json.php' ? empty($global['disableSSLVerification']) : true,
                CURLOPT_SSL_VERIFYHOST => $endpoint === 'objects/aVideoEncoderStatus.json.php' && !empty($global['disableSSLVerification']) ? 0 : 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            if ($status >= 300 && $status < 400) {
                // Never follow it (credentials are posted). Log only where it points, without
                // userinfo, query or fragment, and never the posted fields.
                _error_log('Streamer::requestSiteJSON redirected streamers_id=' . (int) $this->getId()
                    . ' endpoint=' . $endpoint . ' status=' . (int) $status
                    . ' target=' . self::describeRedirectTarget($redirectURL));
                return (object) ['error' => true, 'code' => 'streamer_redirected', 'retryable' => false];
            }
            if ($status === 404) {
                return (object) ['error' => true, 'code' => 'status_endpoint_unavailable'];
            }
            if ($status === 429 || $status >= 500 || $status === 0) {
                return (object) ['error' => true, 'code' => $status === 429 ? 'authentication_throttled' : 'streamer_unavailable', 'retryable' => true];
            }
            return $status === 200 ? json_decode($body) : false;
        }

        // Test seam around the curl call only; returns [body, HTTP status, redirect URL].
        protected function executeSiteRequest($url, #[\SensitiveParameter] array $options)
        {
            $curl = curl_init($url);
            curl_setopt_array($curl, $options);
            $body = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $redirectURL = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
            curl_close($curl);
            return [$body, $status, $redirectURL];
        }

        // host[:port]/path only, printable ASCII, capped.
        private static function describeRedirectTarget($location)
        {
            $parts = is_string($location) && $location !== '' ? parse_url($location) : false;
            if (!is_array($parts) || empty($parts['host'])) {
                return '(none)';
            }
            $target = $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . ($parts['path'] ?? '');
            return substr(preg_replace('/[^\x21-\x7E]/', '', $target), 0, 200);
        }

        // A forced destination changes where we log in, not which row owns the credential.
        public function isSameAccount(Streamer $account)
        {
            return $this->id && (int) $this->id === (int) $account->id
                && $this->user === $account->user && $this->siteURL === $account->siteURL;
        }

        public function refreshAuthentication(
            #[\SensitiveParameter]
            $password = null
        ) {
            $result = ['error' => true, 'msg' => 'Could not verify access to the site. Try again later.'];
            $user = $this->getUser();
            $site = $this->getSiteURL();
            $account = clone $this;
            // Authenticate in a separate HTTP request; keep the current encoder session
            // and its admin/owner identity unchanged. Never send credentials in the URL.
            $response = $this->requestAuthentication($password === null ? $account->getPass() : $password, $password === null);
            if (!is_object($response) || !isset($response->isLogged)) {
                if (is_object($response) && ($response->code ?? '') === 'streamer_redirected') {
                    // Not transient: "try again later" would hide a site URL/proxy misconfiguration.
                    $result['msg'] = 'The site answered with a redirect. Check the site URL configured in the Encoder (http/https, www) and any login/CSRF protection or proxy in front of the site.';
                }
                return $result;
            }
            if (empty($response->isLogged)) {
                $result['authentication_required'] = true;
                $result['account'] = $user;
                $result['site'] = $site;
                $result['msg'] = $password === null
                    ? 'Access to the site has expired or was revoked. Enter this account password to renew it.'
                    : 'Login was not accepted. Check the password or sign in through the site.';
                return $result;
            }
            if (empty($response->canUpload) || empty($response->user) || strcasecmp($response->user, $user) !== 0
                || empty($response->pass) || !is_string($response->pass)) {
                $result['msg'] = 'The site did not authorize uploads for this account.';
                return $result;
            }
            // Reload before saving so renewal cannot overwrite concurrent account edits.
            if (!$this->load($this->getId()) || !$this->isSameAccount($account)) {
                return $result;
            }
            // A typed password replaces whatever is stored now; a stored one only replaces itself.
            $expectedPass = $password === null ? $account->getPass() : $this->getPass();
            if ($this->getPass() !== $response->pass && !$this->replacePass($expectedPass, $response->pass, $password !== null)) {
                // A valid credential can be unchanged, or another request may have renewed this same account.
                if (!$this->load($this->getId()) || !$this->isSameAccount($account)) {
                    return $result;
                }
                $renewedElsewhere = $password === null && $this->getPass() !== '' && $this->getPass() !== $expectedPass;
                if (!$renewedElsewhere && $this->getPass() !== self::normalizePass($response->pass)) {
                    return $result;
                }
            }
            return ['error' => false, 'msg' => 'Access renewed.'];
        }

        /**
         * Store a renewed password with one conditional UPDATE, which is atomic on any storage engine.
         * A job only replaces the password it used. An interactive login authenticates on its own, so
         * it replaces whatever password this same account has now.
         * Values are compared as read on this connection, and the UPDATE repeats the hexadecimal form
         * made by the database, so neither depends on the connection charset or the column collation.
         * @return bool true only when this request changed the stored password
         */
        public function replacePass(
            #[\SensitiveParameter]
            $expectedPass,
            #[\SensitiveParameter]
            $newPass,
            $userLogin = false
        ) {
            global $global;
            $id = (int) $this->getId();
            if (!$id || !is_string($expectedPass) || !is_string($newPass) || $newPass === '') {
                return false;
            }
            $newPass = self::normalizePass($newPass);
            $table = static::getTableName();
            $original = "CONCAT(HEX(user), ':', HEX(siteURL)" . ($userLogin ? '' : ", ':', HEX(pass)") . ')';
            try {
                $result = $global['mysqli']->query("SELECT user, siteURL, pass, {$original} AS original FROM {$table} WHERE id = {$id}");
                $row = $result ? $result->fetch_assoc() : null;
                if (!$row || $row['user'] !== $this->user || $row['siteURL'] !== $this->siteURL
                    || (!$userLogin && $row['pass'] !== $expectedPass) || $row['pass'] === $newPass) {
                    return false;
                }
                $stmt = $global['mysqli']->prepare("UPDATE {$table} SET pass = ?, modified = now() WHERE id = ? AND {$original} = ?");
                if (!$stmt || !$stmt->bind_param('sis', $newPass, $id, $row['original']) || !$stmt->execute()
                    || $stmt->affected_rows !== 1) {
                    return false;
                }
            } catch (\mysqli_sql_exception $e) {
                _error_log("Streamer::replacePass could not update streamers_id={$id}: (" . $e->getCode() . ")");
                return false;
            }
            $this->pass = $newPass;
            return true;
        }

        public function save()
        {
            if (!isset($this->priority)) {
                $this->priority = 6;
            }
            $id = parent::save();
            // Ensure every streamer site is registered on search.avideo.com.
            // verify() uses a 1 hour cache, so repeated saves won't spam the HTTP endpoint.
            if (!empty($this->getSiteURL())) {
                $this->verify();
            }
            return $id;
        }

        function verify()
        {
            $timeout = 5;
            ini_set('default_socket_timeout', $timeout);
            $url = $this->getSiteURL();
            $cacheFile = _sys_get_temp_dir() . "/" . md5($url) . "_verify.log";
            $lifetime = 3600; //1 hour
            _error_log("Verification Start {$url}");
            $verifyURL = "";
            if (!file_exists($cacheFile) || (time() > (filemtime($cacheFile) + $lifetime))) {
                _error_log("Verification Creating the Cache {$url}");
                $verifyURL = "https://search.avideo.com/verify.php?url=" . urlencode($url);
                $result = url_get_contents($verifyURL, '', 5);
                $bytes = file_put_contents($cacheFile, $result);
                $json = json_decode($result);
                if (empty($json)) {
                    _error_log("Verification: error on get result: {$result}");
                    if (!unlink($cacheFile)) {
                        _error_log("Verification: could not delete the file: {$cacheFile}");
                    }
                    return false;
                }
            } else {
                _error_log("Verification GetFrom Cache {$url}");
                $result = url_get_contents($cacheFile);
                $json = json_decode($result);
                if (empty($json)) {
                    _error_log("Verification: error on get cached result: {$cacheFile} {$result}");
                    if (unlink($cacheFile)) {
                        _error_log("Verification: try again: {$cacheFile} {$result}");
                        return $this->verify();
                    } else {
                        _error_log("Verification: could not delete the file: {$cacheFile} {$result}");
                        return false;
                    }
                }
            }
            _error_log("Verification Response ($verifyURL): {$result}");
            return $json;
        }

        /**
         * The first entry of "Allowed Streamers", or an empty string when the list is empty or that
         * entry is not a http(s) address.
         */
        static function getFirstAllowedURL()
        {
            $config = new Configuration();
            $urls = trim((string) $config->getAllowedStreamersURL());
            $url = trim(preg_split('/\r\n|\r|\n/', $urls)[0]);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $url)) {
                return '';
            }
            return addLastSlash($url);
        }

        /**
         * A sign-in link alone requires a forced site or an explicit "Allowed Streamers" entry.
         */
        static function isSignInLinkTrusted($siteURL)
        {
            global $global;
            if (!is_string($siteURL) || trim($siteURL) === '') {
                return false;
            }
            $siteURL = addLastSlash(trim($siteURL));
            if (!empty($global['forceStreamerSiteURL'])) {
                return $siteURL === addLastSlash(trim($global['forceStreamerSiteURL']));
            }
            // Automatic submission requires an explicit entry. The normal login check also
            // permits local development sites that the operator did not list.
            return static::isURLAllowed($siteURL, true);
        }

        /**
         * An open Encoder may also recognize its own site's upload button. The browser's
         * Origin must match both applications, including the scheme and effective port.
         */
        static function isSameOriginSignInPost($siteURL)
        {
            global $global;
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SERVER['HTTP_ORIGIN'])) {
                return false;
            }
            foreach (['webSiteRootURL', 'user', 'pass'] as $field) {
                if (!is_string($_POST[$field] ?? null) || $_POST[$field] === '' || $_POST[$field] !== ($_REQUEST[$field] ?? null)) {
                    return false;
                }
            }
            $origin = strtolower($_SERVER['HTTP_ORIGIN']);
            foreach ([$global['webSiteRootURL'], $siteURL] as $url) {
                $parts = parse_url($url);
                $scheme = strtolower($parts['scheme'] ?? '');
                if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])
                    || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
                    return false;
                }
                $defaultPort = $scheme === 'https' ? 443 : 80;
                $port = isset($parts['port']) && $parts['port'] !== $defaultPort ? ':' . $parts['port'] : '';
                if ($origin !== $scheme . '://' . strtolower($parts['host']) . $port) {
                    return false;
                }
            }
            return true;
        }

        /**
         * Whether a streamers row has this site address.
         */
        static function isRegisteredURL($siteURL)
        {
            global $global;
            if (empty($siteURL) || empty($global['mysqli'])) {
                return false;
            }

            $sql = "SELECT id FROM " . static::getTableName() . " WHERE lower(siteURL) = lower(?) LIMIT 1";
            $stmt = $global['mysqli']->prepare($sql);
            if (empty($stmt)) {
                return false;
            }

            $stmt->bind_param('s', $siteURL);
            $stmt->execute();
            $stmt->store_result();
            $hasRow = $stmt->num_rows > 0;
            $stmt->close();

            return $hasRow;
        }

        /**
         * Whether an allowed and registered site confirms that this is its own API plugin secret.
         * Only a positive answer is cached, in one file per site, for API_SECRET_CACHE_SECONDS.
         */
        static function isSiteAPISecretValid($siteURL, #[\SensitiveParameter] $APISecret)
        {
            global $global;
            if (!is_string($siteURL) || !is_string($APISecret)) {
                return false;
            }
            $siteURL = addLastSlash($siteURL);
            // A site with a blank secret would confirm a blank one
            $APISecret = trim($APISecret);
            if ($APISecret === '' || Login::getSiteIdentity($siteURL) === ''
                || !static::isURLAllowed($siteURL) || !static::isRegisteredURL($siteURL)) {
                return false;
            }

            $hash = hash('sha256', $siteURL . "\n" . $APISecret);
            $cacheFile = sys_get_temp_dir() . '/encoder_api_secret_ok_' . md5($global['systemRootPath'] . $siteURL);
            if (is_file($cacheFile) && time() - filemtime($cacheFile) < self::API_SECRET_CACHE_SECONDS
                && hash_equals($hash, (string) @file_get_contents($cacheFile))) {
                return true;
            }

            $url = $siteURL . 'plugin/API/get.json.php';
            if (empty(getExternalHttpUrlForShell($url, 'Streamer::isSiteAPISecretValid'))) {
                return false;
            }
            $verifyTLS = empty($global['disableSSLVerification']);
            // Short timeouts: the page of the Streamer is waiting for this answer. cURL never follows a redirect.
            $request = new Streamer('');
            $options = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query(['APIName' => 'isAPISecretValid', 'APISecret' => $APISecret]),
                CURLOPT_USERAGENT => getSelfUserAgent(),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => $verifyTLS,
                CURLOPT_SSL_VERIFYHOST => $verifyTLS ? 2 : 0,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ];
            list($body, $status, $redirectURL) = $request->executeSiteRequest($url, $options);
            // A site registered with http can send every request to https (the login follows that too).
            // Repeat it once, only on that same address (some proxies answer with the default port, "https://host:443/").
            // The text of the redirect is only compared, never requested.
            $httpsURL = preg_replace('/^http:/i', 'https:', $url);
            // An explicit default HTTP port upgrades to the default HTTPS port, not HTTPS on port 80.
            if ($httpsURL !== $url && parse_url($url, PHP_URL_PORT) === 80) {
                $httpsURL = 'https://' . parse_url($url, PHP_URL_HOST) . parse_url($url, PHP_URL_PATH);
            }
            if ($status >= 300 && $status < 400 && $httpsURL !== $url && preg_match('/^https:/i', (string) $redirectURL)
                && Login::getSiteIdentity($redirectURL) === Login::getSiteIdentity($httpsURL)) {
                list($body, $status) = $request->executeSiteRequest($httpsURL, $options);
            }
            $answer = $status === 200 ? json_decode(remove_utf8_bom((string) $body)) : null;
            // A generic success response does not confirm the secret. Check the isAPISecretValid contract.
            if (!is_object($answer) || ($answer->error ?? null) !== false || ($answer->message ?? null) !== 'APISecret is valid') {
                _error_log('Streamer::isSiteAPISecretValid not confirmed by ' . Login::getSiteIdentity($siteURL) . ' status=' . (int) $status);
                return false;
            }
            if (@file_put_contents($cacheFile, $hash, LOCK_EX) !== false) {
                @chmod($cacheFile, 0600);
            }
            return true;
        }

        static function isURLAllowed($siteURL, $explicitOnly = false)
        {
            if (substr($siteURL, -1) !== '/') {
                $siteURL .= "/";
            }
            $config = new Configuration();
            $urls = $config->getAllowedStreamersURL();
            if (empty($urls) || ($explicitOnly && trim($urls) === '')) {
                return !$explicitOnly;
            }
            $allowed = preg_split('/\r\n|\r|\n/', $urls);
            if (!$explicitOnly) {
                $allowed[] = "http://localhost/AVideo/";
                $allowed[] = "http://127.0.0.1/AVideo/";
                $allowed[] = "https://localhost/AVideo/";
                $allowed[] = "https://127.0.0.1/AVideo/";
            }

            $return = false;

            $siteURL = str_replace('https://', '', $siteURL);
            $siteURL = str_replace('http://', '', $siteURL);

            if (empty($allowed)) {
                $return = true;
            } else {
                foreach ($allowed as $value) {
                    if (empty($value)) {
                        continue;
                    }
                    $value = trim($value);
                    if (substr($value, -1) !== '/') {
                        $value .= "/";
                    }

                    $value = str_replace('https://', '', $value);
                    $value = str_replace('http://', '', $value);
                    //var_dump($siteURL,$value);
                    _error_log("//$siteURL == //$value");
                    if ($siteURL == $value) {
                        $return = true;
                        break;
                    }
                }
            }
            return $return;
        }

        function getId()
        {
            return $this->id;
        }

        function getSiteURL()
        {
            global $global;
            if (!empty($global['forceStreamerSiteURL'])) {
                return trim($global['forceStreamerSiteURL']);
            }
            return trim($this->siteURL);
        }

        function getUser()
        {
            return $this->user;
        }

        function getPass()
        {
            return $this->pass;
        }

        function getCreated()
        {
            return $this->created;
        }

        function getModified()
        {
            return $this->modified;
        }

        function setId($id)
        {
            $this->id = $id;
        }

        function setSiteURL($siteURL)
        {
            if (!empty($siteURL) && substr($siteURL, -1) !== '/') {
                $siteURL .= "/";
            }
            $this->siteURL = $siteURL;
        }

        function setUser($user)
        {
            $this->user = $user;
        }

        function setPass(#[\SensitiveParameter] $pass)
        {
            $this->pass = self::normalizePass($pass);
        }

        private static function normalizePass(#[\SensitiveParameter] $pass)
        {
            $config = new Configuration();
            return substr($pass, 0, version_compare($config->getVersion(), '4.0') < 0 ? 45 : 255);
        }

        function setCreated($created)
        {
            $this->created = $created;
        }

        function setModified($modified)
        {
            $this->modified = $modified;
        }

        function getPriority()
        {
            return $this->priority;
        }

        function setPriority($priority)
        {
            $this->priority = $priority;
        }

        function getIsAdmin()
        {
            return $this->isAdmin;
        }

        function setIsAdmin($isAdmin)
        {
            $this->isAdmin = $isAdmin;
        }

        function getJson()
        {
            return $this->json;
        }

        function setJson($json)
        {
            if (!is_string($json)) {
                $json = json_encode($json);
            }
            $this->json = $json;
        }

        static function revalidateToken($streamers_id, $provider)
        {
            $response = array(
                'error' => true,
                'msg' => '',
                'provider' =>  $provider,
            );

            if (empty($provider)) {
                $response['msg'] = "Provider is empty";
                return $response;
            }

            $s = new Streamer($streamers_id);
            $jsonString = $s->getJson();
            if (empty($jsonString)) {
                $response['msg'] = "There is no token for this streamers_id = $streamers_id [$provider] ".json_encode(debug_backtrace());
                return $response;
            } else {
                $json = json_decode($jsonString, true);
            }
            $response['json'] = $json;
            if (empty($json[$provider]['json']["restream.ypt.me"])) {
                $response['msg'] = "No restream token found for provider '$provider' on streamers_id = $streamers_id";
                return $response;
            }
            if(empty($json[$provider]['json']["restream.ypt.me"]['access_token'])){
                $response['accessToken'] = $json[$provider]['json']["restream.ypt.me"]['accessToken'] ?? null;
            }else{
                $response['accessToken'] = $json[$provider]['json']["restream.ypt.me"]['access_token'];
            }

            if (empty($response['accessToken'])) {
                _error_log('revalidateToken: access_token is empty for streamers_id=' . (int) $streamers_id);
                $response['msg'] = "revalidateToken($streamers_id, $provider) access_token is empty ";
                return $response;
            }
            /*
            $response['expires_at'] = $json[$provider]['json']["restream.ypt.me"]["expires"]["expires_at"];
            if (time() <= $response['expires_at']) {
                $response['msg'] = "Not expired yet";
                return $response;
            }
            */

            $access_token = base64_encode(json_encode($response['accessToken']));

            $url = Streamer::RESTREAMER_URL . 'refresh.json.php';
            $url = addQueryStringParameter($url, 'access_token', $access_token);
            $response['url'] = addQueryStringParameter($url, 'provider', $response['provider']);
            //var_dump($pub['publisher_social_medias_id'], $response['error']provider, $url);exit;

            $response['resp'] = url_get_contents($response['url']);
            if (empty($response['resp'])) {
                $response['msg'] = "revalidateToken($streamers_id, $provider) response is empty";
                return $response;
            }

            $response['respJson'] = json_decode($response['resp'], true);

            $response['error'] = empty($response['respJson']) || $response['respJson']['error'];
            $response['msg'] = empty($response['respJson']) ? 'Empty response' : $response['respJson']['msg'];
            $response['saved'] = false;
            if(empty($response['error'] ) && !empty($response['respJson']['new_access_token'])){
                $json[$provider]['json']["restream.ypt.me"]['accessToken'] = $response['respJson']['new_access_token'];
                $json[$provider]['json']["restream.ypt.me"]['expires'] = $response['respJson']['expires'];

                $response['accessToken'] = $response['respJson']['new_access_token'];
                $response['expires'] = $response['respJson']['expires'];

                $s->setJson($json);
                $response['saved'] = $s->save();
            }

            return $response;
        }

        static function getAccessToken($streamers_id, $provider){
            $json = self::revalidateToken($streamers_id, $provider);
            //var_dump($json);exit;
            if(empty($json['accessToken']["access_token"])){
                _error_log('getAccessToken: no access token for streamers_id=' . (int) $streamers_id);
                return false;
            }
            return $json['accessToken']["access_token"];
        }
    }
}
