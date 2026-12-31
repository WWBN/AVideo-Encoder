<?php
$disableSSLVerification = !empty($global['disableSSLVerification']);
stream_context_set_default([
    'ssl' => [
        'verify_peer' => !$disableSSLVerification,
        'verify_peer_name' => !$disableSSLVerification,
        'allow_self_signed' => $disableSSLVerification,
    ],
]);

function local_get_contents($path)
{
    if (function_exists('fopen')) {
        $myfile = fopen($path, "r") or die("Unable to open file!");
        $text = fread($myfile, filesize($path));
        fclose($myfile);
        return $text;
    }
    return @file_get_contents($path);
}

function get_ffmpeg($ignoreGPU = false)
{
    global $global;
    $complement = '';
    $complement = ' -user_agent "' . getSelfUserAgent("FFMPEG") . '" ';
    //return 'ffmpeg -headers "User-Agent: '.getSelfUserAgent("FFMPEG").'" ';
    if (!empty($global['ffmpeg'])) {
        $ffmpeg = $global['ffmpeg'];
    } else {
        $ffmpeg = 'ffmpeg  ';
        if (empty($ignoreGPU) && !empty($global['ffmpegGPU'])) {
            $ffmpeg .= ' --enable-nvenc ';
        }
        if (!empty($global['ffmpeg'])) {
            $ffmpeg = "{$global['ffmpeg']}{$ffmpeg}";
        }
    }
    return $ffmpeg . $complement;
}

function getFFmpegScaleToForceOriginalAspectRatio($width, $height)
{
    return "scale={$width}:{$height}:force_original_aspect_ratio=decrease,pad={$width}:{$height}:-1:-1:color=black";
}

function replaceFFMPEG($cmd)
{
    $cmd = removeUserAgentIfNotURL($cmd);
    // has to be twice because of the double slashes
    // '\'' is an apostrophe written by escapeshellarg(): removing its slash would end the argument
    $cmd = preg_replace("/'\\\\''(*SKIP)(*FAIL)|\\\\'/", "'", $cmd);
    $cmd = preg_replace("/'\\\\''(*SKIP)(*FAIL)|\\\\'/", "'", $cmd);
    if (preg_match('/-user_agent/', $cmd)) {
        return $cmd;
    }
    // get_ffmpeg() adds the HTTP user agent again. Normalize after replacement too:
    // the non-pcntl execution path calls this helper immediately before exec().
    return removeUserAgentIfNotURL(preg_replace('/^ffmpeg/i', get_ffmpeg(), $cmd));
}

function removeUserAgentIfNotURL($cmd)
{
    if (!preg_match('/ -i +["\']?https?:/', $cmd)) {
        $cmd = preg_replace('/-user_agent "[^"]+"/', '', $cmd);
    }
    return $cmd;
}

function get_ffprobe()
{
    global $global;
    //return 'ffmpeg -user_agent "'.getSelfUserAgent("FFMPEG").'" ';
    //return 'ffmpeg -headers "User-Agent: '.getSelfUserAgent("FFMPEG").'" ';
    $ffmpeg = 'ffprobe  ';
    if (!empty($global['ffmpeg'])) {
        // dirname() on a whole command can drop the wrapper or the closing quote.
        // Replace just the executable, preserving PATH lookup and quoted directories.
        $command = preg_replace('~(^|[\s/\\\\\'"])ffmpeg(\.exe)?([\'"]?)$~i', '$1ffprobe$2$3', trim($global['ffmpeg']), 1, $matched);
        if ($matched) {
            return $command . '  ';
        }
        $dir = dirname($global['ffmpeg']);

        $ffmpeg = "{$dir}/{$ffmpeg}";
    }
    return $ffmpeg;
}

function getSelfUserAgent($complement = "")
{
    global $global;
    $agent = 'AVideoEncoder ';
    $agent .= parse_url($global['webSiteRootURL'], PHP_URL_HOST);
    $agent .= " {$complement}";
    return $agent;
}

function url_get_contents($Url, $ctx = "", $timeout = 0, $failOnHttpError = false)
{
    global $global;
    $disableSSLVerification = !empty($global['disableSSLVerification']);
    $agent = getSelfUserAgent();
    if (empty($ctx)) {
        $opts = array(
            'http' => array('header' => "User-Agent: {$agent}\r\n"),
            "ssl" => array(
                "verify_peer" => !$disableSSLVerification,
                "verify_peer_name" => !$disableSSLVerification,
                "allow_self_signed" => $disableSSLVerification
            )
        );
        if (!empty($timeout)) {
            ini_set('default_socket_timeout', $timeout);
            $opts['http']['timeout'] = $timeout;
        }
        $context = stream_context_create($opts);
    } else {
        $context = $ctx;
    }

    // some times the path has special chars
    if (!filter_var($Url, FILTER_VALIDATE_URL)) {
        if (!file_exists($Url)) {
            $Url = utf8_decode($Url);
        }
    } else {
        $safeURL = getExternalHttpUrlForShell($Url, 'url_get_contents');
        if (empty($safeURL)) {
            return "";
        }
        $Url = $safeURL;
    }

    if (ini_get('allow_url_fopen')) {
        try {
            $tmp = @file_get_contents($Url, false, $context);
            if ($tmp != false) {
                return remove_utf8_bom($tmp);
            }
        } catch (ErrorException $e) {
            try {
                fetch_http_file_contents($Url);
            } catch (ErrorException $e) {
                error_log("Error on get Content");
            }
        }
    } elseif (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_USERAGENT, $agent);
        curl_setopt($ch, CURLOPT_URL, $Url);
        if ($failOnHttpError) {
            curl_setopt($ch, CURLOPT_FAILONERROR, true);
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $disableSSLVerification ? 0 : 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $disableSSLVerification ? 0 : 1);
        $output = curl_exec($ch);
        curl_close($ch);
        return remove_utf8_bom($output);
    }
    $content = @file_get_contents($Url, false, $context);
    if (empty($content)) {
        return "";
    }
    return remove_utf8_bom($content);
}

function fetch_http_file_contents($url)
{
    $hostname = parse_url($url, PHP_URL_HOST);

    if ($hostname == false) {
        return false;
    }

    $host_has_ipv6 = false;
    $host_has_ipv4 = false;
    $file_response = false;
    $dns_records = @dns_get_record($hostname, DNS_AAAA + DNS_A);
    if (!empty($dns_records) && is_array($dns_records)) {
        foreach ($dns_records as $dns_record) {
            if (isset($dns_record['type'])) {
                switch ($dns_record['type']) {
                    case 'AAAA':
                        $host_has_ipv6 = true;
                        break;
                    case 'A':
                        $host_has_ipv4 = true;
                        break;
                }
            }
        }
    }
    if ($host_has_ipv6 === true) {
        $file_response = file_get_intbound_contents($url, '[0]:0');
    }
    if ($host_has_ipv4 === true && $file_response == false) {
        $file_response = file_get_intbound_contents($url, '0:0');
    }
    return $file_response;
}

function file_get_intbound_contents($url, $bindto_addr_family)
{
    $stream_context = stream_context_create([
        'socket' => ['bindto' => $bindto_addr_family],
        'http' => ['timeout' => 20, 'method' => 'GET']
    ]);

    return file_get_contents($url, false, $stream_context);
}

function file_upload_max_size() {
    // Retrieve the values from php.ini
    $uploadMaxFileSize = ini_get('upload_max_filesize');
    $postMaxSize = ini_get('post_max_size');

    // Convert both values to bytes
    $uploadMaxFileSizeBytes = convertToBytes($uploadMaxFileSize);
    $postMaxSizeBytes = convertToBytes($postMaxSize);

    // Return the smaller of the two values
    return min($uploadMaxFileSizeBytes, $postMaxSizeBytes);
}

function convertToBytes($value) {
    $unit = strtoupper(substr($value, -1));
    $bytes = (int)$value;

    switch ($unit) {
        case 'G':
            $bytes *= 1024 ** 3;
            break;
        case 'M':
            $bytes *= 1024 ** 2;
            break;
        case 'K':
            $bytes *= 1024;
            break;
    }

    return $bytes;
}

function parse_size($size)
{
    $unit = preg_replace('/[^bkmgtpezy]/i', '', $size); // Remove the non-unit characters from the size.
    $size = preg_replace('/[^0-9\.]/', '', $size); // Remove the non-numeric characters from the size.
    if ($unit) {
        // Find the position of the unit in the ordered string which is the power of magnitude to multiply a kilobyte by.
        return round($size * pow(1024, stripos('bkmgtpezy', $unit[0])));
    } else {
        return round($size);
    }
}

function humanFileSize($size, $unit = "")
{
    if ((!$unit && $size >= 1 << 30) || $unit == "GB") {
        return number_format($size / (1 << 30), 2) . "GB";
    }
    if ((!$unit && $size >= 1 << 20) || $unit == "MB") {
        return number_format($size / (1 << 20), 2) . "MB";
    }
    if ((!$unit && $size >= 1 << 10) || $unit == "KB") {
        return number_format($size / (1 << 10), 2) . "KB";
    }
    return number_format($size) . " bytes";
}

function get_max_file_size()
{
    return humanFileSize(file_upload_max_size());
}

function humanTiming($time)
{
    $time = time() - $time; // to get the time since that moment
    $time = ($time < 1) ? 1 : $time;
    $tokens = array(
        31536000 => __('year'),
        2592000 => __('month'),
        604800 => __('week'),
        86400 => __('day'),
        3600 => __('hour'),
        60 => __('minute'),
        1 => __('second')
    );

    foreach ($tokens as $unit => $text) {
        if ($time < $unit) {
            continue;
        }
        $numberOfUnits = floor($time / $unit);
        return $numberOfUnits . ' ' . $text . (($numberOfUnits > 1) ? 's' : '');
    }
}

function checkVideosDir()
{
    $dir = "../videos";
    if (file_exists($dir)) {
        if (is_writable($dir)) {
            return true;
        } else {
            return false;
        }
    } else {
        return mkdir($dir);
    }
}

function isApache()
{
    return (strpos($_SERVER['SERVER_SOFTWARE'], 'Apache') !== false);
}

function isPHP($version = "'7.0.0'")
{
    return (version_compare(PHP_VERSION, $version) >= 0);
}

function modRewriteEnabled()
{
    if (!function_exists('apache_get_modules')) {
        ob_start();
        phpinfo(INFO_MODULES);
        $contents = ob_get_contents();
        ob_end_clean();
        return (strpos($contents, 'mod_rewrite') !== false);
    }
    return in_array('mod_rewrite', apache_get_modules());
}

function isFFMPEG()
{
    return trim(shell_exec('which ffmpeg'));
}

function isYoutubeDL()
{
    return trim(shell_exec('which youtube-dl'));
}

function isExifToo()
{
    return trim(shell_exec('which exiftool'));
}

function getPathToApplication()
{
    return str_replace("install/index.php", "", $_SERVER["SCRIPT_FILENAME"]);
}

function getURLToApplication()
{
    $url = (isset($_SERVER['HTTPS']) ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
    $url = explode("install/index.php", $url);
    $url = $url[0];
    return $url;
}

//max_execution_time = 7200
function check_max_execution_time()
{
    $max_size = ini_get('max_execution_time');
    $recommended_size = 7200;
    return !($recommended_size > $max_size);
}

//post_max_size = 100M
function check_post_max_size()
{
    $max_size = parse_size(ini_get('post_max_size'));
    $recommended_size = parse_size('100M');
    return !($recommended_size > $max_size);
}

//upload_max_filesize = 100M
function check_upload_max_filesize()
{
    $max_size = parse_size(ini_get('upload_max_filesize'));
    $recommended_size = parse_size('100M');
    return !($recommended_size > $max_size);
}

//memory_limit = 100M
function check_memory_limit()
{
    $max_size = parse_size(ini_get('memory_limit'));
    $recommended_size = parse_size('512M');
    return !($recommended_size > $max_size);
}

function check_mysqlnd()
{
    return function_exists('mysqli_fetch_all');
}

function base64DataToImage($imgBase64)
{
    $img = $imgBase64;
    $img = str_replace('data:image/png;base64,', '', $img);
    $img = str_replace(' ', '+', $img);
    return base64_decode($img);
}

function getRemoteAddrFromServerArray($server)
{
    if (empty($server['REMOTE_ADDR'])) {
        return '';
    }

    $remoteAddr = trim($server['REMOTE_ADDR']);
    if (!filter_var($remoteAddr, FILTER_VALIDATE_IP)) {
        return '';
    }

    return $remoteAddr;
}

function isPrivateOrLoopbackIP($ip)
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function getForwardedClientIpFromServerArray($server)
{
    $ipv6 = '';
    $headers = [
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
    ];

    foreach ($headers as $header) {
        if (empty($server[$header])) {
            continue;
        }

        $ips = explode(',', $server[$header]);
        foreach ($ips as $ipCandidate) {
            $ipCandidate = trim($ipCandidate);
            if (filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ipCandidate;
            }
            if (empty($ipv6) && filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $ipv6 = $ipCandidate;
            }
        }
    }

    return $ipv6;
}

function getRealIpAddr()
{
    $remoteAddr = getRemoteAddrFromServerArray($_SERVER);
    if (empty($remoteAddr)) {
        return '127.0.0.1';
    }

    if (isPrivateOrLoopbackIP($remoteAddr)) {
        $forwardedIp = getForwardedClientIpFromServerArray($_SERVER);
        if (!empty($forwardedIp)) {
            return $forwardedIp;
        }
    }

    return $remoteAddr;
}

function cleanString($text)
{
    $utf8 = array(
        '/[áàâãªäą]/u' => 'a',
        '/[ÁÀÂÃÄĄ]/u' => 'A',
        '/[ÍÌÎÏ]/u' => 'I',
        '/[íìîï]/u' => 'i',
        '/[éèêëę]/u' => 'e',
        '/[ÉÈÊËĘ]/u' => 'E',
        '/[óòôõºö]/u' => 'o',
        '/[ÓÒÔÕÖ]/u' => 'O',
        '/[úùûü]/u' => 'u',
        '/[ÚÙÛÜ]/u' => 'U',
        '/[çć]/' => 'c',
        '/[ÇĆ]/' => 'C',
        '/[ñń]/' => 'n',
        '/[ÑŃ]/' => 'N',
        '/[żź]/' => 'z',
        '/[ŻŹ]/' => 'Z',
        '/ś/' => 's',
        '/Ś/' => 'S',
        '/ł/' => 'l',
        '/Ł/' => 'L',
        '/–/' => '-', // UTF-8 hyphen to "normal" hyphen
        '/[’‘‹›‚]/u' => ' ', // Literally a single quote
        '/[“”«»„]/u' => ' ', // Double quote
        '/ /' => ' ', // nonbreaking space (equiv. to 0x160)
    );
    return preg_replace(array_keys($utf8), array_values($utf8), $text);
}

/**
 * @brief return true if running in CLI, false otherwise
 * if is set $_GET['ignoreCommandLineInterface'] will return false
 * @return boolean
 */
function isCommandLineInterface()
{
    return (empty($_GET['ignoreCommandLineInterface']) && php_sapi_name() === 'cli');
}

/**
 * @brief show status message as text (CLI) or JSON-encoded array (web)
 *
 * @param array $statusarray associative array with type/message pairs
 * @return string
 */
function status($statusarray)
{
    if (isCommandLineInterface()) {
        foreach ($statusarray as $status => $message) {
            echo $status . ":" . $message . "\n";
        }
    } else {
        echo json_encode(array_map(
            function ($text) {
                return nl2br($text);
            },
            $statusarray
        ));
    }
}

/**
 * @brief show status message and die
 *
 * @param array $statusarray associative array with type/message pairs
 */
function croak($statusarray)
{
    status($statusarray);
    die;
}

function parseDurationToSeconds($str)
{
    $durationParts = explode(":", $str);
    if (empty($durationParts[1])) {
        return 0;
    }
    $minutes = (intval($durationParts[0]) * 60) + intval($durationParts[1]);
    return intval($durationParts[2]) + ($minutes * 60);
}

function secondsToVideoTime($seconds)
{
    if (!is_numeric($seconds)) {
        return $seconds;
    }
    $seconds = round($seconds);
    $hours = floor($seconds / 3600);
    $mins = floor($seconds / 60 % 60);
    $secs = floor($seconds % 60);
    return sprintf('%02d:%02d:%02d', $hours, $mins, $secs);
}

function parseSecondsToDuration($seconds)
{
    return secondsToVideoTime($seconds);
}

function decideFromPlugin()
{
    $advancedCustom = getAdvancedCustomizedObjectData();
    if (!empty($advancedCustom->showOnlyEncoderAutomaticResolutions)) {
        return array("mp4" => 7, "webm" => 8);
    }
    if (
        empty($advancedCustom->doNotShowEncoderResolutionLow) && empty($advancedCustom->doNotShowEncoderResolutionSD) && empty($advancedCustom->doNotShowEncoderResolutionHD)
    ) {
        return array("mp4" => 80, "webm" => 87);
    }
    if (
        empty($advancedCustom->doNotShowEncoderResolutionLow) && empty($advancedCustom->doNotShowEncoderResolutionSD)
    ) {
        return array("mp4" => 77, "webm" => 84);
    }
    if (
        empty($advancedCustom->doNotShowEncoderResolutionLow) && empty($advancedCustom->doNotShowEncoderResolutionHD)
    ) {
        return array("mp4" => 79, "webm" => 86);
    }
    if (
        empty($advancedCustom->doNotShowEncoderResolutionSD) && empty($advancedCustom->doNotShowEncoderResolutionHD)
    ) {
        return array("mp4" => 78, "webm" => 85);
    }
    if (empty($advancedCustom->doNotShowEncoderResolutionLow)) {
        return array("mp4" => 74, "webm" => 81);
    }
    if (empty($advancedCustom->doNotShowEncoderResolutionSD)) {
        return array("mp4" => 75, "webm" => 82);
    }
    if (empty($advancedCustom->doNotShowEncoderResolutionHD)) {
        return array("mp4" => 76, "webm" => 83);
    }
    return array("mp4" => 80, "webm" => 87);
}

/**
 * Return the formats table column order
 * @return int
 */
function decideFormatOrder()
{
    global $global;
    if (!empty($_GET['webm']) && empty($_REQUEST['webm'])) {
        $_REQUEST['webm'] = $_GET['webm'];
    }
    error_log("decideFormatOrder: " . jsonEncodeForLog($_REQUEST));
    if (!empty($_REQUEST['inputAutoHLS']) && strtolower($_REQUEST['inputAutoHLS']) !== "false") {
        error_log("decideFormatOrder: auto HLS");
        $_SESSION['format'] = 'inputAutoHLS';
        return (6);
    } elseif (!empty($_REQUEST['inputAutoMP4']) && strtolower($_REQUEST['inputAutoMP4']) !== "false") {
        error_log("decideFormatOrder: auto MP4");
        $_SESSION['format'] = 'inputAutoMP4';
        return (7);
    } elseif (empty($global['disableWebM']) && !empty($_REQUEST['inputAutoWebm']) && strtolower($_REQUEST['inputAutoWebm']) !== "false") {
        error_log("decideFormatOrder: auto WebM");
        $_SESSION['format'] = 'inputAutoWebm';
        return (8);
    } elseif (!empty($_REQUEST['inputAutoAudio']) && strtolower($_REQUEST['inputAutoAudio']) !== "false") {
        error_log("decideFormatOrder: auto Audio");
        $_SESSION['format'] = 'inputAutoAudio';
        return (60);
    } elseif (!empty($_REQUEST['inputHLS']) && strtolower($_REQUEST['inputHLS']) !== "false") {
        error_log("decideFormatOrder: Multi bitrate HLS encrypted");
        return (9);
    } elseif (empty($_REQUEST['webm']) || $_REQUEST['webm'] === 'false') {
        // mp4 only
        if (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false' &&
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false' &&
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) { // all resolutions
            error_log("decideFormatOrder: MP4 All");
            return (80);
        } elseif (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false' &&
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) {
            error_log("decideFormatOrder: MP4 Low - HD");
            return (79);
        } elseif (
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false' &&
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) {
            error_log("decideFormatOrder: MP4 SD - HD");
            return (78);
        } elseif (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false' &&
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false'
        ) {
            error_log("decideFormatOrder: MP4 Low SD");
            return (77);
        } elseif (
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) {
            error_log("decideFormatOrder: MP4 HD");
            return (76);
        } elseif (
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false'
        ) {
            error_log("decideFormatOrder: MP4 SD");
            return (75);
        } elseif (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false'
        ) {
            error_log("decideFormatOrder: MP4 LOW");
            return (74);
        } else {
            $decide = decideFromPlugin();
            return $decide['mp4'];
        }
    } else {
        // mp4 and webm
        if (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false' &&
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false' &&
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) { // all resolutions
            return (87);
        } elseif (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false' &&
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) {
            return (86);
        } elseif (
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false' &&
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) {
            return (85);
        } elseif (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false' &&
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false'
        ) {
            return (84);
        } elseif (
            !empty($_REQUEST['inputHD']) && $_REQUEST['inputHD'] !== 'false'
        ) {
            return (83);
        } elseif (
            !empty($_REQUEST['inputSD']) && $_REQUEST['inputSD'] !== 'false'
        ) {
            return (82);
        } elseif (
            !empty($_REQUEST['inputLow']) && $_REQUEST['inputLow'] !== 'false'
        ) {
            return (81);
        } else {
            $decide = decideFromPlugin();
            return $decide['webm'];
        }
    }
    return 1;
}

function getUpdatesFiles()
{
    global $config, $global;
    $files1 = scandir($global['systemRootPath'] . "update");
    $updateFiles = [];
    foreach ($files1 as $value) {
        preg_match("/updateDb.v([0-9.]*).sql/", $value, $match);
        if (!empty($match)) {
            if ($config->currentVersionLowerThen($match[1])) {
                $updateFiles[] = array('filename' => $match[0], 'version' => $match[1]);
            }
        }
    }
    return $updateFiles;
}

// SECURITY REVIEW (2026-11-28, GHSA-9332-hqxq-j35j): CGNAT/Azure/TEST-NET ranges not added; redirects bypass an initial-host check, see getExternalHttpUrlForShell().
function ip_is_private($ip)
{
    if (strpos((string) $ip, ':') !== false) {
        // IPv4-mapped (::ffff:0:0/96), NAT64 (64:ff9b::/96) and 6to4 (2002::/16) addresses reach
        // the embedded IPv4 address, so check that one too.
        $packed = @inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16) {
            if (strncmp($packed, str_repeat("\0", 10) . "\xff\xff", 12) === 0 || strncmp($packed, "\x00\x64\xff\x9b" . str_repeat("\0", 8), 12) === 0) {
                return ip_is_private(inet_ntop(substr($packed, 12, 4)));
            }
            if (strncmp($packed, "\x20\x02", 2) === 0 && ip_is_private(inet_ntop(substr($packed, 2, 4)))) {
                return true;
            }
        }
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    $pri_addrs = array(
        '0.0.0.0|0.255.255.255', // "this network"; connecting to 0.0.0.0 reaches the local host
        '10.0.0.0|10.255.255.255', // single class A network
        '172.16.0.0|172.31.255.255', // 16 contiguous class B network
        '192.168.0.0|192.168.255.255', // 256 contiguous class C network
        '169.254.0.0|169.254.255.255', // Link-local address also referred to as Automatic Private IP Addressing
        '127.0.0.0|127.255.255.255', // localhost
        '224.0.0.0|255.255.255.255' // multicast, reserved and broadcast
    );

    $long_ip = ip2long($ip);
    if ($long_ip != -1) {

        foreach ($pri_addrs as $pri_addr) {
            list($start, $end) = explode('|', $pri_addr);

            // IF IS PRIVATE
            if ($long_ip >= ip2long($start) && $long_ip <= ip2long($end)) {
                return true;
            }
        }
    }

    return false;
}

function getExternalHttpUrlForShell($url, $context = 'remote URL')
{
    global $global;
    $url = trim((string) $url);
    if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $url)) {
        error_log("{$context}: invalid URL rejected");
        return false;
    }

    // SECURITY REVIEW (2026-11-28, GHSA-9332-hqxq-j35j): the anonymous base64Url endpoints (getImage,
    // getImageMP4, getSpiritsFromVideo) accept private/loopback/metadata URLs while this flag is
    // on (the default). CONFIRMED but NOT fixed: the Streamer calls them server-to-server without credentials
    // or job, with its own private hosts (live server m3u8, Docker/LAN video URLs), so a block breaks live and
    // video thumbnails, and one Encoder cannot know each Streamer's hosts. Adding ranges to ip_is_private()
    // alone does not close it: ffmpeg/yt-dlp follow redirects and HLS entries from a public URL. The impact is
    // a reachability oracle and frames of internal HTTP media; ffmpeg does not decode plain-text responses.
    // Closing it needs per-Streamer/job egress scoping (see isQueueDownloadLinkAllowed()).
    if (!empty($global['allowPrivateNetworkURLs'])) {
        return $url;
    }

    $parts = parse_url($url);
    $host = isset($parts['host']) ? strtolower(trim($parts['host'], '[]')) : '';
    if (empty($host) || preg_match('/^(localhost|.*\.local)$/i', $host)) {
        error_log("{$context}: local hostname rejected ({$host})");
        return false;
    }

    // Check if this hostname is in the whitelist of trusted private network domains
    $trustedPrivateDomains = !empty($global['trustedPrivateDomains']) ? $global['trustedPrivateDomains'] : array();
    if (!is_array($trustedPrivateDomains)) {
        $trustedPrivateDomains = array_map('trim', explode(',', $trustedPrivateDomains));
    }
    if (in_array($host, $trustedPrivateDomains)) {
        error_log("{$context}: hostname allowed by whitelist ({$host})");
        return $url;
    }

    $ips = array();
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            $ips = array_merge($ips, $ipv4);
        }
        $ipv6 = @dns_get_record($host, DNS_AAAA);
        if (is_array($ipv6)) {
            foreach ($ipv6 as $record) {
                if (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
    }

    $ips = array_values(array_unique(array_filter($ips)));
    if (empty($ips)) {
        error_log("{$context}: hostname resolution failed ({$host})");
        return false;
    }

    foreach ($ips as $ip) {
        if (ip_is_private($ip)) {
            error_log("{$context}: private or reserved IP rejected ({$host} => {$ip})");
            return false;
        }
    }

    return $url;
}

/**
 * Host and port of a URL for isQueueSourceURLAllowed(); 80 and 443 count as the same port, so an
 * http -> https redirect of the same site keeps matching. Returns false without a host.
 */
function getQueueSourceURLOrigin($url)
{
    $parts = parse_url(trim((string) $url));
    if (empty($parts['host'])) {
        return false;
    }
    $port = isset($parts['port']) ? (int) $parts['port'] : (strtolower($parts['scheme'] ?? '') === 'https' ? 443 : 80);
    return strtolower(trim($parts['host'], '[]')) . ':' . (in_array($port, [80, 443], true) ? 'web' : $port);
}

/**
 * GHSA-96v7-pc9h-f4w7: may Encoder::downloadFile() fetch $url for a job of the Streamer at $streamerURL?
 * The fetched body is saved in videos/, which is served publicly, so this is a full-read request.
 * getExternalHttpUrlForShell() applies the configured network policy. allowPrivateNetworkURLs (on by
 * default) exists so the Encoder can reach a Streamer on a private network: a private, loopback or
 * unresolvable address is then accepted only on that Streamer's own host and port, where Video::queue()
 * sends its originals from. Explicit trustedPrivateDomains exceptions in the existing helper still apply.
 */
function isQueueSourceURLAllowed($url, $streamerURL)
{
    global $global;
    if (empty(getExternalHttpUrlForShell($url, 'queue source'))) {
        return false;
    }
    if (empty($global['allowPrivateNetworkURLs'])) {
        return true;
    }
    $allowPrivateNetworkURLs = $global['allowPrivateNetworkURLs'];
    $global['allowPrivateNetworkURLs'] = false;
    try {
        $isPublic = !empty(getExternalHttpUrlForShell($url, 'queue source public check'));
    } finally {
        $global['allowPrivateNetworkURLs'] = $allowPrivateNetworkURLs;
    }
    if ($isPublic) {
        return true;
    }
    $origin = getQueueSourceURLOrigin($url);
    return $origin !== false && $origin === getQueueSourceURLOrigin($streamerURL);
}

/**
 * GHSA-96v7-pc9h-f4w7: validates the fileURI of a new job posted to view/queue.php without a
 * videoDownloadedLink, and returns the value to store, or false. Encoder::downloadFile() copies it into
 * videos/ (served publicly), so:
 * - an http(s) URL must pass isQueueSourceURLAllowed(). A URL of this Encoder is refused: downloadFile()
 *   moves such a file out of videos/, and only view/upload.php creates those jobs, without this endpoint;
 * - anything else is a Bulk Encode path: the user must be allowed to bulk encode, and the file must have
 *   an extension of $global['allowed'] (as view/listFiles.json.php lists them) and be outside this
 *   Encoder's videos/ directory, which holds configuration.php and other Streamers' job files.
 */
function getQueueSourceFileURI($fileURI, $streamerURL, $canBulkEncode)
{
    global $global;
    $fileURI = trim((string) $fileURI);
    if ($fileURI === '' || strpos($fileURI, "\0") !== false) {
        return false;
    }
    if (preg_match('/^https?:\/\//i', $fileURI)) {
        if (!empty($global['webSiteRootURL']) && strpos($fileURI, $global['webSiteRootURL']) !== false) {
            error_log('queue source: this Encoder URL rejected');
            return false;
        }
        return isQueueSourceURLAllowed($fileURI, $streamerURL) ? $fileURI : false;
    }
    if (!$canBulkEncode) {
        error_log('queue source: local path rejected, the user cannot bulk encode');
        return false;
    }
    $allowed = !empty($global['allowed']) ? array_map('strtolower', (array) $global['allowed']) : [];
    $realPath = realpath($fileURI);
    if ($realPath === false || !is_file($realPath) || !in_array(strtolower(pathinfo($fileURI, PATHINFO_EXTENSION)), $allowed, true)) {
        error_log('queue source: local path rejected, not a readable media file');
        return false;
    }
    $videosDir = realpath($global['systemRootPath'] . 'videos');
    if ($videosDir !== false) {
        $videosDir = rtrim($videosDir, '\\/') . DIRECTORY_SEPARATOR;
        $insideVideos = DIRECTORY_SEPARATOR === '\\' ? stripos($realPath, $videosDir) === 0 : strpos($realPath, $videosDir) === 0;
        if ($insideVideos) {
            error_log('queue source: local path inside the Encoder videos directory rejected');
            return false;
        }
    }
    return $fileURI;
}

/**
 * GHSA-96v7-pc9h-f4w7: a videoDownloadedLink must be a remote address. Encoder::downloadFile() gives it to
 * FTPDownloader or yt-dlp, and getYoutubeDl() moves a local path.
 */
function isQueueDownloadLinkAllowed($link)
{
    if (!is_string($link)) {
        return false;
    }
    $link = trim((string) $link);
    return $link !== '' && strpos($link, "\0") === false && preg_match('/^(https?|ftps?):\/\/[^\/]/i', $link) === 1;
}

// Check the initial destination before metadata lookup and again when a worker picks up
// the job. Extractor redirects and subrequests still need network-level egress controls.
function isEncoderImportAllowed($link, $streamerURL)
{
    if (!isQueueDownloadLinkAllowed($link)) {
        return false;
    }
    $parts = parse_url(trim($link));
    if (empty($parts['host']) || str_contains($link, '\\') || preg_match('/[\x00-\x1f]/', $link)) {
        return false;
    }
    // Keep credentials and signed query strings out of validation logs. Only the
    // destination is needed here. FTP has no same-Streamer HTTP port exception.
    $ftp = isFTPURL(trim($link));
    $origin = ($ftp ? 'https' : strtolower($parts['scheme'])) . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $origin .= ':' . $parts['port'];
    }
    if (!$ftp && preg_match('/\.(?:png|jpe?g|gif|webp|svg)$/i', rawurldecode($parts['path'] ?? ''))) {
        return false;
    }
    return isQueueSourceURLAllowed($origin . '/', $ftp ? '' : $streamerURL);
}

/**
 * Resolve Location headers against the response URL, including relative paths and query-only targets.
 */
function getRedirectLocations($url, $headers)
{
    $locations = [];
    foreach ((array) $headers as $header) {
        if (!is_string($header) || !preg_match('/^Location:\s*(.+)$/i', trim($header), $matches)) {
            continue;
        }
        $location = trim($matches[1]);
        $parts = parse_url($url);
        if (strpos($location, '//') === 0) {
            $location = ($parts['scheme'] ?? 'http') . ':' . $location;
        }
        if (!preg_match('/^[a-z][a-z0-9+.-]*:/i', $location) && preg_match('~^https?://[^/?#]+~i', $url, $authority)) {
            $path = $parts['path'] ?? '/';
            if ($location[0] === '?') {
                $location = $authority[0] . $path . $location;
            } elseif ($location[0] === '#') {
                $location = $authority[0] . $path . (isset($parts['query']) ? '?' . $parts['query'] : '') . $location;
            } else {
                $location = $authority[0] . ($location[0] === '/' ? '' : substr($path, 0, strrpos($path, '/') + 1)) . $location;
            }
        }
        $locations[] = $location;
    }
    return $locations;
}

/**
 * GHSA-96v7-pc9h-f4w7: downloads a remote job source into $destinationFile (under videos/, served
 * publicly) only when the URL and every redirect target pass isQueueSourceURLAllowed() for the job's
 * Streamer. Preserve the default stream options, but follow redirects ourselves so a refused target
 * is never contacted. Only the final response body is written to the destination.
 */
function downloadQueueSourceURL($url, $destinationFile, $streamerURL)
{
    $options = stream_context_get_options(stream_context_get_default());
    $followRedirects = !isset($options['http']['follow_location']) || !empty($options['http']['follow_location']);
    $maxRequests = max(1, (int) ($options['http']['max_redirects'] ?? 20));
    $options['http']['follow_location'] = 0;
    $context = stream_context_create($options);
    for ($request = 0; $request < $maxRequests; ++$request) {
        if (!isQueueSourceURLAllowed($url, $streamerURL)) {
            error_log('downloadQueueSourceURL: source or redirect target refused');
            return false;
        }
        $input = @fopen($url, 'rb', false, $context);
        if ($input === false) {
            return false;
        }
        $meta = stream_get_meta_data($input);
        $headers = $meta['wrapper_data'] ?? [];
        $status = 0;
        foreach ($headers as $header) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $header, $matches)) {
                $status = (int) $matches[1];
            }
        }
        $locations = getRedirectLocations($url, $headers);
        if ($followRedirects && in_array($status, [300, 301, 302, 303, 307, 308], true) && !empty($locations)) {
            fclose($input);
            $url = end($locations);
            continue;
        }
        $output = @fopen($destinationFile, 'wb');
        if ($output === false) {
            fclose($input);
            return false;
        }
        $copied = stream_copy_to_stream($input, $output);
        fclose($input);
        fclose($output);
        return $copied !== false;
    }
    error_log('downloadQueueSourceURL: redirect limit reached');
    return false;
}

/**
 * Strict decoder for the base64Url request parameter. Accepts the standard and the URL-safe
 * alphabet (a '+' sent unencoded in a query string arrives as a space), with or without padding,
 * up to $maxLength characters, and only a result made of printable ASCII without spaces, which is
 * all a URL may contain. Returns false otherwise. The URL must still pass
 * getExternalHttpUrlForShell().
 */
function decodeBase64UrlParameter($value, $maxLength = 8192)
{
    if (!is_string($value) || $value === '' || strlen($value) > $maxLength) {
        return false;
    }
    $value = strtr($value, ' -_', '++/');
    if (!preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $value)) {
        return false;
    }
    $value = rtrim($value, '=');
    if (strlen($value) % 4 === 1) {
        return false;
    }
    $decoded = base64_decode(str_pad($value, (int) (ceil(strlen($value) / 4) * 4), '='), true);
    if ($decoded === false || !preg_match('/^[\x21-\x7E]+$/', $decoded)) {
        return false;
    }
    return $decoded;
}

/**
 * Locally reproduce the streamer's password transform.
 * Computed here instead of calling objects/encryptPass.json.php remotely: that
 * endpoint has no pre-shared secret to offer for a streamer the encoder has
 * never talked to before, so any remote token scheme is forgeable. A single
 * encoder can therefore serve any number of different streamers with no
 * network round trip and no shared secret to manage.
 * @param String $password
 * @param String $streamerURL unused, kept for call-site compatibility
 * @return String
 */
function encryptPassword($password, $streamerURL)
{
    return md5(hash('whirlpool', sha1($password)));
}

function zipDirectory($destinationFile)
{
    //increase max execution time
    set_time_limit(3600);

    // Get real path for our folder
    $rootPath = realpath($destinationFile);
    if (empty($rootPath)) {
        error_log("zipDirectory: error on destination file: $destinationFile");
    }
    $zipPath = rtrim($destinationFile, "/") . ".zip";
    // Initialize archive object
    $zip = new ZipArchive();
    if (!is_object($zip)) {
        $zip = new \ZipArchive;
    }
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        throw new Exception("Cannot open <$zipPath>\n");
    }
    // Create recursive directory iterator
    /** @var SplFileInfo[] $files */
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootPath),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    $countFiles = 0;
    $countFilesAdded = 0;
    foreach ($files as $name => $file) {
        $countFiles++;
        $filePath = $file->getRealPath();
        // Ensure the file is readable
        if (!$file->isDir() && is_readable($filePath)) {
            $relativePath = substr($filePath, strlen($rootPath) + 1);

            // Attempt to add the file to the archive
            if (!$zip->addFile($filePath, $relativePath)) {
                error_log("Failed to add file: $filePath");
                // Optionally, check if the file was indeed added (for debugging)
                if ($zip->locateName($relativePath) === false) {
                    error_log("File not found in archive after add attempt: $relativePath");
                }
            } else {
                $countFilesAdded++;
            }
        } else {
            //error_log("Skipping directory or unreadable file: $filePath");
        }
    }

    error_log("zipDirectory($destinationFile) added {$countFilesAdded} files of a total={$countFiles}");

    // Zip archive will be created only after closing object
    $zip->close();
    return $zipPath;
}

function directorysize($dir)
{

    $command = "du -sb {$dir}";
    exec($command . " 2>&1", $output, $return_val);
    if ($return_val !== 0) {
        $size = 0;
        foreach (glob(rtrim($dir, '/') . '/*', GLOB_NOSORT) as $each) {
            $size += is_file($each) ? filesize($each) : directorysize($each);
        }
        return $size;
    } else {
        if (!empty($output[0])) {
            preg_match("/^([0-9]+).*/", $output[0], $matches);
        }
        if (!empty($matches[1])) {
            return intval($matches[1]);
        }

        return 0;
    }
}

/**
 * Get the directory size
 * @param  string $directory
 * @return integer
 */
function dirSize($directory)
{
    $size = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
        $size += $file->getSize();
    }
    return $size;
}

function make_path($path)
{
    $created = false;
    // A trailing "/" also means a directory; on Windows DIRECTORY_SEPARATOR is "\" (no change on Linux).
    $lastChar = substr($path, -1);
    if ($lastChar !== '/' && $lastChar !== DIRECTORY_SEPARATOR) {
        $path = pathinfo($path, PATHINFO_DIRNAME);
    }
    if (!is_dir($path)) {
        $created = mkdir($path, 0777, true);
    } else {
        $created = true;
    }
    return $created;
}

/**
 * Overwrite all advanced custom configurations with the $global configuration
 * @global type $global
 * @param type $advancedCustom
 */
function fixAdvancedCustom(&$advancedCustom)
{
    global $global;
    foreach ($global as $key => $value) {
        if (isset($advancedCustom->$key)) {
            $advancedCustom->$key = $value;
        }
    }
}

function json_error()
{
    switch (json_last_error()) {
        case JSON_ERROR_NONE:
            return ' - No errors';
            break;
        case JSON_ERROR_DEPTH:
            return ' - Maximum stack depth exceeded';
            break;
        case JSON_ERROR_STATE_MISMATCH:
            return ' - Underflow or the modes mismatch';
            break;
        case JSON_ERROR_CTRL_CHAR:
            return ' - Unexpected control character found';
            break;
        case JSON_ERROR_SYNTAX:
            return ' - Syntax error, malformed JSON';
            break;
        case JSON_ERROR_UTF8:
            return ' - Malformed UTF-8 characters, possibly incorrectly encoded';
            break;
        default:
            return ' - Unknown error';
            break;
    }
}

function rrmdir($dir)
{
    if (is_dir($dir)) {
        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object != "." && $object != "..") {
                if (is_dir($dir . "/" . $object)) {
                    rrmdir($dir . "/" . $object);
                } else {
                    unlink($dir . "/" . $object);
                }
            }
        }
        @rmdir($dir);
    }
}

function xss_esc($text)
{
    if (empty($text)) {
        return "";
    }
    $result = @htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    if (empty($result)) {
        $result = str_replace(array('"', "'", "\\"), array("", "", ""), strip_tags($text));
    }
    return $result;
}

function xss_esc_back($text)
{
    $text = htmlspecialchars_decode($text, ENT_QUOTES);
    $text = str_replace(array('&amp;', '&#039;', "#039;"), array(" ", "`", "`"), $text);
    return $text;
}

function remove_utf8_bom($text)
{
    if (empty($text)) {
        return "";
    }
    if (strlen($text) > 1000000) {
        return $text;
    }
    $bom = pack('H*', 'EFBBBF');
    $text = preg_replace("/^$bom/", '', $text);
    return $text;
}

function getSessionMD5()
{
    global $global;
    return md5($global['webSiteRootURL'] . $global['systemRootPath']);
}

function getSessionId()
{
    global $global;
    $obj = new stdClass();
    $obj->md5 = getSessionMD5();
    $obj->uniqueId = uniqid();
    return base64_encode(json_encode($obj));
}

function validateSessionId($PHPSESSID)
{
    $json = base64_decode($PHPSESSID);
    $obj = json_decode($json);
    if (is_object($obj) && $obj->md5 == getSessionMD5()) {
        return true;
    }
    return false;
}

function recreateSessionIdIfNotValid()
{
    $PHPSESSID = session_id();
    if (!validateSessionId($PHPSESSID)) {
        session_id(getSessionId());
    }
}

function _session_id($PHPSESSID)
{
    if (validateSessionId($PHPSESSID)) {
        session_id($PHPSESSID);
    } else {
        recreateSessionIdIfNotValid();
    }
}

function _session_start(array $options = array())
{
    global $global;
    try {
        if (session_status() == PHP_SESSION_NONE) {
            $md5 = getSessionMD5();
            if (!empty($_REQUEST['PHPSESSID'])) {
                //_session_id($_REQUEST['PHPSESSID']);
                session_id($_REQUEST['PHPSESSID']);
            } else {
                $_GET['PHPSESSID'] = "";
            }
            //recreateSessionIdIfNotValid();
            session_name("encoder{$md5}");
            return session_start($options);
        }
    } catch (Exception $exc) {
        // The trace arguments can have a password
        error_log("_session_start: " . $exc->getMessage() . ' ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        return false;
    }
}

function getFileInfo($file)
{
    if (empty($file) || !file_exists($file)) {
        return false;
    }
    $obj = new stdClass();
    if (is_dir($file)) {
        $obj->extension = "HLS";
        $obj->resolution = "Adaptive";
        $obj->size = directorysize($file);
    } else {
        $path_parts = pathinfo($file);
        $obj->extension = $path_parts['extension'];
        if ($obj->extension === "zip") {
            $obj->extension = "HLS";
            $obj->resolution = "Compressed";
        } else {
            preg_match("/([^_]{0,4})\.{$obj->extension}$/", $path_parts['basename'], $matches);
            $obj->resolution = @$matches[1];
        }
        $obj->size = filesize($file);
    }
    $obj->humansize = humanFileSize($obj->size);
    $obj->text = strtoupper($obj->extension) . " {$obj->resolution}: {$obj->humansize}";

    return $obj;
}

function getPHPSessionIDURL()
{
    if (!empty($_GET['PHPSESSID'])) {
        $p = $_GET['PHPSESSID'];
    } else {
        $p = session_id();
    }
    // Printed in the JavaScript addresses of view/index.php
    return 'PHPSESSID=' . urlencode($p);
}

/**
 * Per-session token for the admin settings requests (saveConfig, isAdmin). Sent by view/index.php
 * as csrfToken; a request from another site cannot read it.
 */
function getEncoderAdminCSRFToken()
{
    _session_start();
    if (empty($_SESSION['encoderAdminCSRFToken']) || !is_string($_SESSION['encoderAdminCSRFToken'])) {
        $_SESSION['encoderAdminCSRFToken'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['encoderAdminCSRFToken'];
}

function isEncoderAdminCSRFTokenValid()
{
    $token = isset($_POST['csrfToken']) && is_string($_POST['csrfToken']) ? $_POST['csrfToken'] : '';
    return $token !== '' && !empty($_SESSION['encoderAdminCSRFToken']) && is_string($_SESSION['encoderAdminCSRFToken'])
        && hash_equals($_SESSION['encoderAdminCSRFToken'], $token);
}

function isSameDomain($url1, $url2)
{
    if (empty($url1) || empty($url2)) {
        return false;
    }
    $d1 = get_domain($url1);
    $d2 = get_domain($url2);
    // fail closed: an unparsed host must never compare equal to another unparsed host
    if (empty($d1) || empty($d2)) {
        return false;
    }
    return $d1 === $d2;
}

function get_domain($url)
{
    $pieces = parse_url($url);
    $domain = isset($pieces['host']) ? $pieces['host'] : '';
    if (empty($domain)) {
        return false;
    }
    // Exact host match; the previous regex collapsed sibling subdomains to
    // the same value and rejected long gTLDs, both of which let watermark.php's
    // domain allow-list be bypassed.
    return strtolower($domain);
}

function isPIDRunning($pid)
{
    if ($pid < 1) {
        return false;
    }
    return file_exists("/proc/$pid");
}

function execAsync($command)
{
    global $global;
    // If windows, else
    $log = strpos($command, 'run.php') === false;
    $isRunCommand = strpos($command, 'run.php') !== false;

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        if ($isRunCommand) {
            error_log('execAsync run.php command: ' . redactPasswordsForLog($command));
        } else {
            error_log(redactPasswordsForLog($command));
        }
        $pid = exec($command, $output, $retval);
        if ($isRunCommand) {
            error_log('execAsync run.php result: retval=' . $retval . ' output=' . jsonEncodeForLog($output));
        } else {
            error_log('execAsync: ' . jsonEncodeForLog($output) . ' ' . $retval);
        }
    } else {
        $newCmd = "nohup " . $command . " > /dev/null 2>&1 & echo $!;";
        if ($log) {
            error_log('execAsync start: ' . redactPasswordsForLog($newCmd));
        } elseif ($isRunCommand) {
            error_log('execAsync run.php start: ' . redactPasswordsForLog($newCmd));
        }
        $pid = shell_exec($newCmd);
        if ($log) {
            error_log('execAsync end  : ' . $pid);
        } elseif ($isRunCommand) {
            error_log('execAsync run.php end: ' . $pid);
        }
    }
    return trim($pid);
}

function execArgvPrepare(array $argv)
{
    $argv = array_values($argv);
    if (empty($argv)) {
        return false;
    }
    foreach ($argv as $index => $arg) {
        if (!is_scalar($arg) || strpos((string) $arg, "\0") !== false) {
            error_log('execArgv: invalid argument rejected');
            return false;
        }
        $argv[$index] = (string) $arg;
    }
    return $argv[0] === '' ? false : $argv;
}

/**
 * Runs a program from an argument list and waits for it. proc_open() with an array starts the
 * program directly, so no argument is parsed by a shell. Returns the exit code (-1 when it could
 * not start); stdout lines go to $output like exec().
 */
function execArgv(array $argv, &$output = null)
{
    $output = array();
    $argv = execArgvPrepare($argv);
    if ($argv === false) {
        return -1;
    }
    $process = proc_open($argv, array(1 => array('pipe', 'w')), $pipes);
    if (!is_resource($process)) {
        return -1;
    }
    $stdout = rtrim((string) stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    if ($stdout !== '') {
        $output = array_map('rtrim', preg_split('/\r?\n/', $stdout));
    }
    return proc_close($process);
}

/**
 * Starts a program from an argument list in the background, like execAsync(), and returns its
 * PID. The fixed /bin/sh script only detaches the process: the arguments reach it as "$@" and
 * are never parsed as shell code. On Windows it runs synchronously, as execAsync() does there.
 */
function execArgvAsync(array $argv)
{
    $argv = execArgvPrepare($argv);
    if ($argv === false) {
        return '';
    }
    if (isWindows()) {
        execArgv($argv);
        return '';
    }
    $launcher = array_merge(array('/bin/sh', '-c', 'nohup "$@" < /dev/null > /dev/null 2>&1 & echo $!', 'sh'), $argv);
    $process = proc_open($launcher, array(1 => array('pipe', 'w')), $pipes);
    if (!is_resource($process)) {
        return '';
    }
    $pid = trim((string) stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    proc_close($process);
    return $pid;
}

// An argument list as one escaped string, only for log messages.
function argvToLogString(array $argv)
{
    return implode(' ', array_map('escapeshellarg', array_map('redactPasswordsForLog', array_map('strval', $argv))));
}

// Splits a trusted configured command such as: nice -n 10 "/opt/ffmpeg tools/ffmpeg"
function splitCommandArgv($command)
{
    preg_match_all('/(?:[^\s\'"\x00]+|"[^"]*"|\'[^\']*\')+/', $command, $tokens);
    return array_map(function ($token) {
        return preg_replace_callback('/"([^"]*)"|\'([^\']*)\'/', function ($quoted) {
            return $quoted[0][0] === '"' ? $quoted[1] : $quoted[2];
        }, $token);
    }, $tokens[0]);
}

// get_ffprobe() as an argument list, keeping a wrapper configured in $global['ffmpeg'].
function getFFprobeArgv()
{
    $ffprobe = trim(get_ffprobe());
    return is_file($ffprobe) || is_file("{$ffprobe}.exe") ? array($ffprobe) : splitCommandArgv($ffprobe);
}

/**
 * get_ffmpeg() as an argument list. $global['ffmpeg'] is trusted server configuration (the
 * command to run); quoted path segments are preserved without invoking a shell. The user agent is
 * only added for a URL input, as removeUserAgentIfNotURL() does for command strings.
 */
function getFFmpegArgv($inputIsURL = true, $ignoreGPU = false)
{
    global $global;
    if (!empty($global['ffmpeg'])) {
        $ffmpeg = trim($global['ffmpeg']);
        if (is_file($ffmpeg)) {
            $argv = array($ffmpeg);
        } else {
            $argv = splitCommandArgv($ffmpeg);
        }
    } else {
        $argv = array('ffmpeg');
        if (empty($ignoreGPU) && !empty($global['ffmpegGPU'])) {
            $argv[] = '--enable-nvenc';
        }
    }
    if ($inputIsURL) {
        $argv[] = '-user_agent';
        $argv[] = getSelfUserAgent("FFMPEG");
    }
    return $argv;
}

/**
 * Input options for a remote URL read by FFmpeg: only HTTP(S) and what HLS over HTTP(S) needs,
 * so a playlist, a segment or a redirect cannot switch to file:, data:, concat:, subfile: or any
 * other protocol. Hosts reached by redirects or playlist entries are not checked here.
 */
function getFFmpegRemoteInputArgv()
{
    return array('-protocol_whitelist', 'http,https,tcp,tls,crypto,httpproxy');
}


function execRun()
{
    global $global;
    $php = getPHP() . " -f";
    $cmd = "{$php} {$global['systemRootPath']}view/run.php";
    error_log('execRun: dispatching command=' . $cmd);
    $result = execAsync($cmd);
    error_log('execRun: dispatch result=' . jsonEncodeForLog($result));
    return $result;
}

function getPHP()
{
    global $global;
    if (!empty($global['php'])) {
        $php = $global['php'];
        if (file_exists($php)) {
            return $php;
        }
    }
    $php = PHP_BINDIR . "/php";
    if (file_exists($php)) {
        return $php;
    }
    return "php";
}

/**
 * Cuts UTF-8 text to at most $maxBytes bytes without splitting a character.
 * The queue runs on the CLI PHP from getPHP(), which can be another PHP version than the web
 * server's and may lack mbstring; a missing mb_* function there killed every Encoder::run().
 */
function encoderCutUtf8($text, $maxBytes)
{
    $text = (string) $text;
    $maxBytes = max(0, (int) $maxBytes);
    if (strlen($text) <= $maxBytes) {
        return $text;
    }
    if (function_exists('mb_strcut')) {
        return mb_strcut($text, 0, $maxBytes, 'UTF-8');
    }
    $cut = substr($text, 0, $maxBytes);
    $len = strlen($cut);
    // Drop a trailing multibyte sequence that lost its last bytes.
    for ($i = $len - 1; $i >= 0 && $i >= $len - 4; $i--) {
        $byte = ord($cut[$i]);
        if ($byte < 0x80) {
            break;
        }
        if ($byte >= 0xC0) {
            $need = $byte >= 0xF0 ? 4 : ($byte >= 0xE0 ? 3 : 2);
            if ($len - $i < $need) {
                $cut = substr($cut, 0, $i);
            }
            break;
        }
    }
    return $cut;
}

/**
 * First $maxChars characters of UTF-8 text, also without mbstring (see encoderCutUtf8()).
 */
function encoderSubstrUtf8($text, $maxChars)
{
    $text = (string) $text;
    $maxChars = max(0, (int) $maxChars);
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $maxChars, 'UTF-8');
    }
    if ($maxChars <= 65535 && preg_match('/^.{0,' . $maxChars . '}/su', $text, $matches)) {
        return $matches[0];
    }
    // Invalid UTF-8: a byte cut is never longer than the requested character count.
    return encoderCutUtf8($text, $maxChars);
}

//function __($msg) {
//    return $msg;
//}
function __($msg, $allowHTML = false)
{
    global $t;
    if (empty($t[$msg])) {
        if ($allowHTML) {
            return $msg;
        }
        return str_replace(array("'", '"', "<", '>'), array('&apos;', '&quot;', '&lt;', '&gt;'), $msg);
    } else {
        if ($allowHTML) {
            return $t[$msg];
        }
        return str_replace(array("'", '"', "<", '>'), array('&apos;', '&quot;', '&lt;', '&gt;'), $t[$msg]);
    }
}

function getAdvancedCustomizedObjectData($streamersId = false)
{
    // A worker may process several sites while the browser stays logged in to just one.
    // Only false means the browser: a deleted job has a null streamers_id.
    if ($streamersId === false) {
        global $advancedCustom;
    } else {
        static $jobSettings = [];
        try {
            $streamer = new Streamer((int) $streamersId);
        } catch (mysqli_sql_exception $e) {
            _error_log('Could not load settings for streamers_id=' . (int) $streamersId);
            return null;
        }
        if (!$streamer->getId() || !$streamer->getSiteURL()) {
            return null;
        }
        $site = addLastSlash($streamer->getSiteURL());
        $advancedCustom = &$jobSettings[$site];
    }
    if (empty($advancedCustom)) {
        $site = $site ?? Login::getStreamerURL();
        // A proxy can return a JSON object even on an HTTP error. Never cache it for later jobs.
        $json_file = url_get_contents($site . "plugin/CustomizeAdvanced/advancedCustom.json.php", '', 0, $streamersId !== false);
        // convert the string to a json object
        $advancedCustom = json_decode($json_file);
        // Leave the job cache empty so the next lookup can retry after a temporary error.
        if ($streamersId !== false && (!is_object($advancedCustom) || !empty($advancedCustom->error))) {
            $advancedCustom = null;
            return null;
        }
        fixAdvancedCustom($advancedCustom);
    }
    return $advancedCustom;
}

function hasLastSlash($word)
{
    return substr($word, -1) === '/';
}

function addLastSlash($word)
{
    return $word . (hasLastSlash($word) ? "" : "/");
}

function isURL200($url)
{
    global $_isURL200;

    //error_log("isURL200 checking URL {$url}");
    $headers = @get_headers($url);
    if (!is_array($headers)) {
        $headers = array($headers);
    }

    $result = false;
    foreach ($headers as $value) {
        if (
            strpos($value, '200') ||
            strpos($value, '302') ||
            strpos($value, '304')
        ) {
            $result = true;
        }
    }

    return $result;
}

function isWindows()
{
    return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
}

function getCSSAnimation($type = 'animate__flipInX', $loaderSequenceName = 'default', $delay = 0.1)
{
    global $_getCSSAnimationClassDelay;
    getCSSAnimationClassAndStyleAddWait($delay, $loaderSequenceName);
    return ['class' => 'animate__animated ' . $type, 'style' => "-webkit-animation-delay: {$_getCSSAnimationClassDelay[$loaderSequenceName]}s; animation-delay: {$_getCSSAnimationClassDelay[$loaderSequenceName]}s;"];
}

function getCSSAnimationClassAndStyleAddWait($delay, $loaderSequenceName = 'default')
{
    global $_getCSSAnimationClassDelay;
    if (!isset($_getCSSAnimationClassDelay)) {
        $_getCSSAnimationClassDelay = [];
    }
    if (empty($_getCSSAnimationClassDelay[$loaderSequenceName])) {
        $_getCSSAnimationClassDelay[$loaderSequenceName] = 0;
    }
    $_getCSSAnimationClassDelay[$loaderSequenceName] += $delay;
}

function getCSSAnimationClassAndStyle($type = 'animate__flipInX', $loaderSequenceName = 'default', $delay = 0.1)
{
    $array = getCSSAnimation($type, $loaderSequenceName, $delay);
    return "{$array['class']}\" style=\"{$array['style']}";
}

function addPrefixIntoQuery($query, $tablesPrefix)
{
    if (!empty($tablesPrefix)) {
        $search = array(
            'IF NOT EXISTS `',
            'INSERT INTO `',
            'UPDATE `',
            'ALTER TABLE `',
            'RENAME TABLE `',
            'REFERENCES `',
        );

        foreach ($search as $value) {
            $query = str_replace($value, $value . $tablesPrefix, $query, $count);
            if (empty($count)) {
                $cleanValue = str_replace('`', '', $value);

                $query = str_replace($cleanValue, $cleanValue . $tablesPrefix, $query);
            }
        }

        $query = str_replace("ON UPDATE {$tablesPrefix}CASCADE", 'ON UPDATE CASCADE', $query);
    }

    return $query;
}

function isURLaVODVideo($url)
{
    $parts = explode('?', $url);
    if (preg_match('/m3u8?$/i', $parts[0])) {
        $content = @file_get_contents($url);
        if (empty($content)) {
            return false; // Can't determine if the video is VOD or live, as the content is empty
        }

        // If the main playlist has an ENDLIST tag, it's a VOD
        if (
            preg_match('/#EXT-X-ENDLIST/i', $content) ||
            preg_match('/#EXT-X-PLAYLIST-TYPE:\s*VOD/i', $content) ||
            preg_match('/URI=".+enc_[0-9a-z]+.key/i', $content)
        ) {
            return true; // VOD content
        }

        // Check for variant playlist URL in the main playlist
        $pattern = '/#EXT-X-STREAM-INF:.*BANDWIDTH=\d+.*\n(.+index\.m3u8)/i';
        if (preg_match_all($pattern, $content, $matches)) {
            $resURL = $matches[1][0];
            if (!empty($resURL)) {
                $urlComponents = parse_url($url);
                $pathComponents = explode('/', $urlComponents['path']);
                array_pop($pathComponents); // Remove the last path component (the main playlist file)
                $pathComponents[] = $resURL; // Append the resolution-specific playlist file
                $urlComponents['path'] = implode('/', $pathComponents);

                $newURL = $urlComponents['scheme'] . '://' . $urlComponents['host'] . $urlComponents['path'];
                return isURLaVODVideo($newURL);
            }
        }
        return false; // The provided URL is not a valid m3u8 file or the video is live
    }
    return true;
}

function _utf8_encode($string)
{
    global $global;

    if (empty($global['doNotUTF8Encode'])) {
        return utf8_encode($string);
    }
    return $string;
}

function _rename($originalFile, $newName)
{
    if (!empty($originalFile) && !empty($newName)) {
        // Attempt to rename the file
        if (@rename($originalFile, $newName)) {
            return true;
        } else {
            // Rename failed, try to copy and delete
            if (copy($originalFile, $newName) && @unlink($originalFile)) {
                return true;
            }
        }
    }

    return false;
}

function _sys_get_temp_dir()
{
    global $global, $_sys_get_temp_dir;
    if (isset($_sys_get_temp_dir)) {
        return $_sys_get_temp_dir;
    }
    $dir = sys_get_temp_dir();
    $tmpfname = tempnam($dir, 'test');
    if (!file_put_contents($tmpfname, time())) {
        $dir = "{$global['systemRootPath']}videos/tmp/";
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
    }
    unlink($tmpfname);
    $_sys_get_temp_dir = $dir;
    return $dir;
}

function _get_temp_file($prefix = '')
{
    return tempnam(_sys_get_temp_dir(), $prefix);
}

function convertDates()
{
    if (empty($_REQUEST['timezone'])) {
        return false;
    }
    $timezone = $_REQUEST['timezone'];

    unset($_REQUEST['timezone']);

    if (!empty($_GET['releaseDate'])) {
        $_GET['releaseDate'] = convertToServerDate($_GET['releaseDate'], $timezone);
    }
    if (!empty($_REQUEST['releaseDate'])) {
        $_REQUEST['releaseDate'] = convertToServerDate($_REQUEST['releaseDate'], $timezone);
    }
    if (!empty($_REQUEST['releaseDate'])) {
        $_REQUEST['releaseDate'] = convertToServerDate($_REQUEST['releaseDate'], $timezone);
    }
}

function convertToServerDate($originalDateTime, $fromTimezone)
{
    $serverTimezone = date_default_timezone_get();
    $dateTime = new DateTime($originalDateTime, new DateTimeZone($fromTimezone));

    // Convert the datetime to the server's timezone
    $dateTime->setTimezone(new DateTimeZone($serverTimezone));

    // Print the converted datetime
    return $dateTime->format('Y-m-d H:i:s');
}

function getCategoriesSelect($id)
{
?>
    <select class="form-control categories_id" id="<?php echo $id; ?>" name="<?php echo $id; ?>">
        <option value="0"><?php echo __('Category - Use site default'); ?></option>
        <?php
        array_multisort(array_column($_SESSION['login']->categories, 'hierarchyAndName'), SORT_ASC, $_SESSION['login']->categories);
        foreach ($_SESSION['login']->categories as $key => $value) {
            // The site sends names partly HTML-encoded (stored names) and partly decoded (parent
            // names), so decode first and encode exactly once.
            $categoryName = html_entity_decode((string) $value->hierarchyAndName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            echo '<option value="' . intval($value->id) . '">' . htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        ?>
    </select>
    <?php
    $categorySite = Login::getSessionStreamerURL();
    if (Login::canCreateCategory() && $categorySite !== '') {
    ?>
        <button class="btn btn-primary" type="button" data-site="<?php echo htmlspecialchars($categorySite, ENT_QUOTES, 'UTF-8'); ?>" onclick="addNewCategory(this.dataset.site);"><i class="fas fa-plus"></i></button>
    <?php
    }
    ?>
<?php
}


function checkZipArchiveAndVersion()
{
    // Check if ZipArchive class exists in the web environment
    if (!class_exists('ZipArchive')) {
        // Get the current PHP version for the web environment
        $phpVersion = PHP_VERSION;
        $phpMajorMinorVersion = explode('.', $phpVersion)[0] . '.' . explode('.', $phpVersion)[1];
        die("The ZipArchive class is not available in the web environment. You are currently using PHP version $phpVersion. Please install the PHP Zip extension for this version. On Ubuntu, you can do this by running: 'sudo apt install php" . $phpMajorMinorVersion . "-zip && sudo /etc/init.d/apache2 restart'");
    }

    // Check if shell_exec is disabled
    if (in_array('shell_exec', array_map('trim', explode(',', ini_get('disable_functions'))))) {
        die("Error: shell_exec() is disabled. Enable it to check for the Zip extension.");
    }

    // Check PHP CLI version and ZipArchive availability
    $cliVersionOutput = shell_exec('php -v');
    preg_match('/^PHP\s+([0-9]+\.[0-9]+)/m', $cliVersionOutput, $matches);
    $cliVersion = empty($matches[1]) ? '' : $matches[1];

    $cliZipCheckOutput = shell_exec('php -m | grep -i Zip');
    if (empty($cliZipCheckOutput)) {
        $cliZipCheckOutput = shell_exec('php -m | /bin/grep -i Zip');
        if (empty($cliZipCheckOutput)) {
            $phpModulesOutput = shell_exec('php -m');
            if (empty($phpModulesOutput)) {
                error_log("Error: Unable to execute 'php -m'. Check if PHP CLI is configured correctly.");
            } else {
                $phpVersion = phpversion();
                preg_match('/^(\d+\.\d+)/', $phpVersion, $m);
                $phpMajorMinorVersion = $m[1] ?? '';
                $aptPkg = $phpMajorMinorVersion ? 'php' . $phpMajorMinorVersion . '-zip' : 'php-zip';
                $sep = str_repeat('=', 70);
                error_log("\n{$sep}\nERROR: PHP extension 'zip' (ZipArchive) is NOT installed or NOT enabled.\nThis extension is REQUIRED for AVideo to work.\nOn Ubuntu, fix it by running:\n  sudo apt install {$aptPkg} && sudo phpenmod zip\n{$sep}\n");
            }
        }
    }
}


function removeKeyFromData($data, $keyToRemove)
{
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            if ($key === $keyToRemove) {
                unset($data[$key]);
                //$data[$key] = "array Removed";
            } else {
                $data[$key] = removeKeyFromData($value, $keyToRemove);
            }
        }
    } else if (is_object($data)) {
        foreach ($data as $key => $value) {
            if ($key === $keyToRemove) {
                unset($data->$key);
                //$data->$key = "object Removed";
            } else {
                $data->$key = removeKeyFromData($value, $keyToRemove);
            }
        }
    }

    return $data;
}


/**
 * Copy of a text, request, $_SERVER or field list to write in a log, without credentials: passwords, tokens,
 * API secrets, signatures, video hashes and session ids. In arrays they are found by the field name; in
 * a text, as name=value, JSON fields, an Authorization header or the password of an address (ftp://user:pass@host).
 */
function redactPasswordsForLog(
    #[\SensitiveParameter]
    $data,
    $depth = 0,
    array $ancestors = [],
    int &$remaining = 16 * 1024 * 1024
) {
    // Bound recursive structures and avoid writing through references in the original request.
    if ($depth > 64) {
        return '***';
    }
    // Exclude diagnostic names such as bypass, passThrough, tokenCount and signatureAlgorithm.
    // Encoder and Streamer session cookies are named after an MD5.
    $names = '(?!\bpassed\b|(?<=\bby)pass(?:VideoFileHasErrors)?\b)pass(?!through\b)|token(?!count\b)|secret|signature(?!algorithm\b)'
        . '|api_?key|video_id_hash|stream_?key|session_id|PHPSESSID|(?<![0-9a-z])(?:encoder)?[0-9a-f]{32}(?==|%(?:25)?3D|$)';
    if (is_string($data)) {
        if (!str_contains($data, '=') && !str_contains($data, ':') && !str_contains($data, '%')) {
            return $data;
        }
        // Keep the time linear, because a request can log a very long text: read each word and each run of
        // backslashes only once.
        $field = '(?>\w*?(?:' . $names . ')\w*+)';
        $endOfJSONValue = '\\\\*"\s*[,}\]:]';
        $endOfParameter = $endOfJSONValue . '|["\x27](?=\s|$)';
        // Consume plain runs together so long values do not exhaust PCRE limits. Check delimiters separately.
        $valueChar = '(?:[^&\s\\\\%"\x27]++|\\\\++|[%"\x27])';
        // Match strings at the key's escaping level, including JSON inside another JSON string (255 is 8 levels).
        $jsonKey = '(\\\\{0,255}+)"(' . $field . ')\1"(\s*:\s*)';
        $jsonChar = '(?:[^"\\\\]++|\1\\\\\1[\\\\"]|(?!\1").)';
        // Consume a whole list or object, ignoring brackets inside quoted strings. One that is not closed goes to
        // the end of the text: a failed match would leave it unmasked and read the rest again for each level.
        $collection = '(?<group>[\[{](?:[^\[\]{}"\\\\]++|\1"' . $jsonChar . '*+(?:\1"|\z)|(?&group)|["\\\\])*+(?:[\]}]|\z))';
        $number = '-?\d+(?:\.\d+)?(?:e[+-]?\d+)?';
        $redacted = preg_replace([
            '/' . $jsonKey . '\1"' . $jsonChar . '++/is',
            '/' . $jsonKey . '(?:' . $number . '(?=\s*[,}])|' . $collection . ')/is',
            // Consume long runs in one step, stopping at possible JSON delimiters or userinfo separators.
            '~(/\\\\*/[^\s/?#:@"]*:)(?!\d+(?:[\s/?#"\'\\\\]|$))(?:[^/?#\r\n"\\\\@]++|@|(?!' . $endOfJSONValue . ')(?:"|\\\\++))*@~i',
            '~(%2F%2F(?:[^%&\s]++|%(?!2F|3A|40|3F|23))*+%3A)(?:[^%&\s]++|%(?!2F|3F|23))*%40~i',
            '/(Authorization["\\\\]*\s*:\s*["\\\\]*(?:Bearer|Basic)\s+)[^\s\'"\\\\]+/i',
            // name=value. The RTMP address of a live has the encoded password in ?p=
            '/(?<!\w)((?:(?=\w++=)' . $field . '|(?<=\?)p)=)(?!\[redacted\])(?:(?!' . $endOfParameter . ')' . $valueChar . ')++/i',
            // An encoded ampersand belongs to the value unless the whole query is encoded.
            // Match the same encoding level on both delimiters, including a URL inside a redirect.
            '/(?<!\w)(?=\w++%(?:25)?3D)(' . $field . '(%(?:25)?)3D)(?:(?!\g{2}26|' . $endOfParameter . ')' . $valueChar . ')++/i',
        ], ['$1"$2$1"$3$1"***', '$1"$2$1"$3$1"***$1"', '$1***@', '$1***%40', '$1***', '$1***', '$1***'], $data);
        return $redacted ?? '*** (this text could not be redacted)';
    }
    if (is_object($data)) {
        $data = get_object_vars($data);
    }
    if (is_array($data)) {
        // Shared subtrees can expand exponentially without a cycle. Limit the work per structured
        // message, charging 256 bytes per entry plus string lengths. Plain log lines have no size cap.
        $copy = [];
        foreach ($data as $key => $value) {
            $remaining -= 256 + strlen((string) $key) + (is_string($value) ? strlen($value) : 0);
            if ($remaining < 0) {
                return '*** (log structure too large)';
            }
            // PHP splits the query string into argv
            $isSecret = preg_match('/' . $names . '|^PHP_AUTH_PW$|AUTHORIZATION$|^argv$/i', (string) $key);
            // Depth alone still expands branching cycles exponentially. Track only the current path.
            $id = is_object($value) ? spl_object_id($value) : null;
            if (is_array($value)) {
                $id = ReflectionReference::fromArrayElement($data, $key)?->getId();
            }
            // Mask the field on a match or a PCRE error.
            if ($isSecret !== 0 || ($id !== null && isset($ancestors[$id]))) {
                $copy[$key] = '***';
                continue;
            }
            $path = $ancestors;
            if ($id !== null) {
                $path[$id] = true;
            }
            $copy[$key] = redactPasswordsForLog($value, $depth + 1, $path, $remaining);
        }
        return $copy;
    }
    return $data;
}

// A non-UTF-8 field or a resource must not discard the other diagnostics.
function jsonEncodeForLog(#[\SensitiveParameter] $data)
{
    return json_encode(redactPasswordsForLog($data), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

function _error_log($message)
{
    global $global;
    $message = is_string($message) ? redactPasswordsForLog($message) : jsonEncodeForLog($message);
    $str = '['.date('Y-m-d H:i:s').'] '.$message;

    if (file_exists($global['docker_vars'])) {
        // Append the log entry at the bottom of the file
        file_put_contents($global['systemRootPath'] . 'videos/aVideoEncoder.log', $str . PHP_EOL, FILE_APPEND);
    }
    if(isCommandLineInterface()){
        echo $str.PHP_EOL;
    }
    error_log($str);
}

function isFTPURL($url){
    return preg_match('/^ftps?:/i', $url);
}

function addVideo($link, $streamers_id, $title = "") {
    $obj = new stdClass();
    // remove list parameter from
    $link = preg_replace('~(\?|&)list=[^&]*~', '$1', $link);
    $link = str_replace("?&", "?", $link);
    if (substr($link, -1) == '&') {
        $link = substr($link, 0, -1);
    }

    $msg = '';
    if (empty($title)) {
        $_title = Encoder::getTitleFromLink($link, $streamers_id);
        $msg = $_title['output'];
        $title = $_title['output'];
        if ($_title['error']) {
            $title = false;
        }
    }
    if (!$title) {
        $obj->error = "youtube-dl --force-ipv4 get title ERROR** " . print_r($link, true);
        $obj->type = "warning";
        $obj->title = "Sorry!";

        if (!empty($msg)) {
            $obj->text = $msg;
        } else {
            $obj->text = sprintf("We could not get the title of your video (%s) go to %s to fix it", $link, "<a href='https://github.com/WWBN/AVideo/wiki/youtube-dl-failed-to-extract-signature' class='btn btn-xm btn-default'>Update your Youtube-DL</a>");
        }

        _error_log("youtubeDl::addVideo We could not get the title ($title) of your video ($link)");
    } else {
        $obj->type = "success";
        $obj->title = "Congratulations!";
        $obj->text = sprintf("Your video (%s) is downloading", $title);

        $filename = preg_replace("/[^A-Za-z0-9]+/", "_", cleanString($title));
        $filename = uniqid("{$filename}_YPTuniqid_", true) . ".mp4";

        $s = new Streamer($streamers_id);

        $e = new Encoder("");
        $e->setStreamers_id($streamers_id);
        $e->setTitle($title);
        $e->setFileURI($link);
        $e->setVideoDownloadedLink($link);
        $e->setFilename($filename);
        $e->setStatus(Encoder::STATUS_QUEUE);
        $e->setPriority($s->getPriority());
        //$e->setNotifyURL($global['AVideoURL'] . "aVideoEncoder.json");

        $encoders_ids = [];

        if (!empty($_REQUEST['audioOnly']) && $_REQUEST['audioOnly'] !== 'false') {
            if (!empty($_REQUEST['spectrum']) && $_REQUEST['spectrum'] !== 'false') {
                $e->setFormats_idFromOrder(70); // video to spectrum [(6)MP4 to MP3] -> [(5)MP3 to spectrum] -> [(2)MP4 to webm]
            } else {
                $e->setFormats_idFromOrder(71);
            }
        } else {
            $e->setFormats_idFromOrder(decideFormatOrder());
        }
        $obj = new stdClass();
        $f = new Format($e->getFormats_id());
        $format = $f->getExtension();

        $obj = new stdClass();
        $obj->videos_id = 0;
        $obj->video_id_hash = '';
        if (!empty($_REQUEST['update_video_id'])) {
            $obj->videos_id = $_REQUEST['update_video_id'];
        }

        $obj->releaseDate = @$_REQUEST['releaseDate'];

        $response = Encoder::sendFile('', $obj, $format, $e);
        //var_dump($response);exit;
        if (!empty($response->response->video_id)) {
            $obj->videos_id = $response->response->video_id;
        }
        if (!empty($response->response->video_id_hash)) {
            $obj->video_id_hash = $response->response->video_id_hash;
        }
        $e->setReturn_vars(json_encode($obj));
        $encoders_ids[] = $e->save();
    }
    $obj->queue_id = empty($encoders_ids)?0:$encoders_ids[0];
    return $obj;
}


/**
 * Remove a query string parameter from an URL.
 *
 * @param string $url
 * @param string $varname
 *
 * @return string
 */
function removeQueryStringParameter($url, $varname)
{
    $parsedUrl = parse_url($url);
    if (empty($parsedUrl) || empty($parsedUrl['host'])) {
        return $url;
    }
    $query = [];

    if (isset($parsedUrl['query'])) {
        parse_str($parsedUrl['query'], $query);
        unset($query[$varname]);
    }

    $path = $parsedUrl['path'] ?? '';
    $query = !empty($query) ? '?' . http_build_query($query) : '';

    if (empty($parsedUrl['scheme'])) {
        $scheme = '';
    } else {
        $scheme = "{$parsedUrl['scheme']}:";
    }
    $port = '';
    if (!empty($parsedUrl['port']) && $parsedUrl['port'] != '80' && $parsedUrl['port'] != '443') {
        $port = ":{$parsedUrl['port']}";
    }
    $query = fixURLQuery($query);
    return $scheme . '//' . $parsedUrl['host']. $port . $path . $query;
}

function isParamInUrl($url, $paramName) {
    // Parse the URL and return its components
    $urlComponents = parse_url($url);

    // Check if the query part of the URL is set
    if (!isset($urlComponents['query'])) {
        return false;
    }

    // Parse the query string into an associative array
    parse_str($urlComponents['query'], $queryParams);

    // Check if the parameter is present in the query array
    return array_key_exists($paramName, $queryParams);
}

/**
 * Add a query string parameter from an URL.
 *
 * @param string $url
 * @param string $varname
 *
 * @return string
 */
function addQueryStringParameter($url, $varname, $value)
{
    if ($value === null || $value === '') {
        return removeQueryStringParameter($url, $varname);
    }

    $parsedUrl = parse_url($url);
    if (empty($parsedUrl['host'])) {
        return "";
    }
    $query = [];

    if (isset($parsedUrl['query'])) {
        parse_str($parsedUrl['query'], $query);
    }
    $query[$varname] = $value;

    // Ensure 'current' is the last parameter
    $currentValue = null;
    if (isset($query['current'])) {
        $currentValue = $query['current'];
        unset($query['current']);
    }

    $path = $parsedUrl['path'] ?? '';
    $queryString = http_build_query($query);

    // Append 'current' at the end, if it exists
    if ($currentValue !== null) {
        $queryString = (!empty($queryString) ? $queryString . '&' : '') . 'current=' . intval($currentValue);
    }
    $query = !empty($queryString) ? '?' . $queryString : '';

    $port = '';
    if (!empty($parsedUrl['port']) && $parsedUrl['port'] != '80' && $parsedUrl['port'] != '443') {
        $port = ":{$parsedUrl['port']}";
    }

    if (empty($parsedUrl['scheme'])) {
        $scheme = '';
    } else {
        $scheme = "{$parsedUrl['scheme']}:";
    }

    $query = fixURLQuery($query);

    return $scheme . '//' . $parsedUrl['host'] . $port . $path . $query;
}

function fixURLQuery($query){
    return str_replace(array('%5B', '%5D'), array('[', ']'), $query);
}

function isYouTubeUrl($url) {
    $url = str_replace("'", '', $url);
    // List of possible YouTube domains
    $youtubeDomains = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'music.youtube.com',
        'gaming.youtube.com',
        'kids.youtube.com',
        'youtube-nocookie.com',
        'youtu.be'
    ];

    // Parse the URL to extract the host
    $parsedUrl = parse_url($url, PHP_URL_HOST);

    // Check if the host is in the list of YouTube domains
    if ($parsedUrl !== false && in_array($parsedUrl, $youtubeDomains)) {
        return true;
    }else{

    }

    return false;
}
