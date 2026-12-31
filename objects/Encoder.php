<?php
if (empty($global)) {
    $global = [];
}

if (!class_exists('CURLFile')) {
    $phpVersion = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $msg = "The CURLFile class is not found. You might need the PHP cURL extension.<br>";
    $msg .= "You can try installing it with:<br>";
    $msg .= "sudo apt-get install php{$phpVersion}-curl<br>";
    echo $msg;
    _error_log($msg);
    exit;
}

global $sentImage;
$sentImage = [];
require_once $global['systemRootPath'] . 'objects/Format.php';
require_once $global['systemRootPath'] . 'objects/Login.php';
require_once $global['systemRootPath'] . 'objects/Streamer.php';
require_once $global['systemRootPath'] . 'objects/Upload.php';
require_once $global['systemRootPath'] . 'objects/functions.php';

class Encoder extends ObjectYPT
{
    const STATUS_ENCODING = 'encoding';
    const STATUS_DOWNLOADING = 'downloading';
    const STATUS_DOWNLOADED = 'downloaded';
    const STATUS_QUEUE = 'queue';
    const STATUS_ERROR = 'error';
    const STATUS_DONE = 'done';
    const STATUS_TRANSFERRING = 'transferring';
    const STATUS_PACKING = 'packing';
    const STATUS_FIXING = 'fixing';

    const LOG_TYPE_StatusObs = 'StatusObs';
    const LOG_TYPE_StatusChanged = 'StatusChanged';
    const LOG_TYPE_ERROR = 'error';
    const LOG_TYPE_INFO = 'info';

    const AUDIO_EXTENSIONS = ['mp3', 'aac', 'm4a', 'ogg', 'opus', 'flac', 'wav', 'wma'];

    // Bounds automatic re-encoding. Verified output transfers use their own persisted
    // backoff and can recover without repeatedly running FFmpeg.
    const MAX_AUTO_RETRIES = 5;

    private static $runFatalHandlerRegistered = false;
    private static $runJobId = 0;

    protected $id;
    protected $fileURI;
    protected $filename;
    protected $status;
    protected $status_obs;
    protected $return_vars;
    protected $worker_ppid;
    protected $worker_pid;
    protected $priority;
    protected $created;
    protected $modified;
    protected $formats_id;
    protected $title;
    protected $videoDownloadedLink;
    protected $downloadedFileName;
    protected $streamers_id;
    protected $override_status;
    // default 0 covers any save() call that skips the isset() normalization below (e.g. a future refactor)
    protected $retry_count = 0;

    public static function getSearchFieldsNames()
    {
        return array('filename');
    }

    public static function getTableName()
    {
        global $global;
        return $global['tablesPrefix'] . 'encoder_queue';
    }

    public static function isPorn($string)
    {
        global $global;
        if (empty($string) || !is_string($string) || !empty($global['disableCheck'])) {
            return false;
        }
        $string = strtolower($string);
        $array = array(
            'xvideos',
            'porn',
            'xhamster',
            'xnxx',
            'draftsex',
            'beeg',
            'spankbang',
            'xmovies',
            'youjizz',
            'motherless',
            'redtube',
            '4tube',
            '3movs',
            'tube8',
            'cumloud',
            'xxx',
            'bellesa',
            'tnaflix',
            'whores',
            'paradisehill',
            'xfreehd',
            'drtuber',
            'netfapx',
            'jerk',
            'xmegadrive',
            'brazzers',
            'hitprn',
            'czechvideo',
            'reddit',
            'plusone8',
            'xleech',
            'povaddict',
            'freeomovie',
            'cliphunter',
            'xtape',
            'xkeez',
            'sextvx',
            'pandamovie',
            'palimas',
            'pussy',
            'siska',
            'megatube',
            'fakings',
            'analdin',
            'xozilla',
            'empflix',
            'swallows',
            'erotic',
            'vidoz8',
            'perver',
            'swinger',
            'secretstash',
            'fapme',
            'pervs',
            'tubeorigin',
            'americass',
            'sextu',
            'sexu',
            'dfinebabe',
            'palmtube',
            'dvdtrailerTube'
        );
        foreach ($array as $value) {
            if (stripos($string, $value) !== false) {
                return $value;
            }
        }
        return false;
    }

    public function save()
    {
        global $global;
        if (empty($this->streamers_id)) {
            if (!empty($this->id)) {
                _error_log("Encoder::save streamers_id is empty and we will delete");
                return $this->delete();
            }
            _error_log("Encoder::save streamers_id is empty");
            return false;
        }
        if (empty($this->id)) {
            $this->setStatus(Encoder::STATUS_QUEUE);
        }
        if (empty($this->worker_ppid)) {
            $this->worker_ppid = 0;
        }
        if (empty($this->fileURI)) {
            $this->fileURI = '';
        }
        if (empty($this->filename)) {
            $this->filename = '';
        }
        if (!isset($this->retry_count)) {
            // v8.2 added retry_count NOT NULL DEFAULT 0, but an explicit NULL bypasses the column default (Error 1048)
            $this->retry_count = 0;
        }

        if (function_exists('mb_detect_encoding') && !mb_detect_encoding($this->title, 'UTF-8', true)) {
            $this->title = mb_convert_encoding($this->title, 'UTF-8');
        }

        if (empty($this->id) && (self::isPorn($this->fileURI) || self::isPorn($this->videoDownloadedLink) || self::isPorn($this->filename) || self::isPorn($this->title))) {
            if ($what = self::isPorn($this->fileURI)) {
                _error_log("Encoder::save deny [$what] " . __LINE__);
            }
            if ($what = self::isPorn($this->videoDownloadedLink)) {
                _error_log("Encoder::save deny [$what] " . __LINE__);
            }
            if ($what = self::isPorn($this->filename)) {
                _error_log("Encoder::save deny [$what] " . __LINE__);
            }
            if ($what = self::isPorn($this->title)) {
                _error_log("Encoder::save deny [$what] " . __LINE__);
            }
            return false;
        }
        $this->priority = intval($this->priority);
        /**
         * @var array $global
         * @var object $global['mysqli']
         */
        $this->worker_pid = intval($this->worker_pid);

        _error_log("Encoder::save id=(" . $this->getId() . ") title=(" . $this->getTitle() . ") streamers_id={$this->streamers_id} status_obs={$this->status_obs} ");
        $id = parent::save();
        $this->id = $id;
        _error_log("Encoder::save id=(" . $this->getId() . ")". ' <=>' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        return $id;
    }

    public static function getAll($onlyMine = false, $errorOnly = false)
    {
        global $global;
        $sql = "SELECT * FROM  " . static::getTableName() . " WHERE 1=1 ";
        if ($onlyMine && !Login::isAdmin() && !isCommandLineInterface()) {
            if (empty(Login::getStreamerId())) {
                return false;
            }
            $sql .= " AND streamers_id = " . Login::getStreamerId() . " ";
        }
        if ($errorOnly) {
            $sql .= " AND status = '" . Encoder::STATUS_ERROR . "' ";
        }
        $sql .= self::getSqlFromPost();

        /**
         * @var array $global
         * @var object $global['mysqli']
         */
        $global['lastQuery'] = $sql;
        $res = $global['mysqli']->query($sql);
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        } else {
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    public static function getTotal($onlyMine = false)
    {
        //will receive
        //current=1&rowCount=10&sort[sender]=asc&searchPhrase=
        global $global;
        $sql = "SELECT id FROM  " . static::getTableName() . " WHERE 1=1  ";
        if ($onlyMine && !Login::isAdmin()) {
            $sql .= " AND streamers_id = " . Login::getStreamerId() . " ";
        }
        $sql .= self::getSqlSearchFromPost();

        /**
         * @var array $global
         * @var object $global['mysqli']
         */
        $global['lastQuery'] = $sql;
        $res = $global['mysqli']->query($sql);

        return $res->num_rows;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getFileURI()
    {
        return $this->fileURI;
    }

    public function getFilename()
    {
        return $this->filename;
    }

    /**
     * @return string
     */
    public function getStatus()
    {
        return $this->status;
    }

    public function getStatus_obs()
    {
        return $this->status_obs;
    }

    public function getReturn_vars()
    {
        return $this->return_vars;
    }

    public function getWorker_ppid()
    {
        return intval($this->worker_ppid);
    }

    public function getWorker_pid()
    {
        return intval($this->worker_pid);
    }

    public function getPriority()
    {
        return intval($this->priority);
    }

    public function getRetry_count()
    {
        return intval($this->retry_count);
    }

    public function setRetry_count($retry_count)
    {
        $this->retry_count = intval($retry_count);
    }

    public function getCreated()
    {
        return $this->created;
    }

    public function getModified()
    {
        return $this->modified;
    }

    /**
     * @return int
     */
    public function getFormats_id()
    {
        return $this->formats_id;
    }

    public function setFileURI($fileURI)
    {
        $this->fileURI = $fileURI;
    }

    public function setFilename($filename)
    {
        $this->filename = $filename;
    }

    public function setStatus($status, $setStreamerLog = true)
    {
        _error_log("Encoder::setStatus($status) " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        if ($setStreamerLog && !empty($this->id) && $status != $this->status) {
            self::setStreamerLog($this->id, "Status changed from {$this->status} to $status", Encoder::LOG_TYPE_StatusChanged);
        }
        $this->status = $status;
        // A new encode must not reuse the receipt for an older output.
        if (in_array($status, [self::STATUS_QUEUE, self::STATUS_DOWNLOADING, self::STATUS_ENCODING], true)) {
            $vars = json_decode($this->getReturn_vars());
            if (is_object($vars) && isset($vars->output_transfer)) {
                unset($vars->output_transfer);
                $this->setReturn_vars(json_encode($vars));
            }
        }
        //_error_log('Encoder::setStatus: '.json_encode(debug_backtrace()));
        switch ($status) {
            case Encoder::STATUS_DONE:
            case Encoder::STATUS_ERROR:
            case Encoder::STATUS_QUEUE:
                $this->setWorker_ppid(null);
                $this->setWorker_pid(null);
                break;
            case Encoder::STATUS_DOWNLOADING:
            case Encoder::STATUS_ENCODING:
            case Encoder::STATUS_PACKING:
            case Encoder::STATUS_TRANSFERRING:
            default:
                $this->setWorker_ppid(getmypid());
                $this->setWorker_pid(null);
                break;
        }
    }

    public function setStatus_obs($status_obs, $setStreamerLog = true)
    {
        if (empty($status_obs)) {
            return false;
        }
        _error_log("Encoder::setStatus_obs " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        $old_status_obs = $this->status_obs;
        $this->status_obs = encoderCutUtf8($status_obs, 200);

        if ($setStreamerLog && !empty($this->id) && $old_status_obs !== $this->status_obs) {
            self::setStreamerLog($this->id, $this->status_obs, Encoder::LOG_TYPE_StatusObs);
        }
    }

    // In-process stage counter (valid for a single Encoder::run() job only, this
    // pipeline never forks) so the UI can show "Step X/Y" instead of an opaque label.
    private static $stageTotal = 0;
    private static $stageCurrent = 0;

    public static function initStages($total)
    {
        self::$stageTotal = max(0, intval($total));
        self::$stageCurrent = 0;
    }

    public static function nextStage($encoder, $msg)
    {
        if (empty($encoder)) {
            return;
        }
        self::$stageCurrent++;
        if (self::$stageTotal > 0) {
            $msg = "Step " . self::$stageCurrent . "/" . self::$stageTotal . ": {$msg}";
        }
        // The streamer notification can reload and save this queue row. Persist the
        // new stage first so that callback cannot write the previous stage back.
        $encoder->setStatus_obs($msg, false);
        if ($encoder->save()) {
            self::setStreamerLog($encoder->getId(), $encoder->getStatus_obs(), self::LOG_TYPE_StatusObs);
        }
    }

    // Best-effort count of the pre-processing steps THIS job will actually go through,
    // so nextStage() can show a meaningful total instead of just a running counter.
    private static function estimateTotalStages($encoder, $pathFileName)
    {
        global $global;
        // Always present: generate preview images, upload them, prepare the encode command.
        $total = 3;
        $formatId = $encoder->getFormats_id();
        if (($formatId == 29 || $formatId == 30) && empty($global['disableHLSAudioMultitrack'])) {
            // HLSProcessor pipeline adds: analyze source + start encode, plus optional steps.
            $total += 2;
            $advancedCustom = getAdvancedCustomizedObjectData($encoder->getStreamers_id());
            if (!empty($advancedCustom->autoConvertToMp4)) {
                $total++;
            }
            if (!empty($advancedCustom->autoConvertVideosToMP3)) {
                $total++;
            }
            $total += HLSProcessor::countAudioTracks($pathFileName);
        }
        return $total;
    }

    public function setReturn_vars($return_vars)
    {
        $this->return_vars = $return_vars;
    }

    public function setWorker_ppid($worker_ppid)
    {
        $this->worker_ppid = $worker_ppid;
    }

    public function setWorker_pid($worker_pid)
    {
        $this->worker_pid = $worker_pid;
    }

    public function setReturn_varsVideos_id($videos_id)
    {
        $videos_id = intval($videos_id);
        if (empty($videos_id)) {
            return false;
        }
        $obj = json_decode($this->return_vars);
        if (empty($obj)) {
            $obj = new stdClass();
        }
        $obj->videos_id = $videos_id;
        $this->setReturn_vars(json_encode($obj));
        $this->id = $this->save();
        return $this->id;
    }

    public function setReturn_varsVideo_id_hash($video_id_hash)
    {
        if (empty($video_id_hash)) {
            return false;
        }
        $obj = json_decode($this->return_vars);
        if (empty($obj)) {
            $obj = new stdClass();
        }
        $obj->video_id_hash = $video_id_hash;
        $this->setReturn_vars(json_encode($obj));
        $this->id = $this->save();
        return $this->id;
    }

    public function setPriority($priority)
    {
        $this->priority = intval($priority);
    }

    public function setCreated($created)
    {
        $this->created = $created;
    }

    public function setModified($modified)
    {
        $this->modified = $modified;
    }

    public function getTitle()
    {
        return $this->title;
    }

    public function setTitle($title)
    {
        $this->title = substr($title, 0, 254);
    }

    public function getVideoDownloadedLink()
    {
        return $this->videoDownloadedLink;
    }

    public function setVideoDownloadedLink($videoDownloadedLink)
    {
        $this->videoDownloadedLink = substr($videoDownloadedLink, 0, 254);
    }

    public function getDownloadedFileName()
    {
        return $this->downloadedFileName;
    }

    public function setDownloadedFileName($downloadedFileName)
    {
        _error_log("setDownloadedFileName($downloadedFileName) " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        $this->downloadedFileName = substr($downloadedFileName, 0, 254);
    }

    /**
     * @return int
     */
    public function getStreamers_id()
    {
        return $this->streamers_id;
    }

    public function setStreamers_id($streamers_id)
    {
        $this->streamers_id = $streamers_id;
    }

    public function getOverride_status()
    {
        return $this->override_status;
    }

    public function setOverride_status($override_status)
    {
        $this->override_status = $override_status;
    }

    public function setFormats_id($formats_id)
    {
        if (!preg_match('/^\d+$/', $formats_id)) {
            $formats_id = Format::createIfNotExists($formats_id);
        }
        $this->formats_id = $formats_id;
    }

    public function setFormats_idFromOrder($order)
    {
        $o = new Format(0);
        $o->loadFromOrder($order);
        $this->setFormats_id($o->getId());
    }

    public static function getNext()
    {
        global $global;
        $sql = "SELECT * FROM  " . static::getTableName() . " WHERE status = 'queue' OR status = 'downloaded' ";
        $sql .= " ORDER BY priority ASC, id ASC LIMIT 1";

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

    static function isPythonAndPytubeInstalled()
    {
        $pythonCommand = 'python3 --version';
        $pytubeCommand = 'python3 -m pip show pytube';

        // Check if Python is installed
        exec($pythonCommand, $pythonOutput, $pythonReturnCode);
        if ($pythonReturnCode !== 0) {
            error_log("Python is not installed. Please install Python on Ubuntu using the following commands:");
            error_log("sudo apt update && sudo apt install -y python3 python3-pip");
            return false;
        }

        // Check if pytube is installed
        exec($pytubeCommand, $pytubeOutput, $pytubeReturnCode);
        if ($pytubeReturnCode !== 0) {
            error_log("Pytube is not installed. Install it using pip with the following command:");
            error_log("python3 -m pip install pytube");
            return false;
        }

        // Both Python and pytube are installed
        return true;
    }

    public static function getTitleFromLinkWithPytube($video_url)
    {
        global $global;

        $downloadWithPytubeFilename = 'video_download_' . md5($video_url);
        $metadataFile = "{$global['systemRootPath']}videos/pytube/{$downloadWithPytubeFilename}/metadata.json";
        if (!file_exists($metadataFile)) {
            $response = self::downloadWithPytube($video_url, $downloadWithPytubeFilename, 'metadata');
        }

        if (file_exists($metadataFile)) {
            $content = file_get_contents($metadataFile);
            $json = json_decode($content);
            // Older youtube.py versions cached a placeholder when pytube failed; fall back to yt-dlp instead
            if (empty($json->title) || $json->title === 'Unknown Title') {
                return false;
            }
            return $json->title;
        }
        return false;
    }

    public static function getDescriptionFromLinkWithPytube($video_url)
    {
        global $global;

        $downloadWithPytubeFilename = 'video_download_' . md5($video_url);
        $metadataFile = "{$global['systemRootPath']}videos/pytube/{$downloadWithPytubeFilename}/metadata.json";
        if (!file_exists($metadataFile)) {
            $response = self::downloadWithPytube($video_url, $downloadWithPytubeFilename, 'metadata');
        }

        if (file_exists($metadataFile)) {
            $content = file_get_contents($metadataFile);
            $json = json_decode($content);
            if (empty($json->description) || $json->description === 'No Description') {
                return false;
            }
            return $json->description;
        }
        return false;
    }

    public static function getDurationFromLinkWithPytube($video_url)
    {
        global $global;

        $downloadWithPytubeFilename = 'video_download_' . md5($video_url);
        $metadataFile = "{$global['systemRootPath']}videos/pytube/{$downloadWithPytubeFilename}/metadata.json";
        if (!file_exists($metadataFile)) {
            $response = self::downloadWithPytube($video_url, $downloadWithPytubeFilename, 'metadata');
        }

        if (file_exists($metadataFile)) {
            $content = file_get_contents($metadataFile);
            $json = json_decode($content);
            return $json->duration_seconds;
        }
        return false;
    }

    public static function getThumbsFromLinkWithPytube($video_url, $returnFileName = false)
    {
        global $global;

        $downloadWithPytubeFilename = 'video_download_' . md5($video_url);
        $File = "{$global['systemRootPath']}videos/pytube/{$downloadWithPytubeFilename}/thumbs.jpg";
        if (!file_exists($File)) {
            $response = self::downloadWithPytube($video_url, $downloadWithPytubeFilename, 'thumbnail');
        }

        if (file_exists($File)) {
            if ($returnFileName) {
                return $File;
            } else {
                $content = url_get_contents($File);
                //unlink($returnTmpfname);
                return $content;
            }
        }
        return false;
    }

    public static function downloadWithPytube($video_url, $filename, $action = 'video')
    {
        global $global;
        $video_url = str_replace(array('\\', "'"), array('', ''), $video_url);
        $pythonScript = $global['systemRootPath'] . "objects/youtube.py";
        $command = escapeshellcmd("python3 $pythonScript " . escapeshellarg($video_url) . " " . escapeshellarg($filename) . " {$action}");
        _error_log("downloadWithPytube($video_url, $filename) " . $command);
        exec($command, $output, $return_var);

        $response = new stdClass();
        $response->command = $command;
        $response->output = $output;
        $response->error = $return_var !== 0;
        $response->filename = $filename;
        $response->metadata = "{$global['systemRootPath']}videos/pytube/{$response->filename}/metadata.json";
        $response->thumbnail = "{$global['systemRootPath']}videos/pytube/{$response->filename}/thumbs.jpg";
        $response->video = "{$global['systemRootPath']}videos/pytube/{$response->filename}/video.mp4";

        if ($response->error) {
            $response->msg = "Error downloading video. Check progress.json for details.";
        } else {
            $response->msg = "Video downloaded successfully.";
        }

        return $response;
    }


    private static function getInputFilePath($queue_id, $extension)
    {
        global $global;
        return $global['systemRootPath'] . 'videos/' . intval($queue_id) . '_tmpFile'
            . (!empty($extension) ? '.' . $extension : '');
    }

    public static function downloadFile($queue_id)
    {

        global $global;
        $obj = new stdClass();
        $q = new Encoder($queue_id);
        $url = $q->getFileURI();

        //$ext = pathinfo($value, PATHINFO_EXTENSION);

        $f = new Format($q->getFormats_id());
        $dstFilepath = $global['systemRootPath'] . "videos/";
        $inputFilePath = self::getInputFilePath($queue_id, $f->getExtension_from());
        $filename = basename($inputFilePath);
        if (!is_dir($dstFilepath)) {
            mkdir($dstFilepath);
        }

        $obj->error = true;
        $obj->filename = $filename;
        $obj->pathFileName = $inputFilePath;

        if (!self::canDownloadNow()) {
            _error_log("downloadFile: there is a file downloading");
            if (self::areDownloaded()) {
                $obj->error = false;
            }
            return $obj;
        }

        if (file_exists($obj->pathFileName) && filesize($obj->pathFileName) > 20) {
            if ($q->getStatus() == 'queue') {
                self::setDownloaded($queue_id, $obj->pathFileName);
            }
            $obj->error = false;
            _error_log("downloadFile: file already exists queue_id = {$queue_id}  url = {$url} pathFileName = {$obj->pathFileName}");
            return $obj;
        }

        $q->setStatus(Encoder::STATUS_DOWNLOADING);
        $q->save();

        _error_log("downloadFile: start queue_id = {$queue_id}  url = {$url} pathFileName = {$obj->pathFileName}");

        $e = Encoder::getFromFileURI($url, $q->getStreamers_id());
        if (!empty($e['downloadedFileName']) && file_exists($e['downloadedFileName'])) {
            $obj->pathFileName = $e['downloadedFileName'];
            $q->setDownloadedFileName($obj->pathFileName);
            $q->save();
            $obj->error = false;
            _error_log("downloadFile: e['downloadedFileName'] = {$e['downloadedFileName']}");
            return $obj;
        }

        if (!empty($q->getVideoDownloadedLink())) {
            $videoURL = $q->getVideoDownloadedLink();

            $sourceStreamer = new Streamer($q->getStreamers_id());
            if (!isEncoderImportAllowed($videoURL, $sourceStreamer->getSiteURL())) {
                $obj->error = true;
                $obj->msg = 'This import address is not allowed.';
                _error_log('downloadFile: import source refused queue_id=' . intval($queue_id));
                self::setStatusError($queue_id, $obj->msg, true);
                return $obj;
            }
            if (isFTPURL($videoURL)) {
                require_once __DIR__ . '/FTPDownloader.php';
                FTPDownloader::copy($videoURL, $obj->pathFileName);
                $obj->error = !file_exists($obj->pathFileName);
            } else {

                $downloadWithPytubeFilename = '';
                if (self::isPythonAndPytubeInstalled() && isYouTubeUrl($videoURL)) {
                    $downloadWithPytubeFilename = 'video_download_' . $queue_id;
                    $response = self::downloadWithPytube($videoURL, $downloadWithPytubeFilename);
                    if (!$response->error && !file_exists($response->video)) {
                        _error_log("downloadFile: pytube reported success but {$response->video} does not exist, falling back to yt-dlp");
                        $response->error = true;
                    }
                }
                if (empty($downloadWithPytubeFilename) || $response->error) {
                    //begin youtube-dl downloading and symlink it to the video temp file
                    $response = static::getYoutubeDl($videoURL, $queue_id, $obj->pathFileName);
                    if (!empty($response)) {
                        _error_log("downloadFile:getYoutubeDl SUCCESS queue_id = {$queue_id}");
                        $obj->pathFileName = $response;
                        $obj->error = false;
                    } else {
                        _error_log("downloadFile:getYoutubeDl ERROR queue_id = {$queue_id}");
                        $obj->error = true;
                    }
                } else {
                    $obj->pathFileName =  "{$global['systemRootPath']}videos/pytube/{$downloadWithPytubeFilename}/video.mp4";
                }
            }
        } else {
            _error_log("downloadFile: not using getYoutubeDl");
            //symlink the downloaded file to the video temp file ($obj-pathFileName)
            if (strpos($url, "http") !== false) {
                //_error_log("downloadFile:strpos global['webSiteRootURL'] = {$global['webSiteRootURL']}");
                if (strpos($url, $global['webSiteRootURL']) === false) {
                    _error_log("downloadFile: keep the same URL");
                    $downloadedFile = $url;
                } else {
                    _error_log("downloadFile: this file was uploaded from file and thus is in the videos");
                    //this file was uploaded "from file" and thus is in the videos directory
                    $downloadedFile = substr($url, strrpos($url, '/') + 1);
                    $downloadedFile = $dstFilepath . $downloadedFile;
                }
            } else {
                _error_log("downloadFile: this file was a bulk encode and thus is on a local directory");
                //this file was a "bulk encode" and thus is on a local directory
                $downloadedFile = $url;
            }
            _error_log("downloadFile: downloadedFile = {$downloadedFile} | url = {$url}");

            $response = static::getVideoFile($url, $queue_id, $downloadedFile, $obj->pathFileName);
            $obj->error = empty(filesize($obj->pathFileName));
        }
        if ($obj->error == false && file_exists($obj->pathFileName)) {
            // An actual download can reuse a previous input path, even with identical file stats.
            VideoTier::forget($obj->pathFileName);
            //_error_log("downloadFile: success");
            $obj->msg = "We downloaded the file with success";
            $q->setDownloadedFileName($obj->pathFileName);
            $q->save();
        } else {
            $obj->error = true;
        }
        if ($obj->error) {
            $destination = "{$dstFilepath}{$filename}";
            //_error_log("downloadFile: error");
            $obj->msg = "Could not save file {$url} in $destination";
            // Note: Removed duplicate getYoutubeDl retry here since getYoutubeDl already
            // has multiple fallback strategies built-in. Double retry was causing excessive attempts.
        }
        _error_log("downloadFile: " . json_encode($obj));
        if (empty($obj->error)) {
            self::setDownloaded($queue_id, $obj->pathFileName);
        } else {
            self::setStatusError($queue_id, $obj->msg, 1);
        }
        return $obj;
    }

    private static function setDownloaded($queue_id, $filePath)
    {
        $encoder = new Encoder($queue_id);
        $msg = "Original filesize is " . humanFileSize(filesize($filePath));
        _error_log($msg);
        $encoder->setStatus(Encoder::STATUS_DOWNLOADED);
        $encoder->setStatus_obs($msg);
        $encoder->setDownloadedFileName($filePath);
        return $encoder->save();
    }

    public static function getYoutubeDl($videoURL, $queue_id, $destinationFile, $addOauthFromProvider = '')
    {
        global $global;
        $videoURL = str_replace("'", '', $videoURL);
        $videoURL = trim($videoURL);
        if (strpos($videoURL, "/") === 0) {
            if (!file_exists($videoURL)) {
                $videoURL2 = str_replace(' ', '-', $videoURL);
                if (file_exists($videoURL2)) {
                    $videoURL = $videoURL2;
                    return _rename($videoURL, $destinationFile) ? $destinationFile : $videoURL;
                } else {
                    _error_log("getYoutubeDl: Local file does not exists $videoURL " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
                    return false;
                }
            }
        }

        // Check if JavaScript runtime is available for YouTube downloads
        if (isYouTubeUrl($videoURL)) {
            $jsRuntime = self::checkJSRuntimeAvailable();
            if (!$jsRuntime['available']) {
                _error_log("getYoutubeDl: JavaScript runtime not available - " . $jsRuntime['error']);
                self::setStreamerLog($queue_id, "ERROR: JavaScript runtime required for YouTube. " . $jsRuntime['error'], Encoder::LOG_TYPE_ERROR);
                return false;
            }
            _error_log("getYoutubeDl: Using JavaScript runtime: {$jsRuntime['runtime']} at {$jsRuntime['path']}");
        }

        $videoURLEscaped = escapeshellarg($videoURL);
        $tmpfname = _get_temp_file('youtubeDl');
        $progressFile = "{$global['systemRootPath']}videos/{$queue_id}_tmpFile_downloadProgress.txt";

        $e = new Encoder($queue_id);
        $streamers_id = $e->getStreamers_id();

        // Define fallback strategies with different approaches
        $strategies = self::getYoutubeDlStrategies($addOauthFromProvider, $streamers_id, $tmpfname, $videoURLEscaped);

        $return_val = 1;
        $lastError = '';

        foreach ($strategies as $index => $strategy) {
            $strategyNum = $index + 1;
            $strategyName = $strategy['name'];
            $cmd = $strategy['cmd'];

            _error_log("getYoutubeDl: Strategy {$strategyNum} ({$strategyName}): {$cmd} progressFile={$progressFile}");
            self::setStreamerLog($queue_id, "Trying download strategy {$strategyNum}: {$strategyName}", Encoder::LOG_TYPE_INFO);

            exec($cmd . " 1> {$progressFile} 2>&1", $output, $return_val);

            if ($return_val === 0) {
                _error_log("getYoutubeDl: Strategy {$strategyNum} ({$strategyName}) SUCCESS");
                break;
            }

            $ytdlpError = self::getYtdlpErrorFromFile($progressFile);
            $lastError = $ytdlpError;
            _error_log("getYoutubeDl ERROR strategy {$strategyNum} ({$strategyName}): return_val={$return_val} error={$ytdlpError}");
            self::setStreamerLog($queue_id, "Strategy {$strategyNum} ({$strategyName}) failed: " . substr(redactPasswordsForLog($ytdlpError), 0, 200), Encoder::LOG_TYPE_ERROR);

            // Small delay between attempts to avoid rate limiting
            sleep(2);
        }

        // If all strategies failed, try with OAuth as last resort
        if ($return_val !== 0) {
            if (empty($addOauthFromProvider) && isYouTubeUrl($videoURL) && Encoder::streamerHasOauth('youtube', $streamers_id)) {
                _error_log("getYoutubeDl: All strategies failed, trying with OAuth");
                self::setStreamerLog($queue_id, "Trying OAuth authentication as last resort", Encoder::LOG_TYPE_INFO);
                return self::getYoutubeDl($videoURL, $queue_id, $destinationFile, 'youtube');
            } else {
                if (!empty($addOauthFromProvider)) {
                    _error_log("getYoutubeDl: ERROR OAuth already tried");
                }
                if (!isYouTubeUrl($videoURL)) {
                    _error_log("getYoutubeDl: ERROR not a youtube URL $videoURL");
                }
                if (!Encoder::streamerHasOauth('youtube', $streamers_id)) {
                    _error_log("getYoutubeDl: ERROR streamers_id does not have oauth streamers_id=$streamers_id");
                }
                self::setStreamerLog($queue_id, "All download strategies failed. Last error: " . $lastError, Encoder::LOG_TYPE_ERROR);
            }
            return false;
        }

        $file = $tmpfname . ".mp4";
        if (!file_exists($file)) {
            _error_log("getYoutubeDl: ERROR MP4 NOT FOUND {$file} ");
            $mkvFile = $tmpfname . ".mkv";
            if (file_exists($mkvFile)) {
                $file = $mkvFile;
            } else {
                _error_log("getYoutubeDl: ERROR MKV NOT FOUND {$mkvFile} ");
                $dl = static::getYoutubeDlProgress($queue_id);
                $file = $dl->filename;
            }
        }
        _error_log("getYoutubeDl: Copying [$file] to [$destinationFile] ");
        // instead of loading the whole file into memory to dump it into a new filename
        // the file is just symlinked
        ////// symlink($file, $destinationFile);
        ////// symlink not allowed without apache configuration
        return _rename($file, $destinationFile) ? $destinationFile : $file;
    }

    public static function getYoutubeDlProgress($queue_id)
    {
        global $global;
        $obj = new stdClass();
        $obj->filename = "";
        $obj->progress = 0;
        $obj->speed = '';
        $obj->eta = '';
        $obj->queue_id = $queue_id;
        $file = "{$global['systemRootPath']}videos/{$queue_id}_tmpFile_downloadProgress.txt";
        if (!file_exists($file) || filesize($file) > 5000000) {
            return $obj;
        }
        try {
            $text = url_get_contents($file);
        } catch (Exception $exc) {
            _error_log($exc->getMessage());
        }

        if (!empty($text)) {
            preg_match('/Merging formats into "([\/a-z0-9._]+)"/i', $text, $matches);
            if (!empty($matches[1])) {
                $obj->filename = $matches[1];
            }
            preg_match_all('/\[download\] +([0-9.]+)% of/', $text, $matches, PREG_SET_ORDER);
            //$m = end($matches);
            //$obj->progress = empty($m[1]) ? 0 : intval($m[1]);
            foreach ($matches as $m) {
                $obj->progress = empty($m[1]) ? 0 : intval($m[1]);
                if ($obj->progress == 100) {
                    break;
                }
            }
            // download speed + ETA (e.g. "[download]  42.1% of 50.00MiB at 2.50MiB/s ETA 00:12")
            // so the queue card can show live feedback while the file is still downloading.
            preg_match_all('/\[download\]\s+[0-9.]+%\s+of\s+.*?\s+at\s+(\S+)\s+ETA\s+(\S+)/i', $text, $dlMatches, PREG_SET_ORDER);
            if (!empty($dlMatches)) {
                $last = end($dlMatches);
                $obj->speed = $last[1];
                $obj->eta = $last[2];
            }
        }
        return $obj;
    }

    // GHSA-96v7-pc9h-f4w7: a remote source is checked against the job's own Streamer (downloadQueueSourceURL()).
    private static function downloadSourceURL($url, $destinationFile, $queue_id)
    {
        $job = new Encoder($queue_id);
        $streamer = new Streamer($job->getStreamers_id());
        return downloadQueueSourceURL($url, $destinationFile, $streamer->getSiteURL());
    }

    public static function getVideoFile($videoURL, $queue_id, $downloadedFile, $destinationFile)
    {
        // the file has already been downloaded
        // all that is needed to do is create a tempfile reference to the original
        // symlink($downloadedFile, $destinationFile);
        global $global;
        $arrContextOptions = array(
            "ssl" => array(
                "verify_peer" => false,
                "verify_peer_name" => false,
                "allow_self_signed" => true
            ),
        );
        $global['queue_id'] = $queue_id;
        $ctx = stream_context_create($arrContextOptions);
        /////whoops! apache has to be taught to use symlinks so this won't work
        _error_log("getVideoFile start($videoURL, $queue_id, $downloadedFile, $destinationFile)");
        $isBulkLocalFile = is_file($downloadedFile) && !preg_match('/^https?:\/\//i', $videoURL);
        if ($isBulkLocalFile) {
            // Bulk encoding must work on a copy. Moving the file here makes the
            // later temporary-file cleanup delete the user's original video.
            $transferred = copy($downloadedFile, $destinationFile, $ctx);
        } elseif (preg_match('/^https?:\/\//i', $downloadedFile)) {
            $transferred = self::downloadSourceURL($downloadedFile, $destinationFile, $queue_id);
        } else {
            $transferred = _rename($downloadedFile, $destinationFile);
        }
        if (!$transferred) {
            _error_log("getVideoFile error transferring [$downloadedFile] to [$destinationFile]");
            return false;
        }
        _error_log("getVideoFile done " . humanFileSize(filesize($destinationFile)));
        //copied from stream_contenxt_set_params
        // the file is already 100% downloaded by now
        $txt = "[download]  100% of all Bytes";
        // save this progress file
        $myfile = file_put_contents($global['systemRootPath'] . 'videos/' . $global['queue_id'] . '_tmpFile_downloadProgress.txt', $txt . PHP_EOL, FILE_APPEND | LOCK_EX);

        return $myfile;
    }

    public static function areDownloading($status = array())
    {
        if (empty($status)) {
            $status = array(Encoder::STATUS_DOWNLOADED, Encoder::STATUS_DOWNLOADING);
        }
        return self::getQueue($status);
    }

    public static function areEncoding()
    {
        //return self::getQueue($status = array(Encoder::STATUS_ENCODING, Encoder::STATUS_DOWNLOADING));
        return self::getQueue($status = array(Encoder::STATUS_ENCODING));
    }

    public static function areDownloaded()
    {
        return self::getQueue($status = array(Encoder::STATUS_DOWNLOADED));
    }
    public static function areTransferring()
    {
        return self::getQueue($status = array(Encoder::STATUS_TRANSFERRING));
    }

    public static function getQueue($status = array(), $streamers_id = 0)
    {
        global $global;
        if (empty($status)) {
            $status = array(Encoder::STATUS_ENCODING, Encoder::STATUS_DOWNLOADING);
        }

        $statusIn = implode("', '", $status);

        $sql = "SELECT SQL_NO_CACHE f.*, e.* FROM  " . static::getTableName() . " e "
            . " LEFT JOIN {$global['tablesPrefix']}formats f ON f.id = formats_id WHERE
            status IN ('{$statusIn}')";

        if (!empty($streamers_id)) {
            $sql .= " AND streamers_id = {$streamers_id} ";
        }

        $sql .= " ORDER BY
            CASE WHEN priority IS NULL THEN 1 ELSE 0 END ASC,
            priority ASC,
            e.id ASC ";
        //var_dump($sql);
        /**
         * @var array $global
         * @var object $global['mysqli']
         */
        $res = $global['mysqli']->query($sql);
        $results = [];
        if ($res) {
            while ($result = $res->fetch_assoc()) {
                $encoder = new Encoder($result['id']);
                $result['return_vars'] = json_decode($result['return_vars']);
                $s = new Streamer($result['streamers_id']);
                $result['streamer_site'] = $s->getSiteURL();
                $result['streamer_priority'] = $s->getPriority();
                $results[] = $result;
            }
        } else {
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $results;
    }

    /*
      static function isTransferring() {
      global $global;
      $sql = "SELECT f.*, e.* FROM  " . static::getTableName() . " e "
      . " LEFT JOIN {$global['tablesPrefix']}formats f ON f.id = formats_id WHERE status = 'transferring' ";

      $res = $global['mysqli']->query($sql);

      $sql .= " ORDER BY priority ASC, e.id ASC LIMIT 1";

      if ($res) {
      $result = $res->fetch_assoc();
      if (!empty($result)) {
      $result['return_vars'] = json_decode($result['return_vars']);
      $s = new Streamer($result['streamers_id']);
      $result['streamer_site'] = $s->getSiteURL();
      $result['streamer_priority'] = $s->getPriority();
      return $result;
      } else {
      return false;
      }
      } else {
      die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
      }
      return false;
      }
    */

    public static function getAllQueue()
    {
        global $global;
        $sql = "SELECT SQL_NO_CACHE f.*, e.* FROM  " . static::getTableName() . " e "
            . " LEFT JOIN {$global['tablesPrefix']}formats f ON f.id = formats_id WHERE "
            . "(status = '" . Encoder::STATUS_ENCODING . "' OR  "
            . "status = '" . Encoder::STATUS_DOWNLOADING . "' OR "
            . "status = '" . Encoder::STATUS_DOWNLOADED . "' OR "
            . "status = '" . Encoder::STATUS_QUEUE . "' OR "
            . "status = '" . Encoder::STATUS_ERROR . "') ";

        $sql .= " ORDER BY priority ASC, e.id ASC ";
        //_error_log($sql);
        /**
         * @var array $global
         * @var object $global['mysqli']
         */
        $res = $global['mysqli']->query($sql);
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['return_vars'] = json_decode($row['return_vars']);
                $s = new Streamer($row['streamers_id']);
                $row['streamer_site'] = $s->getSiteURL();
                $row['streamer_priority'] = $s->getPriority();
                $rows[] = $row;
            }
        } else {
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    public static function getFromFilename($filename)
    {
        global $global;
        $sql = "SELECT * FROM  " . static::getTableName() . " WHERE filename = '" . $global['mysqli']->real_escape_string($filename) . "' LIMIT 1 ";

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

    public static function getFromFileURI($fileURI, $streamers_id = 0)
    {
        global $global;
        if (intval($streamers_id) <= 0) {
            return false;
        }
        // A matching URL does not authorize sharing the retained input across Streamer accounts.
        $sql = "SELECT * FROM  " . static::getTableName() . " WHERE fileURI = '" . $global['mysqli']->real_escape_string($fileURI) . "' AND streamers_id = " . intval($streamers_id) . " LIMIT 1 ";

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

    public function isWorkerRunning()
    {
        $ppid = $this->getWorker_ppid();
        if (empty($ppid)) {
            return false;
        }

        exec("kill -0 " . $ppid, $output, $ppid_retval);
        if ($ppid_retval != 0) {
            return false;
        }

        $pid = $this->getWorker_pid();
        if (!is_numeric($pid)) {
            return false;
        }

        /*
         * We have a parent ($ppid != 0) but no child ($pid == 0)
         * when are between two formats.
         */
        if ($pid != 0) {
            exec("kill -0 " . $pid, $output, $pid_retval);
            if ($pid_retval != 0) {
                return false;
            }
        }
        return true;
    }

    // Callable from other classes (e.g. Format::exec()) so every code path that fails a job
    // goes through the same isUploadLimitMsg() guard and status_obs bookkeeping.
    // $notifyStreamer=false skips setStatus()/setStatus_obs()'s streamer-log side effect —
    // required when called FROM setStreamerLog()'s own failure handling, otherwise a log-send
    // timeout would recurse: setStreamerLog -> setStatusError -> setStatus -> setStreamerLog.
    public static function setStatusError($queue_id, $msg, $notifyIsDone = false, $notifyStreamer = true)
    {
        global $global;
        $q = new Encoder($queue_id);
        _error_log("setStatusError($queue_id, $msg, $notifyIsDone) isUploadLimitMsg status_obs=" . $q->getStatus_obs() . ' <=>' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        if (self::isUploadLimitMsg($q->getStatus_obs())) {
            return false;
        }

        $q->setStatus(Encoder::STATUS_ERROR, $notifyStreamer);
        $q->setStatus_obs($msg, $notifyStreamer);
        // retry_count is NOT bumped here: see requeueTransientErrors(), the single place that
        // increments it, so MAX_AUTO_RETRIES caps requeues no matter how this job got here.
        $saved = $q->save();

        if (!empty($notifyIsDone)) {
            $q->notifyVideoIsDone(1);
            execRun();
        }
        return $saved;
    }

    // Only these known-transient causes are eligible for auto-retry: network hiccups talking
    // to the streamer (timeout, DNS failure, connection refused/reset) or a 408/429/5xx HTTP
    // response. Everything else — bad credentials/config, ffmpeg errors, missing/corrupt source,
    // policy limits, or a message that explicitly says it should not be retried — is permanent.
    private static function isRetryableErrorMsg($msg)
    {
        if (empty($msg)) {
            return false; // no evidence this was transient, do not guess
        }
        if (stripos($msg, 'not retrying') !== false) {
            return false; // explicit permanent decision from the code that produced it
        }
        $retryablePatterns = [
            'timed out',
            'timeout',
            'could not resolve host',
            "couldn't resolve host",
            'name or service not known',
            'connection refused',
            'connection reset',
            'failed to connect',
            "couldn't connect to server",
            'http 408',
            'http 429',
            'http 502',
            'http 503',
            'http 504',
        ];
        foreach ($retryablePatterns as $pattern) {
            if (stripos($msg, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Preflight failed jobs, resume valid output, or use the legacy bounded retry path. */
    public static function requeueTransientErrors()
    {
        $rows = static::getAll(false, true); // errorOnly
        if (!is_array($rows)) {
            return 0;
        }
        $requeued = 0;
        $deadline = microtime(true) + 20;
        foreach ($rows as $row) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $encoder = new Encoder($row['id']);
            if ($encoder->recoverJobAutomatically()) {
                $requeued++;
                continue;
            }
            $vars = json_decode($encoder->getReturn_vars());
            if (!empty($vars->recovery) && empty($vars->recovery->legacy)) {
                continue;
            }
            $retryCount = intval($row['retry_count']);
            if ($retryCount >= self::MAX_AUTO_RETRIES) {
                continue;
            }
            if (!self::isRetryableErrorMsg($row['status_obs'])) {
                continue;
            }
            $modifiedTs = strtotime($row['modified']);
            if (empty($modifiedTs)) {
                continue;
            }
            $backoffMinutes = min(120, 5 * max(1, $retryCount));
            if ((time() - $modifiedTs) < ($backoffMinutes * 60)) {
                continue; // not due yet
            }
            $encoder = new Encoder($row['id']);
            $attempt = $retryCount + 1;
            _error_log("Encoder::requeueTransientErrors: auto-retrying id={$row['id']} attempt={$attempt}/" . self::MAX_AUTO_RETRIES . " after {$backoffMinutes}min backoff, previous error: {$row['status_obs']}");
            $encoder->setStatus(Encoder::STATUS_QUEUE);
            $encoder->setStatus_obs("Auto-retry attempt {$attempt}/" . self::MAX_AUTO_RETRIES . " after: " . $row['status_obs']);
            // Bump the counter here, and only here, so it reflects requeues actually performed.
            $encoder->setRetry_count($attempt);
            $encoder->save();
            $requeued++;
        }
        return $requeued;
    }

    protected function requestJobStatus($withCredentials = false)
    {
        $vars = json_decode($this->getReturn_vars());
        $streamer = new Streamer($this->getStreamers_id());
        return $streamer->getJobStatus($vars->videos_id ?? 0, $vars->video_id_hash ?? '', $withCredentials);
    }

    public static function getRecoveryMessage($code, $videosId = 0, $status = self::STATUS_ERROR)
    {
        if ($status !== self::STATUS_ERROR || $code === 'recovering_output') {
            return ''; // Show the worker's current error instead of hiding it behind an old retry state.
        }
        if ($code === 'transfer_too_large') {
            return self::getTransferErrorMessage((object) ['code' => $code], $videosId);
        }
        $messages = [
            'destination_deleted' => __('The destination video was deleted. Automatic recovery is impossible. Encoded files were kept.'),
            'destination_unavailable' => __('The destination is unavailable. Automatic recovery cannot continue with this job account. Files were kept.'),
            'destination_access_denied' => __('The job account cannot edit this video. Automatic recovery is blocked. Encoded files were kept.'),
            'authentication_required' => __('The site rejected the saved job authorization. Automatic recovery needs valid site access. Files were kept.'),
            'uploads_disabled' => __('Uploads are disabled for the job account. Automatic recovery is blocked. Encoded files were kept.'),
            'authentication_throttled' => __('Site login is temporarily rate limited. Recovery will retry automatically after a delay. Files were kept.'),
            'streamer_unavailable' => __('The site is temporarily unavailable. Recovery will retry automatically after a delay. Files were kept.'),
            'streamer_redirected' => __('The site answered with a redirect. Check the site URL configured in the Encoder (http/https, www) and any login/CSRF protection or proxy in front of the site.'),
            'output_missing' => __('The encoded output and original input are missing. This job cannot be recovered automatically.'),
            'conversion_failed' => __('FFmpeg could not produce valid output. See the conversion diagnostics. Files were kept.'),
            'output_corrupted' => __('Output validation failed and automatic re-encoding could not recover this job. Files were kept.'),
        ];
        return ((int) $videosId > 0 ? __('Video') . ' #' . (int) $videosId . ': ' : '') . ($messages[$code] ?? __('Recovery will retry automatically after a delay. Files were kept.'));
    }

    public function checkJobDestination()
    {
        $vars = json_decode($this->getReturn_vars());
        $streamersId = $this->getStreamers_id();
        if (empty($vars->videos_id)) {
            return (object) ['error' => false, 'code' => 'status_endpoint_unavailable'];
        }
        $response = $this->requestJobStatus(false);
        if (is_object($response) && ($response->code ?? '') === 'authentication_required') {
            // One fallback with this Streamer's saved credentials, never another site's or
            // the browser admin's account. A bad credential is not retried in a tight loop.
            $response = $this->requestJobStatus(true);
        }
        $known = ['ready', 'status_endpoint_unavailable', 'destination_deleted', 'destination_unavailable',
            'destination_access_denied', 'authentication_required', 'uploads_disabled',
            'authentication_throttled', 'streamer_unavailable', 'streamer_redirected'];
        if (!is_object($response) || !in_array($response->code ?? '', $known, true)) {
            $response = (object) ['error' => true, 'code' => 'streamer_unavailable'];
        }
        if ($response->code === 'ready' && (empty($response->video_id_hash)
            || !is_string($response->video_id_hash) || strlen($response->video_id_hash) > 4096)) {
            $response = (object) ['error' => true, 'code' => 'streamer_unavailable'];
        }
        if ($response->code === 'status_endpoint_unavailable') {
            return (object) ['error' => false, 'code' => $response->code];
        }
        if ($response->code === 'ready' && empty($response->error)) {
            if (!$this->load($this->getId()) || $this->getStreamers_id() != $streamersId
                || (int) (json_decode($this->getReturn_vars())->videos_id ?? 0) !== (int) $vars->videos_id) {
                return (object) ['error' => true, 'code' => 'job_changed', 'retryable' => true,
                    'msg' => 'The job changed while checking its destination. Retry after the current operation.'];
            }
            $vars = json_decode($this->getReturn_vars());
            foreach (['video_id_hash', 'encoderChunkToken'] as $key) {
                if (!empty($response->$key) && is_string($response->$key) && strlen($response->$key) <= 8192) {
                    $vars->$key = $response->$key;
                }
            }
            $vars->job_access_checked_at = time();
            if (isset($vars->recovery)) { $vars->recovery->terminal = false; }
            $this->setReturn_vars(json_encode($vars));
            $this->save();
            return $response;
        }
        $response->error = true;
        $response->retryable = in_array($response->code, ['authentication_throttled', 'streamer_unavailable'], true);
        $response->msg = self::getRecoveryMessage($response->code, $vars->videos_id);
        return $response;
    }

    public function setFailureDetails($stage, $message, $exitCode = null, $code = '')
    {
        $vars = json_decode($this->getReturn_vars());
        if (!is_object($vars)) { $vars = new stdClass(); }
        $vars->failure = (object) ['stage' => $stage, 'message' => encoderSubstrUtf8($message, 1600), 'exit_code' => $exitCode, 'code' => $code];
        $this->setReturn_vars(json_encode($vars));
    }

    private function recordRecovery($code, $terminal, $message, $legacy = false)
    {
        $vars = json_decode($this->getReturn_vars());
        if (!is_object($vars)) { $vars = new stdClass(); }
        $attempt = (int) ($vars->recovery->attempts ?? 0) + 1;
        $vars->recovery = (object) ['code' => $code, 'terminal' => $terminal, 'legacy' => $legacy,
            'attempts' => $attempt, 'next_attempt_at' => time() + min(7200, 300 * (2 ** min(5, $attempt - 1))),
            'message' => $message];
        $this->setReturn_vars(json_encode($vars));
        if (!$legacy) { $this->setStatus_obs($message, false); }
        $this->save();
    }

    public function recoverJobAutomatically()
    {
        if ($this->getStatus() !== self::STATUS_ERROR) { return false; }
        $vars = json_decode($this->getReturn_vars());
        if (!empty($vars->recovery->terminal) || (int) ($vars->recovery->next_attempt_at ?? 0) > time()) {
            return false;
        }
        $streamersId = $this->getStreamers_id();
        $destinationId = (int) ($vars->videos_id ?? 0);
        $destination = $this->checkJobDestination();
        if (!$this->load($this->getId()) || $this->getStatus() !== self::STATUS_ERROR
            || $this->getStreamers_id() != $streamersId
            || (int) (json_decode($this->getReturn_vars())->videos_id ?? 0) !== $destinationId) {
            return false;
        }
        if ($destination->code === 'status_endpoint_unavailable') {
            $this->recordRecovery($destination->code, false, '', true);
            return false; // Keep older, independently deployed Streamers working.
        }
        if (!empty($destination->error)) {
            $this->recordRecovery($destination->code, !$destination->retryable, $destination->msg);
            return false;
        }
        $vars = json_decode($this->getReturn_vars());
        if (($vars->failure->code ?? '') === 'transfer_too_large') {
            $this->recordRecovery('transfer_too_large', true, self::getRecoveryMessage('transfer_too_large', $vars->videos_id ?? 0));
            return false;
        }
        // A nonzero FFmpeg exit may leave a playable but incomplete file. Never transfer it
        // merely because ffprobe can read its duration.
        if (($vars->failure->stage ?? '') === 'encoding' && !empty($vars->failure->exit_code)
            && !in_array((int) $vars->failure->exit_code, [9, 15, 137, 143], true)
            && !self::isRetryableErrorMsg($vars->failure->message ?? '')) {
            $this->recordRecovery('conversion_failed', true, self::getRecoveryMessage('conversion_failed', $vars->videos_id ?? 0));
            return false;
        }
        $this->recordRecovery('recovering_output', false, 'Checking encoded output for automatic recovery...');
        try {
            $killedConversion = ($vars->failure->stage ?? '') === 'encoding' && !empty($vars->failure->exit_code);
            $result = $killedConversion ? ['error' => true, 'files' => []] : $this->startOutputResume();
            if (!empty($result['started'])) { return true; }
            // No usable output: a bounded retry can encode the retained source again.
            $input = $this->getDownloadedFileName();
            $source = $this->getFileURI();
            $hasInput = ($input && is_file($input))
                || (is_string($source) && (is_file($source) || preg_match('~^https?://~i', $source)));
            if (!$hasInput) {
                // A preflight failure can precede setDownloaded(), even though the job's
                // canonical input was already retained by an earlier download or upload.
                $format = new Format($this->getFormats_id());
                $cachedInput = self::getInputFilePath($this->getId(), $format->getExtension_from());
                $hasInput = is_file($cachedInput) && filesize($cachedInput) > 20;
            }
            if ($hasInput && $this->getRetry_count() < self::MAX_AUTO_RETRIES) {
                $this->setRetry_count($this->getRetry_count() + 1);
                $this->setStatus(self::STATUS_QUEUE, false);
                $this->setStatus_obs('No valid encoded output. Re-encoding the retained source automatically.', false);
                $this->save();
                return true;
            }
            $code = $hasInput || !empty($result['files']) ? 'output_corrupted' : 'output_missing';
            $this->recordRecovery($code, true, self::getRecoveryMessage($code, $vars->videos_id ?? 0));
        } catch (Throwable $error) {
            _error_log('Automatic recovery failed for job ' . $this->getId() . ' (' . get_class($error) . ')');
        }
        return false;
    }

    // True while requeueTransientErrors() will still retry this error by itself, so callers
    // such as EncoderMonitor can wait instead of reporting a failure that may recover.
    public static function isAutoRetryPending($status_obs, $retry_count)
    {
        return intval($retry_count) < self::MAX_AUTO_RETRIES && self::isRetryableErrorMsg($status_obs);
    }

    public function exec($cmd, &$output = array(), &$return_val = 0)
    {
        if (function_exists("pcntl_fork")) {
            // HLS preparation updates the same row through another Encoder instance.
            // Refresh before worker bookkeeping saves the entire object back to DB.
            if (!$this->load($this->getId())) {
                $return_val = 1;
                return;
            }
            if (($status = $this->getStatus()) != "encoding") {
                _error_log("id(" . $this->getId() . ") status(" . $status . ") abort");
                $return_val = 1;
                return;
            }
            switch ($pid = pcntl_fork()) {
                case -1:
                    $msg = "fork failed";
                    _error_log("id(" . $this->getId() . ") " . $msg);
                    self::setStatusError($this->getId(), $msg);
                    break;
                default:
                    $this->setWorker_pid($pid);
                    $this->save();
                    pcntl_wait($status);
                    if (pcntl_wifexited($status)) {
                        $return_val = pcntl_wexitstatus($status);
                    } else {
                        $return_val = 1;
                    }
                    if (pcntl_wifsignaled($status)) {
                        _error_log("id=(" . $this->getId() . "), process " . $pid . " got signal " . pcntl_wtermsig($status));
                    }
                    // Preserve updates made while the child ran; a removed queue row
                    // must not be recreated by the worker's completion save.
                    if ($this->load($this->getId())) {
                        $this->setWorker_pid(null);
                        $this->save();
                    }
                    break;
                case 0:
                    $argv = array("-c", $cmd);
                    $envp = array(
                        "PATH=" . getenv("PATH"),
                        "LD_LIBRARY_PATH=" . getenv("LD_LIBRARY_PATH")
                    );
                    if (false) {

                        function pnctl_strerror(int $errno): string { return ''; }

                        function pnctl_get_last_error(): int { return 0; }
                    }
                    pcntl_exec("/bin/sh", $argv, $envp);
                    _error_log("id=(" . $this->getId() . "), " . $cmd . " failed: " . pnctl_strerror(pnctl_get_last_error()));
                    exit(1);
                    break;
            }
        } else {
            exec(replaceFFMPEG($cmd), $output, $return_val);
        }

        return;
    }

    public function deleteQueue($notifyStreamer = false)
    {
        global $global;
        $worker_pid = $this->getWorker_pid();
        $worker_ppid = $this->getWorker_ppid();
        // Forward $notifyStreamer so a silent delete doesn't still write a streamer-log entry.
        self::setStatusError($this->getId(), "deleted from queue", false, $notifyStreamer);
        if (!empty($global['killWorkerOnDelete'])) {
            if (is_numeric($worker_pid) && $worker_pid > 0) {
                _error_log("deleteQueue kill {$worker_pid} line=" . __LINE__);
                exec("kill " . $worker_pid); // ignore result
            }
            if (is_numeric($worker_ppid) && $worker_ppid > 0) {
                _error_log("deleteQueue kill {$worker_ppid} line=" . __LINE__);
                exec("kill " . $worker_ppid); // ignore result
            }
        }
        if ($notifyStreamer) {
            $this->notifyVideoIsDone(1);
        }
    }

    private static function buildMetadataOnlyPostFields($format, Encoder $encoder, $resolution = '')
    {
        global $global;

        $videoDownloadedLink = $encoder->getVideoDownloadedLink();
        $title = '';
        if (empty($_POST['title'])) {
            $title = $encoder->getTitle();
        } elseif (!empty($_REQUEST['title'])) {
            $title = $_REQUEST['title'];
        } elseif (!empty($videoDownloadedLink)) {
            $_title = Encoder::getTitleFromLink($videoDownloadedLink, $encoder->getStreamers_id());
            $title = $_title['error'] ? '' : $_title['output'];
        }

        if (empty($_POST['description'])) {
            if (!empty($videoDownloadedLink)) {
                $description = $encoder->getDescriptionFromLink($videoDownloadedLink, $encoder->getStreamers_id());
            } else {
                $description = "";
            }
        } else {
            $description = $_POST['description'];
        }

        if (empty($_POST['categories_id'])) {
            $categories_id = 0;
        } else {
            $categories_id = $_POST['categories_id'];
        }

        $keep_encoding = !empty($global['progressiveUpload']);
        $postFields = array(
            'duration' => empty($_REQUEST['duration']) ? '' : $_REQUEST['duration'],
            'title' => $title,
            'first_request' => 1,
            'encoder_queue_id' => intval($encoder->getId()),
            'categories_id' => $categories_id,
            'format' => $format,
            'resolution' => $resolution,
            'videoDownloadedLink' => $videoDownloadedLink,
            'description' => $description,
            'downloadURL' => '',
            'chunkFile' => '',
            'encoderURL' => $global['webSiteRootURL'],
            'keepEncoding' => $keep_encoding ? "1" : "0",
        );

        if (!empty($encoder->override_status)) {
            $postFields['overrideStatus'] = $encoder->override_status;
        }

        if (!empty($_POST['usergroups_id'])) {
            $usergroups_id = $_POST['usergroups_id'];
            if (!is_array($usergroups_id)) {
                $usergroups_id = [$usergroups_id];
            }
            $count = 0;
            foreach ($usergroups_id as $value) {
                $postFields["usergroups_id[{$count}]"] = $value;
                $count++;
            }
        }

        return $postFields;
    }

    private static function getMetadataOnlyBootstrapContext(Encoder $encoder, $format, $return_vars = null, $resolution = '')
    {
        $context = [
            'encoder_id' => intval($encoder->getId()),
            'streamers_id' => intval($encoder->getStreamers_id()),
            'format' => $format,
            'resolution' => $resolution,
            'title' => $encoder->getTitle(),
            'fileURI' => $encoder->getFileURI(),
            'downloadedFileName' => $encoder->getDownloadedFileName(),
        ];

        if (is_object($return_vars)) {
            $context['videos_id'] = empty($return_vars->videos_id) ? 0 : intval($return_vars->videos_id);
            $context['video_id_hash'] = empty($return_vars->video_id_hash) ? '' : $return_vars->video_id_hash;
            $context['releaseDate'] = empty($return_vars->releaseDate) ? '' : $return_vars->releaseDate;
        }

        return $context;
    }

    private static function mergeVideoIdentifiersFromResponse($return_vars, $response, Encoder $encoder = null)
    {
        if (!is_object($return_vars)) {
            $return_vars = new stdClass();
        }
        if (!isset($return_vars->videos_id)) {
            $return_vars->videos_id = 0;
        }
        if (!isset($return_vars->video_id_hash)) {
            $return_vars->video_id_hash = '';
        }

        if (is_object($response) && !empty($response->response) && is_object($response->response)) {
            if (!empty($response->response->video_id)) {
                $return_vars->videos_id = $response->response->video_id;
            } elseif (!empty($response->response->videos_id)) {
                $return_vars->videos_id = $response->response->videos_id;
            }
            if (!empty($response->response->video_id_hash)) {
                $return_vars->video_id_hash = $response->response->video_id_hash;
            }
        }

        if (!empty($encoder)) {
            $savedReturnVars = json_decode($encoder->getReturn_vars());
            if (is_object($savedReturnVars)) {
                if (empty($return_vars->videos_id) && !empty($savedReturnVars->videos_id)) {
                    $return_vars->videos_id = $savedReturnVars->videos_id;
                }
                if (empty($return_vars->video_id_hash) && !empty($savedReturnVars->video_id_hash)) {
                    $return_vars->video_id_hash = $savedReturnVars->video_id_hash;
                }
                if (empty($return_vars->releaseDate) && !empty($savedReturnVars->releaseDate)) {
                    $return_vars->releaseDate = $savedReturnVars->releaseDate;
                }
            }
        }

        return $return_vars;
    }

    public function getNewVideosId($return_vars = null, $resolution = '')
    {
        $target = 'aVideoEncoder.json';

        $f = new Format($this->getFormats_id());
        $format = $f->getExtension();
        if (!is_object($return_vars)) {
            $savedReturnVars = json_decode($this->getReturn_vars());
            if (is_object($savedReturnVars)) {
                $return_vars = $savedReturnVars;
            }
        }
        $postFields = self::buildMetadataOnlyPostFields($format, $this, $resolution);
        _error_log("Encoder::getNewVideosId metadata-only bootstrap " . json_encode(self::getMetadataOnlyBootstrapContext($this, $format, $return_vars, $resolution)));
        self::setStreamerLog($this->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
        return self::sendToStreamer($target, $postFields, $return_vars, $this);
    }

    static function canDownloadNow()
    {

        $downloading = static::areDownloading();
        return empty($downloading);
    }

    static function canEncodeNow()
    {
        global $global;
        $concurrent = isset($global['concurrent']) ? intval($global['concurrent']) : 1;
        if (empty($concurrent) || $concurrent < 0) {
            $concurrent = 1;
        }
        $encoding = static::areEncoding();
        return count($encoding) < $concurrent;
    }

    /**
     * A PHP fatal error inside run() (for example a function from an extension missing in the CLI
     * PHP) left the job queued with no visible cause while the lock blocked the queue. Record the
     * cause on the job; it keeps its status and is retried automatically once the run lock expires.
     */
    private static function registerRunFatalHandler()
    {
        if (self::$runFatalHandlerRegistered) {
            return;
        }
        self::$runFatalHandlerRegistered = true;
        register_shutdown_function(function () {
            $error = error_get_last();
            if (empty(self::$runJobId) || empty($error)
                || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }
            _error_log('Encoder::run fatal error while processing job ' . self::$runJobId . ': ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line']);
            // Only the first line, without server paths, is shown to users.
            $cause = preg_replace('/\s+in\s+\S+:\d+.*$/s', '', strtok((string) $error['message'], "\n"));
            try {
                $encoder = new Encoder(self::$runJobId);
                if (in_array($encoder->getStatus(), [self::STATUS_DONE, self::STATUS_ERROR], true)) {
                    return;
                }
                $encoder->setStatus_obs('The Encoder stopped with a PHP error and will retry automatically: ' . $cause, false);
                $encoder->save();
            } catch (\Throwable $th) {
                _error_log('Encoder::run could not record the fatal error: ' . $th->getMessage());
            }
        });
    }

    public static function run($try = 0)
    {
        global $global, $advancedCustom;
        $maxTries = 4;
        $lockFile = sys_get_temp_dir() . '/encoder_run.' . md5($global['webSiteRootURL']) . '.lock';
        _error_log("Encoder::run start try={$try} lockFile={$lockFile}");

        // Check if the lock file exists
        if (file_exists($lockFile)) {
            $lockFileContent = file_get_contents($lockFile);
            $lockFileTime = intval($lockFileContent);

            // If the lock file is older than 300 seconds, remove it.
            // 300 s is enough headroom for a full metadata-only HTTP round-trip
            // plus download; the previous 3 s threshold was far too short and
            // allowed concurrent runs to slip past the guard.
            $timeOlder = time() - $lockFileTime;
            if ($timeOlder > 300) {
                unlink($lockFile);
            } else {
                _error_log("Encoder::run: Lock file exists, exiting to prevent duplicate run. [$timeOlder seconds Old] $lockFile");
                return false;
            }
        }

        // Create the lock file with the current time
        file_put_contents($lockFile, time());
        self::registerRunFatalHandler();
        //_error_log("Encoder::run: Lock file created $lockFile");

        if ($try > $maxTries) {
            _error_log("Encoder::run: Lock file deleted maxTries $lockFile");
            unlink($lockFile); // Remove the lock file before returning
            return false;
        }

        if (self::areDownloading(array(Encoder::STATUS_DOWNLOADING))) {
            _error_log("Encoder::run: Lock file deleted areDownloading $lockFile");
            //_error_log("You have a video downloading now, please wait ");
            unlink($lockFile); // Remove the lock file before returning
            return false;
        }

        $try++;
        // Auto-recover jobs that landed in STATUS_ERROR for a transient reason (e.g. a
        // failed transfer back to the streamer) before looking for the next job to run.
        self::requeueTransientErrors();
        $obj = new stdClass();
        $obj->error = true;
        $rows = static::areEncoding();
        $rowNext = static::getNext();
        $obj->hasNext = !empty($rowNext);
        _error_log('Encoder::run state canEncodeNow=' . (self::canEncodeNow() ? 'true' : 'false') . ' hasNext=' . (!empty($rowNext) ? 'true' : 'false') . ' encodingCount=' . count($rows) . ' nextId=' . (!empty($rowNext['id']) ? intval($rowNext['id']) : 0));
        if (self::canEncodeNow()) {
            if (empty($rowNext)) {
                $obj->msg = "There is no file on queue";
                _error_log('Encoder::run exit: there is no file on queue');
            } else {
                $encoder = new Encoder($rowNext['id']);
                self::$runJobId = intval($encoder->getId());
                $return_vars = json_decode($encoder->getReturn_vars());
                if (empty($return_vars->videos_id)) {
                    _error_log("Encoder::run: videos_id empty for encoder_id={$encoder->getId()}, calling getVideosId to bootstrap from streamer");
                    $return_vars = Encoder::getVideosId($encoder->getId());
                    _error_log("Encoder::run: getVideosId returned videos_id=" . intval($return_vars->videos_id));
                    $encoder = new Encoder($encoder->getId()); // re-read after getVideosId persists return_vars to DB
                }
                $destination = $encoder->checkJobDestination();
                if (!empty($destination->error)) {
                    $encoder->setStatus(self::STATUS_ERROR, false);
                    $encoder->recordRecovery($destination->code, !$destination->retryable, $destination->msg);
                    @unlink($lockFile);
                    return static::run(0);
                }
                $return_vars = json_decode($encoder->getReturn_vars());
                $encoder->setStatus_obs("Started at " . date("Y-m-d H:i:s"));
                $encoder->save();
                $objFile = static::downloadFile($encoder->getId());
                if ($objFile->error && !self::canEncodeNow() && !self::canDownloadNow()) {
                    if (!self::canEncodeNow()) {
                        $msg = "Encoder::run: There are something encoding now ";
                        _error_log($msg);
                    }
                    if (!self::canDownloadNow()) {
                        $msg = "Encoder::run: There is something downloading now " . json_encode($objFile);
                        _error_log($msg);
                        $encoder->setStatus(Encoder::STATUS_QUEUE);
                        $encoder->setStatus_obs($msg);
                        $encoder->save();
                        unlink($lockFile); // Remove the lock file before returning
                        return false;
                    } else if ($try <= $maxTries) {
                        $msg = "Encoder::run: Trying again: [$try] => Could not download the file " . json_encode($objFile);
                        _error_log($msg);
                        $encoder->setStatus(Encoder::STATUS_QUEUE);
                        $encoder->setStatus_obs($msg);
                        $encoder->save();
                        unlink($lockFile); // Remove the lock file before returning
                        return self::run($try);
                    } else {
                        $msg = "Encoder::run: Max tries reached {$objFile->msg}";
                        _error_log($msg);
                        $obj->msg = $objFile->msg;
                        self::setStatusError($rowNext['id'], $msg);
                        unlink($lockFile); // Remove the lock file before returning
                        return false;
                    }
                } elseif (!$objFile->error && !empty($return_vars->videos_id)) {
                    $encoder->setStatus(Encoder::STATUS_ENCODING);
                    $encoder->save();
                    self::run(0);
                    self::initStages(self::estimateTotalStages($encoder, $objFile->pathFileName));
                    $response = self::sendImages($objFile->pathFileName, $return_vars, $encoder);
                    if (!empty($response->error)) {
                        // Thumbnails/GIF/WEBP previews are supplementary, not required to deliver
                        // the encoded video — log and keep going instead of aborting the whole job
                        // over a slow/failed image upload (this used to wait up to 2h then error out).
                        _error_log("Encoder::run: sendImages failed, continuing without preview images: " . json_encode(@$response->msg));
                    }
                    $code = new Format($encoder->getFormats_id());
                    $resp = $code->run($objFile->pathFileName, $encoder->getId());
                    if (!empty($resp->error)) {
                        if (empty($resp->code) && empty($resp->addInQueueAgain)) {
                            _error_log("Encoder::run: Encoder Run the code is empty: " . json_encode($resp));
                            unlink($lockFile); // Remove the lock file before returning
                            return false;
                        } else if ($resp->error === -1) {
                            unlink($lockFile); // Remove the lock file before returning
                            return false;
                        } else if (!empty($resp->addInQueueAgain) && $try < 4) {
                            $msg = "Encoder::run: Trying again: [$try] => Execute code error 1 " . json_encode($resp->msg) . " \n Code: {$resp->code}";
                            _error_log($msg);
                            $encoder->setStatus(Encoder::STATUS_QUEUE);
                            $encoder->setStatus_obs($msg);
                            $encoder->save();
                            unlink($lockFile); // Remove the lock file before returning
                            return static::run($try);
                        } else {
                            $obj->msg = !empty($resp->msg) ? (string) $resp->msg : 'FFmpeg failed without an error description. Check the job progress log.';
                            $encoder->load($encoder->getId());
                            $encoder->setFailureDetails($resp->error_stage ?? 'encoding', $obj->msg, $resp->exit_code ?? null);
                            $encoder->save();
                            _error_log("Encoder::run: Encoder Run: " . json_encode($obj));
                            self::setStatusError($encoder->getId(), $obj->msg);
                            unlink($lockFile); // Remove the lock file before returning
                            return false;
                        }
                    } else {
                        if ($encoder->getFormats_id() == 6) {
                            self::sendSpectrumFromMP3($objFile->pathFileName, $return_vars, $encoder);
                        }
                        $obj->error = false;
                        $obj->msg = $resp->code;
                        $response = $encoder->send();
                        if (!$response->error) {
                            $encoder->setStatus(Encoder::STATUS_DONE);
                            $config = new Configuration();
                            if (!empty($config->getAutodelete())) {
                                $encoder->delete();
                            } else {
                                _error_log("Encoder::run: Autodelete Not active");
                            }
                            $encoder->notifyVideoIsDone();
                            $encoder->save();
                        } else {
                            $msg = "Encoder::run: Send message error = " . $response->msg;
                            _error_log($msg);
                            if (!self::isUploadLimitMsg($encoder->getStatus_obs())) {
                                self::setStatusError($encoder->getId(), $response->msg, 1);
                            }
                            unlink($lockFile); // Remove the lock file before returning
                            return false;
                        }
                    }
                } else {
                    $errorMsg = array();
                    $setError = false;
                    if ($objFile->error && !empty($objFile->msg)) {
                        $errorMsg[] = $objFile->msg;
                    } else {
                        $errorMsg[] = 'objFile no error ' . json_encode($objFile);
                    }
                    if (empty($return_vars->videos_id)) {
                        $errorMsg[] = 'return_vars->videos_id is empty';
                        $obj = Encoder::getVideosId($rowNext['id']);
                        if (empty($obj->videos_id)) {
                            $errorMsg[] = 'We could not get videos_id check the streamer logs';
                            self::setStatusError($encoder->getId(), "We could not get videos_id check the streamer logs", 1);
                            _error_log("Encoder::run: Lock file deleted getVideosId $lockFile");
                            unlink($lockFile); // Remove the lock file before returning
                            return false;
                        }
                    } else {
                        $errorMsg[] = 'videos_id = ' . $return_vars->videos_id;
                    }
                    if (!self::canEncodeNow()) {
                        $setError = false;
                        $errorMsg[] = 'Something is encoding now';
                    } else {
                        $errorMsg[] = 'There is nothing encoding';
                    }
                    if (self::areDownloading()) {
                        $setError = false;
                        $errorMsg[] = 'Something is downloading now';
                    } else {
                        $errorMsg[] = 'There is nothing downloading';
                    }
                    _error_log("try [{$try}] " . implode(', ', $errorMsg) . ' ' . json_encode($return_vars));
                    if ($setError) {
                        self::setStatusError($encoder->getId(), "try [{$try}] ", 1);
                    }
                    _error_log("Encoder::run: Lock file deleted setError $lockFile");
                    unlink($lockFile); // Remove the lock file before returning
                    return false;
                }
                @unlink($lockFile); // Remove the lock file before returning
                return static::run(0);
            }
        } else {
            if ($obj->hasNext) {
                $rowsDownloading = static::areDownloading();
                $obj->rowsDownloading = !empty($rowsDownloading);
                _error_log('Encoder::run cannot encode now. rowsDownloading=' . ($obj->rowsDownloading ? 'true' : 'false') . ' nextId=' . intval($rowNext['id']));
                if (!$obj->rowsDownloading) {
                    $obj->nextId = $rowNext['id'];
                    $objFile = static::downloadFile($rowNext['id']);
                }
            }
            $msg = (count($rows) == 1) ? "The file " : "The files ";
            for ($i = 0; $i < count($rows); $i++) {
                $row = $rows[$i];
                $msg .= "[{$row['id']}] {$row['filename']}";
                if (count($rows) > 1 && $i < count($rows) - 1) {
                    $msg .= ", ";
                }
            }
            $msg .= (count($rows) == 1) ? " is encoding" : " are encoding";
            $obj->msg = $msg;
            _error_log('Encoder::run exit: ' . $msg);
        }
        //_error_log("Encoder::run: Lock file deleted $lockFile");
        // Remove the lock file before returning
        unlink($lockFile);
        return $obj;
    }


    protected function notifyVideoIsDone($fail = 0)
    {
        global $global;
        $obj = new stdClass();
        $obj->error = true;
        $return_vars = json_decode($this->getReturn_vars());
        if (!empty($return_vars->videos_id)) {
            $target = "objects/aVideoEncoderNotifyIsDone.json.php";
            _error_log("AVideo-Encoder sending confirmation to {$target}");
            $postFields = array(
                'fail' => $fail
            );

            if (!empty($this->override_status)) {
                $postFields['overrideStatus'] = $this->override_status;
            }
            self::setStreamerLog($this->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
            $obj = self::sendToStreamer($target, $postFields, $return_vars, $this);
        }

        return $obj;
    }

    private function multiResolutionSend($resolution, $format, $return_vars)
    {
        global $global;
        _error_log("Encoder::multiResolutionSend($resolution, $format, {$return_vars->videos_id})");
        $file = self::getTmpFileName($this->id, $format, $resolution);
        $r = static::sendFileChunk($file, $return_vars, $format, $this, $resolution);
        return $r;
    }

    private static function getTmpFileBaseName($encoder_queue_id)
    {
        global $global;

        $encoder = new Encoder($encoder_queue_id);
        $streamers_id = $encoder->getStreamers_id();

        if (empty($streamers_id)) {
            _error_log("getTmpFileBaseName($encoder_queue_id): Empty streamers ID " . json_encode(debug_backtrace()));
            return false;
        }
        if (!empty($resolution)) {
            $resolution = "_{$resolution}";
        }

        $file = $global['systemRootPath'] . "videos/avideoTmpFile_{$encoder_queue_id}_streamers_id_{$streamers_id}_";
        return $file;
    }

    public static function getTmpFileName($encoder_queue_id, $format, $resolution = '')
    {
        global $global;
        $baseName = self::getTmpFileBaseName($encoder_queue_id);
        if (empty($baseName)) {
            return false;
        }
        $file = "{$baseName}{$resolution}.{$format}";
        return $file;
    }

    // Called before re-queuing a job so a retry always re-encodes from scratch instead of
    // re-sending whatever per-resolution output files (good or stale/invalid) are still on
    // disk from the previous attempt. Does NOT touch the already-downloaded source file
    // ({id}_tmpFile.*) so a retry doesn't have to re-download it.
    public static function deleteEncodedOutputFiles($encoder_queue_id)
    {
        $files = self::getTmpFiles($encoder_queue_id);
        foreach ($files as $file) {
            _error_log("Encoder::deleteEncodedOutputFiles($encoder_queue_id): removing $file");
            if (is_dir($file)) {
                rrmdir($file);
            } else {
                @unlink($file);
            }
        }
        return count($files);
    }

    public static function getTmpFiles($encoder_queue_id)
    {
        global $global;
        $baseName = self::getTmpFileBaseName($encoder_queue_id);
        if (empty($baseName)) {
            return array();
        }

        $files = glob("{$baseName}*");

        $hlsZipFile = Encoder::getTmpFileName($encoder_queue_id, 'zip', "converted");
        //$hlsZipFile = $global['systemRootPath'] . "videos/{$encoder_queue_id}_tmpFile_converted.zip";
        if (file_exists($hlsZipFile)) {
            $files[] = $hlsZipFile;
        }
        return $files;
    }

    public static function getAllFilesInfo($encoder_queue_id)
    {
        $files = Encoder::getTmpFiles($encoder_queue_id);
        $info = [];
        foreach ($files as $file) {
            $info[] = getFileInfo($file);
        }
        return $info;
    }

    public function recheckOutputFiles()
    {
        $result = ['error' => true, 'msg' => 'No encoded output files were found.', 'files' => []];
        if (!in_array($this->getStatus(), [self::STATUS_ERROR, self::STATUS_DONE], true)) {
            $result['msg'] = 'Wait until this job has stopped before checking its output.';
            return $result;
        }

        $extensions = array_merge(self::AUDIO_EXTENSIONS, ['mp4', 'webm', 'm4a', 'm3u8', 'zip']);
        foreach (array_unique(self::getTmpFiles($this->getId())) as $file) {
            $name = basename($file);
            if (is_dir($file)) {
                // The ZIP check below already resolves to this HLS playlist.
                if (is_file($file . '.zip')) {
                    continue;
                }
                $file .= '/index.m3u8';
                $name .= '/index.m3u8';
            }
            if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $extensions, true)) {
                continue;
            }
            $duration = is_file($file) && filesize($file) > 0 ? self::getDurationFromFile($file) : 'EE:EE:EE';
            $decodeError = $duration !== 'EE:EE:EE' && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'zip'
                && Format::videoFileHasErrors($file);
            $result['files'][] = [
                'name' => $name,
                'duration' => $duration === 'EE:EE:EE' ? null : $duration,
                'error' => $duration === 'EE:EE:EE' || $decodeError
            ];
        }
        if (!empty($result['files'])) {
            $result['error'] = in_array(true, array_column($result['files'], 'error'), true);
            $result['msg'] = $result['error']
                ? 'One or more output files are missing, corrupted, or failed decoding. Check the validation diagnostics.'
                : 'Output files passed the duration check. No re-encoding was performed.';
        }
        return $result;
    }

    public function verify()
    {
        $streamers_id = $this->getStreamers_id();
        if (empty($streamers_id)) {
            _error_log("encoder:verify streamer id is empty");
            return false;
        }

        $streamer = new Streamer($streamers_id);

        if (empty($streamer->getSiteURL())) {
            _error_log("encoder:verify sire URL is empty streamers_id={$streamers_id}");
            return false;
        }

        return $streamer->verify();
    }

    private function openOutputResumeLock()
    {
        global $global;
        return fopen(sys_get_temp_dir() . '/encoder_resume.' . md5($global['systemRootPath']) . '.' . intval($this->getId()) . '.lock', 'c');
    }

    private function hasTransferredOutput()
    {
        $vars = json_decode($this->getReturn_vars());
        return !empty($vars->videos_id) && isset($vars->output_transfer->videos_id, $vars->output_transfer->streamers_id, $vars->output_transfer->formats_id)
            && (int) $vars->output_transfer->videos_id === (int) $vars->videos_id
            && (int) $vars->output_transfer->streamers_id === (int) $this->getStreamers_id()
            && (int) $vars->output_transfer->formats_id === (int) $this->getFormats_id();
    }

    protected function dispatchOutputResume()
    {
        global $global;
        return execAsync(escapeshellarg(getPHP()) . ' -f ' . escapeshellarg($global['systemRootPath'] . 'view/resumeOutput.php') . ' -- ' . intval($this->getId()));
    }

    public function startOutputResume()
    {
        $lock = $this->openOutputResumeLock();
        if (!$lock) {
            throw new RuntimeException('Could not lock the output transfer.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return ['error' => true, 'msg' => 'This output transfer is already running.', 'files' => []];
        }
        $claimed = false;
        try {
            if (!$this->load($this->getId())) {
                throw new RuntimeException('Queue item not found.');
            }
            $result = $this->recheckOutputFiles();
            if ($result['error']) {
                return $result;
            }
            $hls = in_array((int) $this->getFormats_id(), [29, 30], true);
            if ($hls) {
                $playlist = substr(self::getTmpFileName($this->getId(), 'zip'), 0, -4) . '/index.m3u8';
                if (!is_file($playlist) || self::getDurationFromFile($playlist) === 'EE:EE:EE') {
                    return ['error' => true, 'msg' => 'The HLS playlist is missing or corrupted.', 'files' => $result['files']];
                }
            }
            $this->setStatus($hls && !$this->hasTransferredOutput() ? self::STATUS_PACKING : self::STATUS_TRANSFERRING, false);
            $this->setStatus_obs('Output verified. Preparing transfer without re-encoding...', false);
            // A failed manual transfer must not enter the automatic re-encoding queue.
            $this->setRetry_count(self::MAX_AUTO_RETRIES);
            $this->setWorker_ppid(0);
            if (!$this->save()) {
                throw new RuntimeException('Could not save the output transfer.');
            }
            $claimed = true;
            $pid = $this->dispatchOutputResume();
            if (!ctype_digit((string) $pid) || intval($pid) < 1) {
                throw new RuntimeException('Could not start the output transfer.');
            }
            $this->setWorker_ppid((int) $pid);
            if (!$this->save()) {
                throw new RuntimeException('Could not save the output worker.');
            }
            $result['started'] = true;
            $result['msg'] = 'Output verified. Packing and transfer will continue without re-encoding.';
            return $result;
        } catch (Throwable $error) {
            if ($claimed && $this->load($this->getId())) {
                $this->setStatus(self::STATUS_ERROR, false);
                $this->setStatus_obs('Could not start the output transfer. Use Recheck to retry.', false);
                $this->save();
            }
            throw $error;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // Only recognize controlled diagnostics. Older sites may include credentials in msg;
    // use their known prefix for classification but never display their response verbatim.
    public static function getTransferErrorCode($result, $depth = 0)
    {
        if (!is_object($result) || $depth > 6) {
            return '';
        }
        $codes = ['destination_unavailable', 'streamer_access_denied', 'completion_in_progress',
            'completion_failed', 'transfer_timeout', 'transfer_connection_failed', 'transfer_too_large',
            'streamer_unavailable', 'invalid_streamer_response', 'output_missing', 'output_corrupted'];
        if (isset($result->code) && in_array($result->code, $codes, true)) {
            return $result->code;
        }
        foreach ($result->sends ?? [] as $send) {
            if (!empty($send->error) && ($code = self::getTransferErrorCode($send, $depth + 1))) {
                return $code;
            }
        }
        if (isset($result->response) && ($code = self::getTransferErrorCode($result->response, $depth + 1))) {
            return $code;
        }
        $message = isset($result->msg) && is_string($result->msg) ? $result->msg : '';
        if (strpos($message, 'Permission denied to edit a video') === 0) {
            return 'destination_unavailable';
        }
        if (strpos($message, 'Permission denied to receive a file') === 0
            || strpos($message, 'Permission denied to Notify Done') === 0) {
            return 'streamer_access_denied';
        }
        if ($message === 'Corrupted output') {
            return 'output_corrupted';
        }
        if (!empty($result->curl_errno)) {
            return (int) $result->curl_errno === 28 ? 'transfer_timeout' : 'transfer_connection_failed';
        }
        $http = (int) ($result->http_code ?? 0);
        if ($http === 413) {
            return 'transfer_too_large';
        }
        if ($http === 401 || $http === 403) {
            return 'streamer_access_denied';
        }
        if ($http >= 500) {
            return 'streamer_unavailable';
        }
        if (isset($result->response_raw) && !is_object($result->response ?? null)) {
            return 'invalid_streamer_response';
        }
        return '';
    }

    public static function isTransferRejected($result)
    {
        return in_array(self::getTransferErrorCode($result), ['destination_unavailable', 'streamer_access_denied'], true);
    }

    public static function getTransferErrorMessage($result, $videos_id = 0, $completion = false)
    {
        $messages = [
            'destination_unavailable' => 'Destination video removed or this account cannot edit it. Check its link and account permissions on the site before Recheck.',
            'streamer_access_denied' => 'Site refused access. Renew the account access in the encoder and check upload permissions before Recheck.',
            'completion_in_progress' => 'Site is still processing storage and completion. Wait, then use Recheck to request confirmation again.',
            'completion_failed' => 'Site received the files but could not finish processing. Check storage and completion logs, then use Recheck.',
            'transfer_timeout' => $completion
                ? 'Timed out waiting for completion. Processing may still be running; wait, then use Recheck for confirmation.'
                : 'Timed out during transfer. Check the connection and site logs, then use Recheck.',
            'transfer_connection_failed' => 'Could not communicate with the site. Check connection and site availability, then use Recheck.',
            'transfer_too_large' => 'Request exceeds an upload size limit (HTTP 413). Check site and proxy upload limits before Recheck.',
            'streamer_unavailable' => 'Site returned a server error (HTTP 5xx). Check site logs and availability, then use Recheck.',
            'invalid_streamer_response' => 'Site returned an empty or invalid response. Check site and proxy logs, then use Recheck.',
            'output_missing' => 'An encoded output file is missing. Check encoder files; re-encoding may be necessary.',
            'output_corrupted' => 'An encoded output file failed validation. Use Recheck; re-encode if validation still fails.'
        ];
        $code = self::getTransferErrorCode($result);
        $message = $messages[$code] ?? ($completion
            ? 'The site did not confirm completion. Check the site logs, then use Recheck.'
            : 'Transfer failed without a recognized cause. Check the encoder and site logs, then use Recheck.');
        // status_obs stores at most 200 bytes; keep the ID, cause and next step visible.
        return ((int) $videos_id > 0 ? 'Video #' . (int) $videos_id . ': ' : '') . $message . ' Output files were kept.';
    }

    public function resumeOutputTransfer()
    {
        $lock = $this->openOutputResumeLock();
        if (!$lock || !flock($lock, LOCK_EX)) {
            if ($lock) {
                fclose($lock);
            }
            throw new RuntimeException('Could not lock the output transfer.');
        }
        $failureMessage = 'Packing failed. Output files were kept; use Recheck to retry.';
        $failureStage = 'packing';
        $failureCode = '';
        try {
            // Wait for the web request to persist the child PID before proceeding.
            if (!$this->load($this->getId()) || $this->getWorker_ppid() !== getmypid()
                || !in_array($this->getStatus(), [self::STATUS_PACKING, self::STATUS_TRANSFERRING], true)) {
                return false;
            }
            $alreadyTransferred = $this->hasTransferredOutput();
            if (!$alreadyTransferred && in_array((int) $this->getFormats_id(), [29, 30], true)) {
                $zipFile = self::getTmpFileName($this->getId(), 'zip');
                $zip = new ZipArchive();
                $zipReady = is_file($zipFile) && $zip->open($zipFile, ZipArchive::CHECKCONS) === true;
                if ($zipReady) {
                    $zip->close();
                } else {
                    $this->setStatus_obs('Compressing HLS output into a zip package...', false);
                    $this->save();
                    zipDirectory(substr($zipFile, 0, -4));
                    clearstatcache(true, $zipFile);
                    if (!is_file($zipFile) || $zip->open($zipFile, ZipArchive::CHECKCONS) !== true) {
                        throw new RuntimeException('Could not create the HLS package.');
                    }
                    $zip->close();
                }
            }
            $this->setStatus(self::STATUS_TRANSFERRING, false);
            $this->setStatus_obs($alreadyTransferred ? 'Files already received. Waiting for the site to finish storage and confirm completion...' : 'Transferring verified output without re-encoding...', false);
            $this->save();
            $failureMessage = 'Transfer failed. Output files were kept; use Recheck to retry.';
            $failureStage = 'transfer';
            if (!$alreadyTransferred) {
                $response = $this->send(false);
                if (!empty($response->error)) {
                    $vars = json_decode($this->getReturn_vars());
                    $failureMessage = self::getTransferErrorMessage($response, $vars->videos_id ?? 0);
                    $failureCode = self::getTransferErrorCode($response);
                    throw new RuntimeException($failureMessage);
                }
                $vars = json_decode($this->getReturn_vars());
                if (!empty($vars->videos_id)) {
                    $vars->output_transfer = (object) ['videos_id' => (int) $vars->videos_id,
                        'streamers_id' => (int) $this->getStreamers_id(), 'formats_id' => (int) $this->getFormats_id()];
                    $this->setReturn_vars(json_encode($vars));
                }
                $this->setStatus_obs('Files already received. Waiting for the site to finish storage and confirm completion...', false);
                $this->save();
            }
            $failureMessage = 'The site did not confirm completion. Output files were kept; use Recheck to retry.';
            $failureStage = 'completion';
            $confirmation = $this->notifyVideoIsDone();
            if (!isset($confirmation->error) || $confirmation->error) {
                $vars = json_decode($this->getReturn_vars());
                $failureMessage = self::getTransferErrorMessage($confirmation, $vars->videos_id ?? 0, true);
                $failureCode = self::getTransferErrorCode($confirmation);
                throw new RuntimeException($failureMessage);
            }
            if ($this->load($this->getId())) {
                $this->setStatus(self::STATUS_DONE, false);
                $this->setStatus_obs('Transfer completed without re-encoding.', false);
                $this->save();
                $config = new Configuration();
                if (!empty($config->getAutodelete())) {
                    $this->delete();
                }
            }
            return true;
        } catch (Throwable $error) {
            _error_log('Output resume failed for encoder ' . $this->getId() . ': ' . $error->getMessage());
            if ($this->load($this->getId())) {
                $this->setStatus(self::STATUS_ERROR, false);
                $this->setStatus_obs($failureMessage, false);
                $this->setFailureDetails($failureStage, $failureMessage, null, $failureCode);
                $this->save();
            }
            return false;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function send($finalize = true)
    {
        global $global;
        $formatId = $this->getFormats_id();
        $f = new Format($formatId);
        $order_id = $f->getOrder();
        $return_vars = json_decode($this->getReturn_vars());
        $videos_id = (!empty($return_vars->videos_id) ? $return_vars->videos_id : 0);
        $return = new stdClass();
        $return->sends = [];
        $return->formats_id = $this->getFormats_id();
        $return->error = false;
        $return->original_videos_id = $videos_id;
        $return->videos_id = 0;

        $this->setStatus(Encoder::STATUS_TRANSFERRING);
        $this->save();
        _error_log("Encoder::send() order_id=$order_id");

        /**
         * @var array $global
         */
        if (in_array($order_id, $global['multiResolutionOrder'])) {
            _error_log("Encoder::send() multiResolutionOrder");
            if (in_array($order_id, $global['sendAll'])) {
                $files = self::getTmpFiles($this->id);
                // Sort by file size ascending: send small files (MP3, 480p) first so they are safely
                // transferred before the large 1080p transfer begins. A 1080p download can take
                // 30+ minutes; if something cleans up tmp files during that wait the smaller files
                // would already be on the streamer.
                usort($files, function ($a, $b) {
                    $sa = file_exists($a) ? filesize($a) : 0;
                    $sb = file_exists($b) ? filesize($b) : 0;
                    return $sa - $sb;
                });
                _error_log("Encoder::send() multiResolutionOrder sendAll found (" . count($files) . ") files (sorted by size asc): " . implode(', ', array_map(function($f){ return basename($f) . '(' . (file_exists($f) ? round(filesize($f)/1048576) . 'MB' : 'MISSING') . ')'; }, $files)));
                foreach ($files as $file) {
                    if (is_dir($file)) {
                        continue;
                    }
                    $format = pathinfo($file, PATHINFO_EXTENSION);
                    preg_match('/([^_]+).' . $format . '$/', $file, $matches);
                    $resolution = @$matches[1];
                    if ($resolution == 'converted' || $resolution == 'converted.mp4' || $resolution == 'autoConverted') {
                        $resolution = '';
                    }
                    if ($resolution == 'converted.mp4palette') {
                        continue;
                    }
                    // A tmp file created by an older/buggy code path (e.g. tagged with the raw
                    // source height instead of a valid bucket) will never be accepted by the site
                    // and would otherwise fail this job forever on every retry - discard it instead.
                    if (is_numeric($resolution) && !in_array((int) $resolution, Format::getAvailableResolutions(), true)) {
                        _error_log("Encoder::send() multiResolutionOrder sendAll resolution($resolution) is not a valid site resolution, deleting stale file ($file) and skipping");
                        @unlink($file);
                        continue;
                    }
                    $fileExistsNow = file_exists($file);
                    _error_log("Encoder::send() multiResolutionOrder sendAll resolution($resolution) ($file) exists=" . ($fileExistsNow ? 'yes' : 'NO - FILE DISAPPEARED'));
                    $r = self::sendFileChunk($file, $return_vars, $format, $this, $resolution);
                    $return->sends[] = $r;
                    // Without this, a failed transfer (e.g. cURL timeout on a large zip) was silently
                    // ignored here and the job below was still marked DONE and deleted.
                    if (!empty($r->error)) {
                        $return->error = true;
                        $return->msg = $r->msg ?? $r->response ?? 'sendFileChunk failed';
                    }
                }
            } else {
                if (in_array($order_id, $global['hasHDOrder'])) {
                    $return->sends[] = $this->multiResolutionSend("HD", "mp4", $return_vars);
                    if (in_array($order_id, $global['bothVideosOrder'])) { // make the webm too
                        $return->sends[] = $this->multiResolutionSend("HD", "webm", $return_vars);
                    }
                }
                if (in_array($order_id, $global['hasSDOrder'])) {
                    $return->sends[] = $this->multiResolutionSend("SD", "mp4", $return_vars);
                    if (in_array($order_id, $global['bothVideosOrder'])) { // make the webm too
                        $return->sends[] = $this->multiResolutionSend("SD", "webm", $return_vars);
                    }
                }
                if (in_array($order_id, $global['hasLowOrder'])) {
                    $return->sends[] = $this->multiResolutionSend("Low", "mp4", $return_vars);
                    if (in_array($order_id, $global['bothVideosOrder'])) { // make the webm too
                        $return->sends[] = $this->multiResolutionSend("Low", "webm", $return_vars);
                    }
                }
            }
        } else {
            _error_log("Encoder::send() NOT multiResolutionOrder");
            $extension = $f->getExtension();
            if ($formatId == 29 || $formatId == 30) { // if it is HLS send the compacted file
                $extension = "zip";
            }
            if (empty($global['webmOnly'])) {
                //_error_log("Encoder::send webmOnly");
                $file = self::getTmpFileName($this->id, $extension);
                $r = static::sendFileChunk($file, $return_vars, $extension, $this);
                _error_log("Encoder::send() response " . json_encode($r));
                $return->videos_id = $r->response->video_id;
                $return->video_id_hash = $r->response->video_id_hash;
                $this->setReturn_varsVideos_id($return->videos_id);
                $this->setReturn_varsVideo_id_hash($return->video_id_hash);
            }
            if ($order_id == 70 || $order_id == 50) { // if it is Spectrum send the webm also
                $extension = "webm";
                //_error_log("Encoder::send Spectrum send the web");
                $file = self::getTmpFileName($this->id, $extension);
                $r = static::sendFileChunk($file, $return_vars, $extension, $this);
                _error_log("Encoder::send() response " . json_encode($r));
            }

            if ($r->error) {
                $return->error = true;
                $return->msg = $r->msg;
            }
            $return->sends[] = $r;
        }

        // Send auto-converted MP3 after main video files (so the video type is set correctly by the MP4)
        if (!in_array($order_id, $global['sendAll'])) {
            $mp3AutoFile = self::getTmpFileName($this->id, 'mp3', 'autoConverted');
            if (file_exists($mp3AutoFile)) {
                _error_log("Encoder::send() sending auto-converted MP3");
                $rMp3 = static::sendFileChunk($mp3AutoFile, $return_vars, 'mp3', $this);
                $return->sends[] = $rMp3;
                if (!empty($rMp3->error)) {
                    $return->error = true;
                    $return->msg = $rMp3->msg ?? $rMp3->response ?? 'sendFileChunk failed for auto-converted MP3';
                }
            }
        }

        // Every resolution must arrive before the job can be completed or deleted.
        foreach ($return->sends as $send) {
            if (!empty($send->error)) {
                $return->error = true;
                $return->msg = $send->msg ?? $send->response ?? 'sendFileChunk failed';
                break;
            }
        }

        if (empty($return->error) && $finalize) {
            $this->setStatus(Encoder::STATUS_DONE);
            // check if autodelete is enabled
            $config = new Configuration();
            if (!empty($config->getAutodelete())) {
                $this->delete();
            } else {
                //_error_log("Encoder::send: Autodelete Not active");
            }
        } elseif (!empty($return->error)) {
            $return->code = self::getTransferErrorCode($return);
            $return->msg = self::getTransferErrorMessage($return, $return_vars->videos_id ?? 0);
            // Do NOT delete local tmp files here: at least one file failed to reach the streamer
            // (e.g. cURL timeout on a large zip). Keep them so run.php's caller can retry/report
            // the error instead of silently losing an already fully-encoded video.
            _error_log("Encoder::send: at least one transfer failed, keeping local files for retry: " . json_encode($return->msg));
        }
        $this->save();
        return $return;
    }

    public static function sendFile($file, $return_vars, $format, Encoder $encoder = null, $resolution = "", $chunkFile = "", $forceDuration = "")
    {
        global $global;
        global $sentImage;

        if (empty($format)) {
            $format = 'mp4';
        }

        $obj = new stdClass();
        $obj->error = true;
        $obj->format = $format;
        $obj->file = $file;
        $obj->resolution = $resolution;
        $obj->videoDownloadedLink = $encoder->getVideoDownloadedLink();
        $obj->streamers_id = 0;
        if (!empty($encoder)) {
            $obj->streamers_id = $encoder->getStreamers_id();
        }

        $videos_id = 0;
        if (is_object($return_vars) && !empty($return_vars->videos_id)) {
            $videos_id = $return_vars->videos_id;
        }

        if (is_object($return_vars) && !empty($_REQUEST['callback'])) {
            $return_vars->callback = $_REQUEST['callback'];
        }

        if (!empty($global['progressiveUpload']) && isset($encoder)) {
            $encoder_id = $encoder->getId();
            if (empty($encoder_id)) {
                $obj->msg = "encoder_id is empty";
                _error_log("Encoder::sendFile {$obj->msg} " . json_encode($encoder));
                return $obj;
            }
            $u = Upload::loadFromEncoder($encoder_id, $resolution, $format);
            if ($u !== false && $u->getStatus() == "done") {
                $obj->error = false;
                $obj->msg = "Already sent";
                _error_log("Encoder::sendFile already sent videos_id={$videos_id}, format=$format");
                return $obj;
            }
        }

        _error_log("Encoder::sendFile videos_id={$videos_id}, format=$format");
        if (empty($file) && empty($chunkFile)) {
            _error_log("Encoder::sendFile has no direct media source; this call should only be used for legacy metadata-only flows format={$format} videos_id={$videos_id} encoder_id=" . (!empty($encoder) ? intval($encoder->getId()) : 0));
        }

        // Use caller-provided duration when available (e.g. chunked upload where $file is false).
        $duration = !empty($forceDuration) ? $forceDuration : static::getDurationFromFile($file);
        if ($duration == "EE:EE:EE" && $file != "") {
            if (isset($u) && $u !== false && $obj->error == false) {
                self::setStatusError($encoder->getId(), 'Error on send file');
            }

            $obj->error = true;
            $obj->msg = "Corrupted output";
            _error_log("Encoder::sendFile videos_id={$videos_id}, format=$format: discard corrupted output file");
            return $obj;
        }
        $title = '';
        if (empty($_POST['title'])) {
            $title = $encoder->getTitle();
        } elseif (!empty($_REQUEST['title'])) {
            $title = $_REQUEST['title'];
        } elseif (empty($title) && !empty($obj->videoDownloadedLink)) {
            $_title = Encoder::getTitleFromLink($obj->videoDownloadedLink, $obj->streamers_id);
            $title = $_title['output'];
            if ($_title['error']) {
                $title = '';
            }
        }
        if (empty($_POST['description'])) {
            if (!empty($obj->videoDownloadedLink)) {
                $description = $encoder->getDescriptionFromLink($obj->videoDownloadedLink, $obj->streamers_id);
            } else {
                $description = "";
            }
        } else {
            $description = $_POST['description'];
        }
        if (empty($_POST['categories_id'])) {
            $categories_id = 0;
        } else {
            $categories_id = $_POST['categories_id'];
        }
        if (empty($_POST['usergroups_id'])) {
            $usergroups_id = [];
        } else {
            $usergroups_id = $_POST['usergroups_id'];
        }

        $keep_encoding = !empty($global['progressiveUpload']);

        $target = "aVideoEncoder.json";
        $obj->target = $target;
        _error_log("Encoder::sendFile sending file to {$target} from {$file}");

        $downloadURL = '';
        $dfile = str_replace($global['systemRootPath'], "", $file);
        if (!empty($dfile)) {
            $downloadURL = "{$global['webSiteRootURL']}{$dfile}";
        }
        $postFields = array(
            'duration' => $duration,
            'title' => $title,
            'first_request' => 1,
            'categories_id' => $categories_id,
            'format' => $format,
            'resolution' => $resolution,
            'videoDownloadedLink' => $obj->videoDownloadedLink,
            'description' => $description,
            'downloadURL' => $downloadURL,
            'chunkFile' => $chunkFile,
            'encoderURL' => $global['webSiteRootURL'],
            'keepEncoding' => $keep_encoding ? "1" : "0",
        );

        if (!empty($encoder->override_status)) {
            $override_status = $encoder->override_status;

            // If unfinished progressive upload, status is
            // active and coding (k) if active (a) was requested
            // or encoding (e) otherwise.
            if ($keep_encoding) {
                $override_status = $override_status == 'a' ? 'k' : 'e';
            }

            $postFields['overrideStatus'] = $override_status;
        }

        $count = 0;
        foreach ($usergroups_id as $value) {
            $postFields["usergroups_id[{$count}]"] = $value;
            $count++;
        }
        $obj->postFields = $postFields;

        if (!empty($file) && file_exists($file)) {
            $postFields['video'] = new CURLFile($file);
            if ($format == "mp4" && !in_array($videos_id, $sentImage)) {
                // do not send image twice
                $sentImage[] = $videos_id;
                //$postFields['image'] = new CURLFile(static::getImage($file, intval(static::parseDurationToSeconds($duration) / 2)));
                //$postFields['gifimage'] = new CURLFile(static::getGifImage($file, intval(static::parseDurationToSeconds($duration) / 2), 3));
            }
        } elseif (!empty($file)) {
            _error_log("Encoder::sendFile source file was provided but does not exist [{$file}]");
        }
        //_error_log("AVideo-Streamer sendFile sendToStreamer: " . json_encode($postFields));
        self::setStreamerLog($encoder->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
        $obj = self::sendToStreamer($target, $postFields, $return_vars, $encoder);
        $obj->videoFileSize = humanFileSize((!empty($file) && file_exists($file)) ? filesize($file) : 0);
        _error_log("AVideo-Streamer sendFile sendToStreamer done: " . json_encode($obj) );
        $obj->file = $file;

        if (isset($u) && $u !== false && $obj->error == false) {
            $u->setStatus(Encoder::STATUS_DONE);
            $u->save();
        } elseif ($obj->error) {
            if(!empty($obj->response) && !empty($obj->response->msg) && !empty($encoder)){
                $savedId = self::setStatusError($encoder->getId(), self::getTransferErrorMessage($obj, $return_vars->videos_id ?? 0));
                _error_log("AVideo-Streamer sendFile error: ". json_encode($obj->response->msg) . ' savedId=' . $savedId . ' <=>' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
            }else{
                _error_log("AVideo-Streamer sendFile error error: " . json_encode($postFields) . ' <=>' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)). ' '. json_encode($obj) );
            }
        }
        return $obj;
    }

    private static function isUploadLimitMsg($text)
     {
         return stripos($text, 'upload limit reached') !== false;
     }

    // Max chunk-upload attempts. Each retry now resumes from the failed chunk (not the
    // whole file, see $fileId/$startChunk below), so a more generous retry budget is cheap.
    const MAX_CHUNK_SEND_RETRIES = 6;

    public static function sendFileChunk($file, $return_vars, $format, $encoder = null, $resolution = "", $try = 0, $fileId = null, $startChunk = 0)
    {

        $obj = new stdClass();
        $obj->error = true;
        $obj->file = $file;
        $obj->filesize = filesize($file);
        if (empty($file) || !file_exists($file)) {
            $msg = "sendFileChunk: file ({$file}) is empty or do not exist";
            $obj->code = 'output_missing';
            _error_log($msg);
            $obj->response = $msg;
            return $obj;
        }

        if (!preg_match('/\.(zip|jpg|jpeg|png|gif|webp)$/i', $file) && Format::videoFileHasErrors($file)) {
            $msg = "sendFileChunk: we found errors on video file ({$file}) we will not transfer it";
            $obj->code = 'output_corrupted';
            _error_log($msg);
            $obj->response = $msg;
            return $obj;
        }

        // Only attempt the pull-from-encoder method on the first call (not retries).
        // sendFileToDownload can take 180 s to timeout; re-running it on every retry
        // would waste ~3 × 180 s before we even start re-chunking.
        if ($try === 0) {
            $obj = static::sendFileToDownload($file, $return_vars, $format, $encoder, $resolution);
            if (empty($obj->error)) {
                _error_log("Encoder:sendFileChunk no need, we could download");
                return $obj;
            }
            // A different transport cannot fix a rejected destination or account.
            // Stop before uploading the same large file again in chunks.
            if (self::isTransferRejected($obj)) {
                $obj->code = self::getTransferErrorCode($obj);
                $obj->msg = self::getTransferErrorMessage($obj, $return_vars->videos_id ?? 0);
                return $obj;
            }
        }

        _error_log("Encoder:sendFileChunk($file,{$return_vars->videos_id}, $format, object, $resolution, $try)");
        $try++;
        $obj = new stdClass();
        $obj->error = true;
        $obj->file = $file;
        $obj->filesize = filesize($file);
        $obj->response = "";

        $streamers_id = $encoder->getStreamers_id();
        $s = new Streamer($streamers_id);
        $aVideoURL = $s->getSiteURL();

        $target = trim($aVideoURL . "aVideoEncoderChunk.json");
        $obj->target = $target;

        // Site-issued, time-limited token that authorises writing chunks back to the
        // streamer. Sent as an HTTP header so it never lands in access logs / query strings.
        // Only jobs dispatched by the site's queue() carry this token.
        $uploadToken = '';
        if (is_object($return_vars) && !empty($return_vars->encoderChunkToken)) {
            $uploadToken = $return_vars->encoderChunkToken;
        } elseif (!empty($encoder)) {
            $storedReturnVars = json_decode($encoder->getReturn_vars());
            if (is_object($storedReturnVars) && !empty($storedReturnVars->encoderChunkToken)) {
                $uploadToken = $storedReturnVars->encoderChunkToken;
            }
        }

        // Universal fallback for jobs that carry no token (e.g. direct encoder upload or
        // link import): the streamer credentials the encoder already uses for sendToStreamer.
        // The receiver validates these the same way aVideoEncoder.json.php does.
        $streamerUser = $s->getUser();
        $streamerPass = $s->getPass();

        // Split the file into 500 MB PUT requests so each one stays well under
        // Apache's LimitRequestBody (typically 1 GB). Using HTTP Transfer-Encoding:
        // chunked is NOT enough — that is still a single request body; Apache counts
        // all bytes against LimitRequestBody regardless. We must split into multiple
        // independent requests. The receiver (aVideoEncoderChunk.json.php) appends
        // every piece to the same temp file keyed by $fileId, then returns the
        // assembled path so sendFile() can register it normally.
        $chunkSize   = 500 * 1024 * 1024; // 500 MB per request
        $totalChunks = (int) ceil($obj->filesize / max($chunkSize, 1));
        // Keep the same fileId across retries so chunks already accepted by the receiver
        // (aVideoEncoderChunk.json.php, keyed by file_id) are not thrown away and re-sent.
        if (empty($fileId)) {
            $fileId = bin2hex(random_bytes(8)); // unique per upload session (16 hex chars)
        }
        $lastResponse = null;

        _error_log("Encoder::sendFileChunk file={$file} size=" . humanFileSize($obj->filesize) . " chunks={$totalChunks} chunkSize=" . humanFileSize($chunkSize) . " fileId={$fileId} startChunk={$startChunk}");

        // Capture duration now (file exists), before the chunk loop that may take 30+ minutes.
        // sendFile(false, ...) would compute EE:EE:EE because $file=false; passing it explicitly avoids that.
        $fileDuration = static::getDurationFromFile($file);

        $stream = fopen($file, 'r');
        if ($stream === false) {
            $obj->response = "sendFileChunk: could not open file for reading: {$file}";
            _error_log($obj->response);
            return $obj;
        }
        if ($startChunk > 0) {
            // Resuming a previous partial upload: skip straight to the failed chunk's offset.
            fseek($stream, $startChunk * $chunkSize);
        }

        for ($i = $startChunk; $i < $totalChunks; $i++) {
            $chunkBytes       = (int) min($chunkSize, $obj->filesize - ($i * $chunkSize));
            $chunkUrl         = $target . '?file_id=' . urlencode($fileId) . '&chunk=' . $i . '&total=' . $totalChunks;
            $bytesSentInChunk = 0;

            $ch = curl_init($chunkUrl);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_UPLOAD, true);
            curl_setopt($ch, CURLOPT_INFILESIZE, $chunkBytes);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 60);
            curl_setopt($ch, CURLOPT_TIMEOUT, 14400);
            curl_setopt($ch, CURLOPT_USERAGENT, getSelfUserAgent());
            // Prefer the no-DB token; otherwise present streamer credentials for the fallback.
            $chunkHeaders = [];
            if (!empty($uploadToken)) {
                $chunkHeaders[] = 'X-Encoder-Upload-Token: ' . $uploadToken;
            } else {
                if (!empty($streamerUser)) {
                    $chunkHeaders[] = 'X-Encoder-User: ' . $streamerUser;
                }
                if (!empty($streamerPass)) {
                    $chunkHeaders[] = 'X-Encoder-Pass: ' . $streamerPass;
                }
            }
            if (!empty($chunkHeaders)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $chunkHeaders);
            }
            curl_setopt($ch, CURLOPT_READFUNCTION, function ($ch, $fd, $length) use ($stream, &$bytesSentInChunk, $chunkBytes) {
                $remaining = $chunkBytes - $bytesSentInChunk;
                if ($remaining <= 0) {
                    return '';
                }
                $toRead = (int) min($length, $remaining, 1024 * 1024);
                $data = fread($stream, $toRead);
                if ($data === false) {
                    return '';
                }
                $bytesSentInChunk += strlen($data);
                return $data;
            });

            $r             = curl_exec($ch);
            $errno         = curl_errno($ch);
            $http_code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error_message = curl_strerror($errno);
            curl_close($ch);

            $r = remove_utf8_bom($r);
            _error_log("Encoder::sendFileChunk chunk " . ($i + 1) . "/{$totalChunks} http_code={$http_code} sent=" . humanFileSize($bytesSentInChunk) . " resp={$r}");

            if ($http_code === 413) {
                fclose($stream);
                _error_log("sendFileChunk: HTTP 413 on chunk {$i} ({$chunkBytes} bytes) — falling back to sendFile");
                return self::sendFile($file, $return_vars, $format, $encoder, $resolution, "", $fileDuration);
            }

            if (preg_match('/({[^{]*})\s*$/', $r, $m)) {
                $chunkResp = json_decode($m[1]);
            } else {
                $chunkResp = json_decode($r);
            }

            // Validate the response before trusting this chunk landed correctly: HTTP must be
            // 2xx, the receiver must echo back the chunk index we sent, and — for the final
            // chunk only — it must report complete=true with an assembled size matching the
            // original local file (catches silent truncation/corruption during assembly).
            $isLastChunk = ($i === $totalChunks - 1);
            $chunkOk = ($http_code >= 200 && $http_code < 300)
                && !empty($chunkResp->file)
                && isset($chunkResp->chunk) && (int) $chunkResp->chunk === $i
                && (!$isLastChunk || (
                    !empty($chunkResp->complete)
                    && isset($chunkResp->filesize) && (int) $chunkResp->filesize === (int) $obj->filesize
                ));

            if ($errno || !$chunkOk) {
                fclose($stream);
                _error_log("sendFileChunk: chunk {$i}/{$totalChunks} failed errno={$errno} {$error_message} http_code={$http_code} resp={$r}");
                if ($try <= self::MAX_CHUNK_SEND_RETRIES) {
                    $backoff = min(30, pow(2, $try)); // 2,4,8,16,30,30 s
                    _error_log("sendFileChunk: retrying chunk {$i}/{$totalChunks} in {$backoff}s (attempt {$try}/" . self::MAX_CHUNK_SEND_RETRIES . "), resuming from chunk {$i} (fileId={$fileId})");
                    sleep($backoff);
                    return self::sendFileChunk($file, $return_vars, $format, $encoder, $resolution, $try, $fileId, $i);
                }
                $obj->msg = "cURL error ({$errno}): {$error_message} {$file} ({$target}) LINE " . __LINE__;
                _error_log(json_encode($obj));
                return self::sendFile($file, $return_vars, $format, $encoder, $resolution, "", $fileDuration);
            }

            $lastResponse = $chunkResp;
        }

        fclose($stream);
        _error_log("sendFileChunk: all {$totalChunks} chunk(s) OK → assembled at {$lastResponse->file} size=" . humanFileSize($lastResponse->filesize ?? 0) . " duration={$fileDuration}");
        $obj->response = $lastResponse;
        $obj->error = false;
        return self::sendFile(false, $return_vars, $format, $encoder, $resolution, $lastResponse->file, $fileDuration);
    }

    public static function sendFileToDownload($file, $return_vars, $format, Encoder $encoder = null, $resolution = "", $try = 0)
    {
        global $global;
        global $sentImage;

        $obj = new stdClass();
        $obj->error = true;
        $obj->format = $format;
        $obj->file = $file;
        $obj->resolution = $resolution;
        $obj->videoDownloadedLink = $encoder->getVideoDownloadedLink();
        $obj->streamers_id = 0;
        if (!empty($encoder)) {
            $obj->streamers_id = $encoder->getStreamers_id();
        }

        //_error_log("Encoder::sendFileToDownload videos_id=$videos_id, format=$format");
        if (empty($duration)) {
            $duration = static::getDurationFromFile($file);
        }
        if (empty($_POST['title'])) {
            $title = $encoder->getTitle();
        } else {
            $title = $_POST['title'];
        }
        if (empty($_POST['description'])) {
            if (!empty($obj->videoDownloadedLink)) {
                $description = $encoder->getDescriptionFromLink($obj->videoDownloadedLink, $obj->streamers_id);
            } else {
                $description = "";
            }
        } else {
            $description = $_POST['description'];
        }
        if (empty($_POST['categories_id'])) {
            $categories_id = 0;
        } else {
            $categories_id = $_POST['categories_id'];
        }
        if (empty($_POST['usergroups_id'])) {
            $usergroups_id = [];
        } else {
            $usergroups_id = $_POST['usergroups_id'];
        }

        $target = "aVideoEncoder.json";
        $obj->target = $target;
        //_error_log("Encoder::sendFileToDownload sending file to {$target} from {$file}");

        $downloadURL = '';
        $dfile = str_replace($global['systemRootPath'], "", $file);
        if (!empty($dfile)) {
            $downloadURL = "{$global['webSiteRootURL']}{$dfile}";
        }
        //_error_log("Encoder::sendFileToDownload target=[$target] [file=$file], [download=$downloadURL]");
        $postFields = array(
            'duration' => $duration,
            'title' => $title,
            'categories_id' => $categories_id,
            'format' => $format,
            'resolution' => $resolution,
            'videoDownloadedLink' => $obj->videoDownloadedLink,
            'description' => $description,
            'downloadURL' => $downloadURL,
            'encoderURL' => $global['webSiteRootURL'],
        );
        $count = 0;
        foreach ($usergroups_id as $value) {
            $postFields["usergroups_id[{$count}]"] = $value;
            $count++;
        }
        if (!empty($file)) {
            if ($format == "mp4" && !in_array($return_vars->videos_id, $sentImage)) {
                // do not send image twice
                $sentImage[] = $return_vars->videos_id;
                //$postFields['image'] = new CURLFile(static::getImage($file, intval(static::parseDurationToSeconds($duration) / 2)));
                //$postFields['gifimage'] = new CURLFile(static::getGifImage($file, intval(static::parseDurationToSeconds($duration) / 2), 3));
            }
            $obj->videoFileSize = humanFileSize(filesize($file));
        }

        self::setStreamerLog($encoder->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
        _error_log("sendImages: preparing callback for encoder_id=" . intval($encoder->getId()) . " videos_id=" . intval(@$return_vars->videos_id) . " file={$file} duration={$duration} image=" . (!empty($postFields['image']) ? 'true' : 'false') . " gifimage=" . (!empty($postFields['gifimage']) ? 'true' : 'false') . " webpimage=" . (!empty($postFields['webpimage']) ? 'true' : 'false'));
        $obj = self::sendToStreamer($target, $postFields, $return_vars, $encoder);
        $obj->file = $file;
        //var_dump($obj);exit;
        return $obj;
    }

    public static function sendImages($file, $return_vars, Encoder $encoder)
    {
        global $global;

        $obj = new stdClass();
        $obj->error = true;
        $obj->file = $file;
        $obj->streamers_id = 0;
        if (!empty($encoder)) {
            $obj->streamers_id = $encoder->getStreamers_id();
        }
        //_error_log("sendImages: Sending image to [$return_vars->videos_id]");
        $duration = static::getDurationFromFile($file);

        $target = "objects/aVideoEncoderReceiveImage.json.php";
        $obj->target = $target;
        //_error_log("sendImages: Sending image to videos_id=[$return_vars->videos_id] {$target} reading file from {$file}");
        $return_vars_str = json_encode($return_vars);
        $postFields = array(
            'duration' => $duration,
        );
        // check if you can get the image from youtube
        $downloadLink = $encoder->getVideoDownloadedLink();
        if (!empty($downloadLink)) {
            $destinationFile = self::getThumbsFromLink($downloadLink, $obj->streamers_id, true);
            if (!empty($destinationFile) && file_exists($destinationFile)) {
                $postFields['image'] = new CURLFile($destinationFile);
            }
        }
        if (!empty($file)) {
            self::nextStage($encoder, "Generating thumbnail and preview images (JPG/GIF/WEBP)...");
            $seconds = intval(static::parseDurationToSeconds($duration) / 2);
            if (empty($postFields['image'])) {
                $destinationImage = static::getImage($file, $seconds);
                if (file_exists($destinationImage)) {
                    $postFields['image'] = new CURLFile($destinationImage);
                    $postFields['downloadURL_image'] = str_replace(array('\\', $global['systemRootPath']), array('/', $global['webSiteRootURL']), $destinationImage);
                }
            }
            $destinationImage = static::getGifImage($file, $seconds);
            if (file_exists($destinationImage)) {
                $postFields['gifimage'] = new CURLFile($destinationImage);
                $postFields['downloadURL_gifimage'] = str_replace(array('\\', $global['systemRootPath']), array('/', $global['webSiteRootURL']), $destinationImage);
            }
            $destinationImage = static::getWebpImage($file, $seconds);
            if (file_exists($destinationImage)) {
                $postFields['webpimage'] = new CURLFile($destinationImage);
                $postFields['downloadURL_webpimage'] = str_replace(array('\\', $global['systemRootPath']), array('/', $global['webSiteRootURL']), $destinationImage);
            }
        } else {
            $obj->msg = "sendImages: File is empty {$file} ";
            _error_log(json_encode($obj));
            return $obj;
        }

        self::nextStage($encoder, "Uploading preview images to the site...");
        self::setStreamerLog($encoder->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
        $obj = self::sendToStreamer($target, $postFields, $return_vars, $encoder);
        $obj->file = $file;
        //var_dump($obj);exit;
        return $obj;
    }

    public static function sendRawVideo($file, $return_vars, $encoder)
    {
        global $global;

        $obj = new stdClass();
        $obj->error = true;
        $obj->file = $file;
        $duration = static::getDurationFromFile($file);

        $target = "objects/aVideoEncoder.json.php";
        //_error_log("sendImages: Sending image to videos_id=[$return_vars->videos_id] {$target} reading file from {$file}");
        $postFields = array(
            'duration' => $duration,
        );
        if (!empty($file)) {
            $destinationVideo = static::getRawVideo($file);
            if (!empty($destinationVideo) && file_exists($destinationVideo)) {
                $postFields['rawVideo'] = new CURLFile($destinationVideo);
                $postFields['downloadURL_rawVideo'] = str_replace(array('\\', $global['systemRootPath']), array('/', $global['webSiteRootURL']), $destinationVideo);
            }
        } else {
            $obj->msg = "sendRawVideo: File is empty {$file} ";
            _error_log(json_encode($obj));
            return $obj;
        }

        self::setStreamerLog($encoder->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
        $obj = self::sendToStreamer($target, $postFields, $return_vars, $encoder);
        $obj->file = $file;

        //var_dump($obj);exit;
        return $obj;
    }

    public static function sendSpectrumFromMP3($file, $return_vars, $encoder)
    {
        global $global;

        $obj = new stdClass();
        $obj->error = true;
        $obj->file = $file;
        $duration = static::getDurationFromFile($file);

        $target = "objects/aVideoEncoderReceiveImage.json.php";
        _error_log("sendSpectrumFromMP3: Sending image to videos_id=[$return_vars->videos_id] {$target} reading file from {$file}");
        $postFields = array(
            'duration' => $duration,
        );

        if (!empty($file)) {
            $postFields['spectrumimage'] = new CURLFile(static::getSpectrum($file));
            $postFields['downloadURL_spectrumimage'] = str_replace(array('\\', $global['systemRootPath']), array('/', $global['webSiteRootURL']), $file);
        } else {
            $obj->msg = "SpectrumFromMP3: File is empty {$file} ";
            _error_log(json_encode($obj));
            return $obj;
        }

        self::setStreamerLog($encoder->getId(), __FUNCTION__, Encoder::LOG_TYPE_INFO);
        $obj = self::sendToStreamer($target, $postFields, $return_vars, $encoder);
        $obj->file = $file;

        //var_dump($obj);exit;
        return $obj;
    }

    public static function sendToStreamer($target, $postFields, $return_vars = false, $encoder = null)
    {
        return self::sendToStreamerRequest($target, $postFields, $return_vars, $encoder, null);
    }

    public static function sendToStreamerWithDeadline($target, $postFields, $return_vars, $encoder, $deadline)
    {
        return self::sendToStreamerRequest($target, $postFields, $return_vars, $encoder, $deadline);
    }

    private static function sendToStreamerRequest($target, $postFields, $return_vars, $encoder, $deadline)
    {
        //var_dump("sendToStreamer($target, $postFields, $return_vars = false, $encoder = null)" . json_encode(debug_backtrace()));exit;
        $time_start = microtime(true);
        if (!empty($encoder)) {
            // if is the spectrum (mp3 to hls) only send the mp4 if it is set to convert to mp4
            if ($encoder->getFormats_id() == 33 && isset($postFields['format']) && $postFields['format'] == 'mp4') {
                $advancedCustom = getAdvancedCustomizedObjectData($encoder->getStreamers_id());
                if (empty($advancedCustom->autoConvertToMp4)) {
                    _error_log("sendToStreamer it is the spectrum (mp3 to hls) and autoConvertToMp4 is false, returning empty object");
                    $obj = new stdClass();
                    $obj->error = false;
                    return  $obj;
                }else{
                    _error_log("sendToStreamer it is the spectrum (mp3 to hls) mp4 file will be sent");
                    $postFields['forceIndex'] = 1;
                }
            }
            $f = new Format($encoder->getFormats_id());
        } else {
            _error_log("sendToStreamer to {$target} FormatToSend=" . (isset($postFields['format']) ? $postFields['format'] : 'not set'));
        }
        $removeAfterSend = array('spectrumimage', 'rawVideo', 'image', 'gifimage', 'webpimage', 'video');
        if (!empty($encoder)) {
            if (empty($return_vars)) {
                $return_vars = json_decode($encoder->getReturn_vars());
            }
            $streamers_id = $encoder->getStreamers_id();
            $s = new Streamer($streamers_id);
            $aVideoURL = $s->getSiteURL();
            $user = $s->getUser();
            $pass = $s->getPass();

            $postFields['streamers_id'] = $streamers_id;
            $postFields['user'] = $user;
            $postFields['pass'] = $pass;
            if (!empty($return_vars->video_id_hash) && (int) ($return_vars->job_access_checked_at ?? 0) > time() - 300
                && in_array($target, ['objects/aVideoEncoder.json.php', 'objects/aVideoEncoderLog.json.php',
                    'objects/aVideoEncoderReceiveImage.json.php', 'objects/aVideoEncoderReceiveSpectrum.json.php',
                    'objects/aVideoEncoderNotifyIsDone.json.php', 'objects/aVideoEncoderAlert.json.php'], true)) {
                // The preflight verified and renewed this job's scoped authorization.
                // Do not repeatedly submit a revoked account password alongside it.
                unset($postFields['user'], $postFields['pass']);
            }
        }

        if (is_object($return_vars)) {
            $return_vars_str = json_encode($return_vars);
            $postFields['return_vars'] = $return_vars_str;
            if (!empty($return_vars->releaseDate)) {
                $postFields['releaseDate'] = $return_vars->releaseDate;
                $postFields['releaseTime'] = strtotime($return_vars->releaseDate);
            }
            if (!empty($return_vars->videos_id)) {
                $postFields['videos_id'] = $return_vars->videos_id;
            }
            if (!empty($return_vars->video_id_hash)) {
                $postFields['video_id_hash'] = $return_vars->video_id_hash;
            }
        } else {
            _error_log('$return_vars is empty -[' . json_encode($return_vars) . ']- ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        }
        $postFields['timezone'] = date_default_timezone_get();

        $url = addLastSlash($aVideoURL) . trim($target);

        $obj = new stdClass();
        $obj->error = true;
        $obj->target = $target;
        // Callers log this object when the request could not be made
        $obj->postFields = array_diff_key($postFields, ['pass' => true]);
        if (!isset($postFields['video']) && empty($postFields['downloadURL']) && empty($postFields['chunkFile'])) {
            _error_log("sendToStreamer: request is metadata-only and has no direct media source target={$target} encoder_id=" . (!empty($encoder) ? intval($encoder->getId()) : 0));
        }

        // Log outgoing request fields (binary values replaced) to diagnose empty-response issues.
        $postFieldsLog = [];
        foreach ($postFields as $_k => $_v) {
            if (in_array($_k, ['pass', 'password', 'encodedPass', 'video_id_hash', 'encoderChunkToken', 'return_vars'], true)) {
                $postFieldsLog[] = $_k . '=[redacted]';
            } else {
                // Truncation can remove the @host needed to recognize a password in a URL.
                $binary = $_v instanceof \CURLFile || in_array($_k, ['video', 'image', 'gifimage', 'webpimage', 'spectrumimage']);
                $postFieldsLog[] = $_k . '=' . ($binary ? '[BINARY]' : substr(redactPasswordsForLog((string) $_v), 0, 200));
            }
        }
        _error_log("sendToStreamer: url=$url fields=[" . implode(', ', $postFieldsLog) . "]");
        unset($postFieldsLog, $_k, $_v);

        try {
            $curl = curl_init();
            curl_setopt($curl, CURLOPT_URL, $url);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_SAFE_UPLOAD, true);
            curl_setopt($curl, CURLOPT_USERAGENT, getSelfUserAgent());
            // CURLOPT_FOLLOWLOCATION ensures curl follows redirects (e.g. http→https, www→non-www).
            // Without this, a redirect returns an empty body and response_raw is "".
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($curl, CURLOPT_MAXREDIRS, 5);
            try {
                if (!empty($postFields) && is_array($postFields)) {
                    // Do NOT set Content-Type manually here.
                    // When CURLOPT_POSTFIELDS receives an array, curl automatically generates
                    // the correct "multipart/form-data; boundary=..." header.
                    // Overriding it manually (without the boundary) causes PHP on the streamer
                    // to be unable to parse $_POST and $_FILES, resulting in empty response.
                    curl_setopt($curl, CURLOPT_POST, 1);
                    curl_setopt($curl, CURLOPT_POSTFIELDS, $postFields);
                }
            } catch (\Throwable $th) {
                _error_log("sendToStreamer($target,  " . jsonEncodeForLog($postFields));
            }
            // Only large media transfers (final video/HLS zip, chunked upload, downloadURL
            // fetch, raw video) need the multi-hour ceiling; small calls (thumbnail/gif/webp
            // previews, plain metadata) must fail fast instead of blocking the whole encode
            // pipeline for up to 2 hours on a network/server hiccup.
            $isLargeMediaTransfer = isset($postFields['video']) || isset($postFields['rawVideo']) || !empty($postFields['downloadURL']) || !empty($postFields['chunkFile']);
            // 2 hours: enough for the streamer to download a 20 GB file from the encoder
            // even on a slower link (~25 Mbps needs ~1.8 h).  Raise if needed.
            // Completion hooks can synchronously move the entire video to remote storage.
            $isCompletion = basename(parse_url($target, PHP_URL_PATH)) === 'aVideoEncoderNotifyIsDone.json.php';
            $timeout = ($isLargeMediaTransfer || $isCompletion) ? 7200 : 180;
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 60);
            curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);

            if ($deadline !== null) {
                $remainingMs = intval(floor(($deadline - microtime(true)) * 1000));
                // A request this close to the deadline could only time out and make a healthy site
                // look unreachable. deadlineReached tells the caller that nothing was sent.
                if ($remainingMs < 100) {
                    curl_close($curl);
                    $obj->msg = 'Encoder monitor request deadline reached';
                    $obj->curl_errno = 28;
                    $obj->http_code = 0;
                    $obj->deadlineReached = true;
                    return $obj;
                }
                curl_setopt($curl, CURLOPT_CONNECTTIMEOUT_MS, min(60000, $remainingMs));
                curl_setopt($curl, CURLOPT_TIMEOUT_MS, min($timeout * 1000, $remainingMs));
            }

            if (empty($curl)) {
                $obj->msg = "sendToStreamer cURL is empty ";
                return $obj;
            }
            _error_log("sendToStreamer: before curl_exec target={$target} url={$url} encoder_id=" . (!empty($encoder) ? intval($encoder->getId()) : 0));
            $obj->response_raw = curl_exec($curl);
            $obj->http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $obj->content_type = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
            $obj->total_time = curl_getinfo($curl, CURLINFO_TOTAL_TIME);
            $obj->primary_ip = curl_getinfo($curl, CURLINFO_PRIMARY_IP);
            $curlErrno = curl_errno($curl);
            $obj->curl_errno = $curlErrno;
            $curlError = curl_error($curl);
            _error_log("sendToStreamer: after curl_exec target={$target} url={$url} errno={$curlErrno} error=" . json_encode($curlError) . " http_code={$obj->http_code} content_type=" . json_encode($obj->content_type) . " total_time={$obj->total_time} raw_length=" . strlen((string) $obj->response_raw));
            if (empty($obj->response_raw)) {
                _error_log("sendToStreamer: empty response_raw from $url (HTTP {$obj->http_code})");
            }
        } catch (\Throwable $th) {
            $obj->msg = $th->getMessage().' URL='.$url;
            return $obj;
        }
        $obj->response = json_decode($obj->response_raw);

        if ($errno = curl_errno($curl)) {
            $error_message = curl_error($curl);
            if (empty($error_message)) {
                $error_message = curl_strerror($errno);
            }
            $obj->msg = "sendToStreamer cURL error ({$errno}): {$error_message} => {$target} URL=>{$url}";
            if ($errno == 28) { // Timeout
                $obj->doNotRetry = true;
            }
        } else {
            if (is_object($obj->response)) {
                if (isset($obj->response->error)) {
                    $obj->error = $obj->response->error;
                }
                if (isset($obj->response->code)) {
                    $obj->code = $obj->response->code;
                }
                if (!empty($obj->response->msg)) {
                    $obj->msg = $obj->response->msg;
                }
            } else {
                $obj->msg = 'Response was not an json object';
                _error_log("sendToStreamer: non-JSON or empty response from {$url} raw_length=" . strlen((string) $obj->response_raw));
            }
        }
        curl_close($curl);
        //_error_log(json_encode($obj));
        if (!empty($encoder)) {
            if (!empty($obj->response->video_id)) {
                $encoder->setReturn_varsVideos_id($obj->response->video_id);
            } elseif (!empty($obj->response->videos_id)) {
                $encoder->setReturn_varsVideos_id($obj->response->videos_id);
            }
            if (!empty($obj->response->video_id_hash)) {
                $encoder->setReturn_varsVideo_id_hash($obj->response->video_id_hash);
            }
        }
        foreach ($removeAfterSend as $value) {
            if (!isset($obj->postFields[$value])) {
                continue;
            }
            if (!file_exists($obj->postFields[$value]->name)) {
                _error_log("sendToStreamer error $value {$obj->postFields[$value]->name} does not exists");
            } else {
                try {
                    $obj->postFields[$value] = humanFileSize(filesize($obj->postFields[$value]->name));
                } catch (Exception $exc) {
                    _error_log("sendToStreamer error $value " . $exc->getMessage());
                }
            }
        }
        $time_end = microtime(true);
        $execution_time = number_format($time_end - $time_start, 3);
        $error = "sendToStreamer {$url} in {$execution_time} seconds ";
        _error_log($error . ' error=' . json_encode($obj->error) . ' msg=' . json_encode(@$obj->msg) . ' http=' . $obj->http_code);

        $newObj = $obj;
        unset($newObj->postFields);

        //var_dump($obj);exit;
        return $obj;
    }

    public static function getVideoConversionStatus($encoder_queue_id)
    {
        global $global;
        $progressFilename = "{$global['systemRootPath']}videos/{$encoder_queue_id}_tmpFile_progress.txt";
        $content = url_get_contents($progressFilename);
        if (!empty($content)) {
            return self::parseProgress($content);
        }

        return false;
    }

    private static function parseProgress($content)
    {
        //get duration of source

        $obj = new stdClass();

        $obj->duration = 0;
        $obj->currentTime = 0;
        $obj->progress = 0;
        $obj->from = '';
        $obj->to = '';
        $obj->speed = '';
        $obj->fps = '';
        $obj->bitrate = '';
        $obj->size = '';

        // Real-time encoding stats straight from ffmpeg's own progress output, so the
        // UI can show more than just a bare percentage while a job is encoding.
        preg_match_all('/fps=\s*([\d.]+)/i', $content, $fpsMatches);
        if (!empty($fpsMatches[1])) {
            $obj->fps = trim(end($fpsMatches[1]));
        }
        preg_match_all('/bitrate=\s*(\S+)/i', $content, $bitrateMatches);
        if (!empty($bitrateMatches[1])) {
            $obj->bitrate = trim(end($bitrateMatches[1]));
        }
        preg_match_all('/speed=\s*(\S+)/i', $content, $speedMatches);
        if (!empty($speedMatches[1])) {
            $obj->speed = trim(end($speedMatches[1]));
        }
        preg_match_all('/size=\s*(\S+)/i', $content, $sizeMatches);
        if (!empty($sizeMatches[1])) {
            $obj->size = trim(end($sizeMatches[1]));
        }

        //var_dump($content);exit;
        preg_match("/Duration: (.*?), start:/", $content, $matches);
        if (!empty($matches[1])) {

            $rawDuration = $matches[1];

            //rawDuration is in 00:00:00.00 format. This converts it to seconds.
            $ar = array_reverse(explode(":", $rawDuration));
            $duration = floatval($ar[0]);
            if (!empty($ar[1])) {
                $duration += intval($ar[1]) * 60;
            }
            if (!empty($ar[2])) {
                $duration += intval($ar[2]) * 60 * 60;
            }

            //get the time in the file that is already encoded
            preg_match_all("/time=(.*?) bitrate/", $content, $matches);

            $rawTime = array_pop($matches);

            //this is needed if there is more than one match
            if (is_array($rawTime)) {
                $rawTime = array_pop($rawTime);
            }

            //rawTime is in 00:00:00.00 format. This converts it to seconds.
            $ar = array_reverse(explode(":", $rawTime));
            $time = floatval($ar[0]);
            if (!empty($ar[1])) {
                $time += intval($ar[1]) * 60;
            }
            if (!empty($ar[2])) {
                $time += intval($ar[2]) * 60 * 60;
            }

            if (!empty($duration)) {
                //calculate the progress
                $progress = round(($time / $duration) * 100);
            } else {
                $progress = 'undefined';
            }
            $obj->duration = $duration;
            $obj->currentTime = $time;
            $obj->remainTime = ($obj->duration - $time);
            // speed (e.g. "1.05x") turns remaining video-content seconds into a real
            // wall-clock ETA; falls back to the raw value if speed is unknown/"N/A".
            $speedFactor = floatval($obj->speed);
            if ($speedFactor > 0) {
                $obj->remainTimeHuman = secondsToVideoTime($obj->remainTime / $speedFactor);
            } else {
                $obj->remainTimeHuman = secondsToVideoTime($obj->remainTime);
            }
            $obj->progress = $progress;
        }

        preg_match("/Input[a-z0-9 #,]+from '(.*avideoTmpFile_.*)'/", $content, $matches);
        if (!empty($matches[1])) {
            $path_parts = pathinfo($matches[1]);
            $obj->from = $path_parts['extension'];
        }

        preg_match("/Output[a-z0-9 #,]+to '(.*avideoTmpFile_.*)'/", $content, $matches);
        if (!empty($matches[1])) {
            $path_parts = pathinfo($matches[1]);
            $obj->to = $path_parts['extension'];
        }

        return $obj;
    }

    public static function getDurationFromFile($file)
    {
        global $config, $getDurationFromFile;
        if (empty($file)) {
            return "EE:EE:EE";
        }

        if (!isset($getDurationFromFile)) {
            $getDurationFromFile = [];
        }

        if (!empty($getDurationFromFile[$file])) {
            return $getDurationFromFile[$file];
        }

        $hls = str_replace(".zip", "/index.m3u8", $file);
        $file = str_replace(".zip", ".mp4", $file);

        // get movie duration HOURS:MM:SS.MICROSECONDS
        $videoFile = $file;
        if (!file_exists($videoFile)) {
            $file_headers = @get_headers($videoFile);
            if (!$file_headers || $file_headers[0] == 'HTTP/1.1 404 Not Found') {
                _error_log('getDurationFromFile try 1, File (' . $videoFile . ') Not Found');
                $videoFile = $hls;
            }
        }
        if (!file_exists($videoFile)) {
            $file_headers = @get_headers($videoFile);
            if (!$file_headers || $file_headers[0] == 'HTTP/1.1 404 Not Found') {
                _error_log('getDurationFromFile try 2, File (' . $videoFile . ') Not Found');
                $videoFile = '';
            }
        }
        if (empty($videoFile)) {
            return "EE:EE:EE";
        }
        $complement = '';
        if (is_file($videoFile) && strtolower(pathinfo($videoFile, PATHINFO_EXTENSION)) === 'm3u8') {
            // Keep the standard HLS media extensions and allow local encryption keys.
            $complement = ' -allowed_extensions 3gp,aac,avi,flac,mkv,m3u8,m4a,m4s,m4v,mpg,mov,mp2,mp3,mp4,mpeg,mpegts,ogg,ogv,oga,ts,vob,wav,key ';
        }
        $videoFile = escapeshellarg($videoFile);
        /**
         * @var string $cmd
         */
        //$cmd = 'ffprobe -i ' . $file . ' -sexagesimal -show_entries  format=duration -v quiet -of csv="p=0"';
        if (preg_match('/^\'?http/i', $videoFile)) {
            $complement = ' -user_agent "' . getSelfUserAgent("FFProbe") . '" ';
        }

        // FFprobe can report a duration and exit successfully even when HLS keys
        // or segments cannot be read. Keep errors in the captured output.
        eval('$cmd=get_ffprobe()." {$complement} -i {$videoFile} -sexagesimal -show_entries  format=duration -v error -of csv=\\"p=0\\"";');
        exec($cmd . ' 2>&1', $output, $return_val);
        if ($return_val !== 0) {
            _error_log('{"status":"error", "msg":' . json_encode($output) . ' ,"return_val":' . json_encode($return_val) . ', "where":"getDuration", "cmd":"' . $cmd . '"}');
            // fix ffprobe
            $duration = "EE:EE:EE";
        } else {
            // Accept only a duration, with no accompanying FFprobe errors.
            preg_match('/\A([0-9]+:[0-9]{2}:[0-9]{2})(?:\.[0-9]+)?\z/', trim(implode("\n", $output)), $match);
            if (!empty($match[1])) {
                $duration = $match[1];
            } else {
                _error_log('{"status":"error", "msg":' . json_encode($output) . ' ,"match_not_found":' . json_encode($match) . ' ,"return_val":' . json_encode($return_val) . ', "where":"getDuration", "cmd":"' . $cmd . '"}');
                $duration = "EE:EE:EE";
            }
        }
        _error_log("Duration found: {$duration}");
        if ($duration !== 'EE:EE:EE') {
            $getDurationFromFile[$file] = $duration;
        }
        return $duration;
    }

    public static function getImage($pathFileName, $seconds = 5)
    {
        global $global;
        if (preg_match('/\.mp3$/', $pathFileName)) {
            _error_log("getImage: do not create files from MP3 " . $pathFileName);
            return false;
        }
        if (!file_exists($pathFileName)) {
            _error_log("getImage: error file not exists " . $pathFileName);
            return false;
        }
        $destinationFile = "{$pathFileName}.jpg";
        // do not encode again
        if (file_exists($destinationFile)) {
            _error_log("getImage: file exists {$destinationFile}");
            return $destinationFile;
        }
        //eval('$ffmpeg =get_ffmpeg()." -ss {$seconds} -i {$pathFileName} -qscale:v 2 -vframes 1 -y {$destinationFile}";');
        if ($seconds > 600) {
            $seconds = 600;
        }
        $duration = static::parseSecondsToDuration($seconds);
        $time_start = microtime(true);

        $destinationFileE = escapeshellarg($destinationFile);
        /**
         * @var string $ffmpeg
         */
        // placing ss before the input is faster https://stackoverflow.com/a/27573049
        eval('$ffmpeg =get_ffmpeg(true)." -ss {$duration} -i \"{$pathFileName}\" -vframes 1 -y {$destinationFileE}";');
        $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
        _error_log("getImage: {$ffmpeg}");
        exec($ffmpeg . " 2>&1", $output, $return_val);
        $time_end = microtime(true);
        $execution_time = ($time_end - $time_start);
        _error_log("getImage: takes {$execution_time} sec to complete");
        if ($return_val !== 0 && !file_exists($destinationFile)) {
            _error_log("Create Image error: {$ffmpeg} " . json_encode($output));
            return $global['systemRootPath'] . "view/img/notfound.jpg";
        } else {
            return $destinationFile;
        }
    }

    public static function getRawVideo($pathFileName)
    {
        global $global;
        if (preg_match('/\.mp3$/', $pathFileName)) {
            _error_log("getRawVideo: do not create files from MP3 " . $pathFileName);
            return false;
        }
        if (!file_exists($pathFileName)) {
            _error_log("getRawVideo: error file not exists " . $pathFileName);
            return false;
        }
        $destinationFile = "{$pathFileName}.raw.mp4";
        // do not encode again
        if (file_exists($destinationFile)) {
            _error_log("getRawVideo: file exists {$destinationFile}");
            return $destinationFile;
        }
        $time_start = microtime(true);

        $destinationFileE = escapeshellarg($destinationFile);
        $pathFileNameE = escapeshellarg($pathFileName);

        /**
         * @var string $ffmpeg
         */
        // placing ss before the input is faster https://stackoverflow.com/a/27573049
        //eval('$ffmpeg =get_ffmpeg(true)." -ss {$duration} -i {$pathFileNameE} -vframes 1 -y {$destinationFileE}";');
        $ffmpeg = get_ffmpeg(true) . " -i {$pathFileNameE} -c:v libx264 -b:v 1000k -c:a aac -b:a 128k -threads 0 {$destinationFileE}";
        $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
        _error_log("getRawVideo: {$ffmpeg}");
        exec($ffmpeg . " 2>&1", $output, $return_val);
        $time_end = microtime(true);
        $execution_time = ($time_end - $time_start);
        _error_log("getRawVideo: takes {$execution_time} sec to complete");
        if ($return_val !== 0 && !file_exists($destinationFile)) {
            _error_log("getRawVideo error: {$ffmpeg} " . json_encode($output));
            return false;
        } else {
            return $destinationFile;
        }
    }

    public static function getSpectrum($pathFileName)
    {
        global $global;
        if (!file_exists($pathFileName)) {
            _error_log("getSpectrum: error file not exists " . $pathFileName);
            return false;
        }
        $pathFileName = str_replace(array('"', "'"), array('', ''), $pathFileName);
        $destinationFile = "{$pathFileName}_spectrum.jpg";
        // do not encode again
        if (file_exists($destinationFile)) {
            _error_log("getImage: file exists {$destinationFile}");
            return $destinationFile;
        }
        $destinationFileE = escapeshellarg($destinationFile);
        $ffmpeg = get_ffmpeg() . " -i \"{$pathFileName}\" -filter_complex \"compand,showwavespic=s=1280x720:colors=FFFFFF\" {$destinationFileE}";
        $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
        $time_start = microtime(true);
        _error_log("getSpectrum: {$ffmpeg}");
        exec($ffmpeg . " 2>&1", $output, $return_val);
        $time_end = microtime(true);
        $execution_time = ($time_end - $time_start);
        _error_log("getSpectrum: takes {$execution_time} sec to complete");
        if ($return_val !== 0 && !file_exists($destinationFile)) {
            _error_log("Create spectrum error: {$ffmpeg} " . json_encode($output));
            return $global['systemRootPath'] . "view/img/notfound.jpg";
        } else {
            return $destinationFile;
        }
    }

    public static function getGifImage($pathFileName, $seconds = 5, $howLong = 3)
    {
        //_error_log("getGifImage");

        if (preg_match('/\.mp3$/', $pathFileName)) {
            _error_log("getGifImage: do not create files from MP3 " . $pathFileName);
            return false;
        }
        if (!file_exists($pathFileName)) {
            _error_log("getGifImage: error file not exists " . $pathFileName);
            return false;
        }

        global $global;
        $destinationFile = "{$pathFileName}.gif";
        // do not encode again
        if (file_exists($destinationFile)) {
            return $destinationFile;
        }

        if ($seconds > 600) {
            $seconds = 600;
        }
        $duration = static::parseSecondsToDuration($seconds);
        $time_start = microtime(true);
        //_error_log("getGif: Starts");
        //generate a palette:
        /**
         * @var string $ffmpeg
         */
        $paletteFile = "{$pathFileName}palette.png";
        $pathFileNameE = escapeshellarg($pathFileName);
        $paletteFileE = escapeshellarg($paletteFile);
        $destinationFileE = escapeshellarg($destinationFile);
        eval('$ffmpeg =get_ffmpeg(true)." -y -ss {$duration} -t {$howLong} -i {$pathFileNameE} -vf fps=10,scale=320:-1:flags=lanczos,palettegen {$paletteFileE}";');
        $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
        exec($ffmpeg . " 2>&1", $output, $return_val);
        $time_end = microtime(true);
        $execution_time = ($time_end - $time_start);
        _error_log("getGif: takes {$execution_time} sec to complete");
        if ($return_val !== 0 && !file_exists($paletteFile)) {
            _error_log("Create palette Gif image error: {$ffmpeg} " . json_encode($output));
            return $global['systemRootPath'] . "view/img/notfound.gif";
        } else {
            // I've discovered that if the ss parameter comes before the input flag, a tremendous time penalty is avoided.
            // Also I've developed this ffmpeg line to allow unusual aspect videos to be letter boxed
            // so that they don't get rendered incorrectly on the AVideo site. https://superuser.com/a/891478

            eval('$ffmpeg =get_ffmpeg()." -ss {$duration} -t {$howLong} -i {$pathFileNameE} -i {$paletteFileE} -filter_complex \"fps=10,scale=(iw*sar)*min(320/(iw*sar)\,180/ih):ih*min(320/(iw*sar)\,180/ih):flags=lanczos[x];[x][1:v]paletteuse, pad=320:180:(320-iw*min(320/iw\,180/ih))/2:(180-ih*min(320/iw\,180/ih))/2\" {$destinationFileE}";');
            $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
            exec($ffmpeg . " 2>&1", $output, $return_val);
            if ($return_val !== 0 && !file_exists($destinationFile)) {
                _error_log("Create Gif image error 1: {$ffmpeg} " . json_encode($output));
                eval('$ffmpeg =get_ffmpeg()." -ss {$duration} -t {$howLong} -i {$pathFileNameE} -i {$pathFileNameE}palette.png -filter_complex \"fps=10,scale=320:-1:flags=lanczos[x];[x][1:v]paletteuse\" {$destinationFileE}";');
                $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
                exec($ffmpeg . " 2>&1", $output, $return_val);
                if ($return_val !== 0 && !file_exists($destinationFile)) {
                    _error_log("Create Gif Image error 2: {$ffmpeg} " . json_encode($output));
                    return $global['systemRootPath'] . "view/img/notfound.gif";
                } else {
                    return $destinationFile;
                }
            } else {
                return $destinationFile;
            }
        }
    }

    public static function getWebpImage($pathFileName, $seconds = 5, $howLong = 3)
    {
        //_error_log("getWebpImage");
        if (preg_match('/\.mp3$/', $pathFileName)) {
            _error_log("getWebpImage: do not create files from MP3 " . $pathFileName);
            return false;
        }
        if (!file_exists($pathFileName)) {
            _error_log("getWebpImage: error file does not exist " . $pathFileName);
            return false;
        }
        global $global;
        $destinationFile = "{$pathFileName}.webp";
        // do not encode again
        if (file_exists($destinationFile)) {
            return $destinationFile;
        }
        if ($seconds > 600) {
            $seconds = 600;
        }
        $duration = static::parseSecondsToDuration($seconds);
        $time_start = microtime(true);
        //_error_log("getWebpImage: Starts");
        //generate a palette:
        /**
         * @var string $ffmpeg
         */
        $pathFileNameE = escapeshellarg($pathFileName);
        $destinationFileE = escapeshellarg($destinationFile);
        eval('$ffmpeg =get_ffmpeg()." -y -ss {$duration} -t {$howLong} -i {$pathFileNameE} -vcodec libwebp -lossless 1 '
            . '-vf fps=10,' . getFFmpegScaleToForceOriginalAspectRatio(640, 360) . ' '
            . '-q 60 -preset default -loop 0 -an {$destinationFileE}";');
        $ffmpeg = removeUserAgentIfNotURL($ffmpeg);
        exec($ffmpeg . " 2>&1", $output, $return_val);
        $time_end = microtime(true);
        $execution_time = ($time_end - $time_start);
        _error_log("getWebpImage: takes {$execution_time} sec to complete {$destinationFile}");
        if ($return_val !== 0 && !file_exists($destinationFile)) {
            _error_log("getWebpImage:  Image error : {$ffmpeg} " . json_encode($output));
            return $global['systemRootPath'] . "view/img/notfound.gif";
        } else {
            return $destinationFile;
        }
    }

    public function delete()
    {
        global $global;

        _error_log("delete() called for ID={$this->id}");

        if (empty($this->id)) {
            _error_log("delete() aborted: empty ID");
            return false;
        }

        _error_log("delete() deleting tmp files 1...");
        $files = glob("{$global['systemRootPath']}videos/{$this->id}_tmpFile*");
        foreach ($files as $file) {
            if (is_file($file)) {
                _error_log("delete() unlinking file: {$file}");
                unlink($file);
            } else {
                _error_log("delete() removing directory: {$file}");
                rrmdir($file);
            }
        }

        _error_log("delete() deleting tmp files 2...");
        $files = glob("{$global['systemRootPath']}videos/avideoTmpFile_{$this->id}*");
        foreach ($files as $file) {
            if (is_file($file)) {
                _error_log("delete() unlinking avideoTmpFile: {$file}");
                @unlink($file);
            } else {
                _error_log("delete() removing avideoTmpFile dir: {$file}");
                @rrmdir($file);
            }
        }

        _error_log("delete() deleting pytube downloads...");
        $files = glob("{$global['systemRootPath']}videos/pytube/video_download_{$this->id}");
        foreach ($files as $file) {
            _error_log("delete() removing pytube download dir: {$file}");
            @rrmdir($file);
        }

        _error_log("delete() calling deleteOriginal()...");
        $this->deleteOriginal();

        if (!empty($global['progressiveUpload'])) {
            _error_log("delete() progressiveUpload enabled, deleting file via Upload::deleteFile()");
            Upload::deleteFile($this->id);
        }

        _error_log("delete() setting streamer log...");
        self::setStreamerLog($this->id, 'Files Deleted', Encoder::LOG_TYPE_INFO);

        _error_log("delete() calling parent::delete()");
        return parent::delete();
    }


    private function deleteOriginal()
    {
        global $global;
        if (empty($this->id)) {
            return false;
        }
        $files = glob("{$global['systemRootPath']}videos/original_" . $this->getFilename() . "*"); // get all file names
        foreach ($files as $file) { // iterate files
            if (is_file($file)) {
                // delete file
                unlink($file);
            }
        }
        return true;
    }

    public static function checkList()
    {
        // is videos writeble
    }

    public static function parseDurationToSeconds($str)
    {
        $durationParts = explode(":", $str);
        if (empty($durationParts[1])) {
            return 0;
        }
        $minutes = intval(intval($durationParts[0]) * 60) + intval($durationParts[1]);
        return intval($durationParts[2]) + ($minutes * 60);
    }

    public static function formatDuration($str)
    {
        $seconds = 0;
        if (preg_match('/^[0-9]+$/', $str)) { // seconds only
            $seconds = $str;
        } elseif (preg_match('/^[0-9]+:[0-9]+$/', $str)) { // seconds and minutes
            $durationParts = explode(":", $str);
            $seconds = intval(($durationParts[0]) * 60) + intval($durationParts[1]);
        } elseif (preg_match('/^[0-9]+:[0-9]+:[0-9]+$/', $str)) { // seconds and minutes
            $durationParts = explode(":", $str);
            $seconds = intval(($durationParts[0]) * 60 * 60) + (($durationParts[1]) * 60) + intval($durationParts[2]);
        }
        return self::parseSecondsToDuration($seconds);
    }

    public static function parseSecondsToDuration($int)
    {
        $seconds = $int % 60;
        if ($seconds < 10) {
            $seconds = "0{$seconds}";
        }
        $minutes = floor(($int / 60) % 60);
        if ($minutes < 10) {
            $minutes = "0{$minutes}";
        }
        $hours = floor($int / (60 * 60));
        if ($hours < 10) {
            $hours = "0{$hours}";
        }

        return "{$hours}:{$minutes}:{$seconds}";
    }

    /**
     *
     * @param string $link channel link
     * @return array {"url": "DeHSfLqwqxg", "_type": "url", "ie_key": "Youtube", "id": "DeHSfLqwqxg", "title": "COMMERCIALS IN REAL LIFE"}
     */
    public static function getReverseVideosJsonListFromLink($link, $streamers_id, $addOauthFromProvider = '')
    {
        $link = escapeshellarg($link);
        $cmd = self::getYouTubeDLCommand($addOauthFromProvider, $streamers_id) . "  --no-check-certificate --force-ipv4 --skip-download  --playlist-reverse --flat-playlist -j  {$link}";
        _error_log("Get ReverseVideosJsonListFromLink List $cmd \n");
        exec($cmd . "  2>&1", $output, $return_val);
        if ($return_val !== 0) {
            _error_log("Get ReverseVideosJsonListFromLink List Error: $cmd \n" . print_r($output, true));
            if (empty($addOauthFromProvider) && isYouTubeUrl($link) && Encoder::streamerHasOauth('youtube', $streamers_id)) {
                return self::getReverseVideosJsonListFromLink($link, $streamers_id, 'youtube');
            }
            return false;
        } else {
            $list = [];
            foreach ($output as $value) {
                $list[] = json_decode($value);
            }
            return $list;
        }
    }

    public static function getTitleFromLink($link, $streamers_id, $addOauthFromProvider = '')
    {
        if (self::isPythonAndPytubeInstalled() && isYouTubeUrl($link)) {
            $resp = self::getTitleFromLinkWithPytube($link);
            if (!empty($resp)) {
                return array('error' => false, 'output' => $resp);
            }
        }
        $prepend = '';
        if (!isWindows()) {
            $prepend = 'LC_ALL=en_US.UTF-8 ';
        }

        $link = str_replace("'", '', $link);
        $link = escapeshellarg($link);
        $response = array('error' => true, 'output' => '');
        $cmd = $prepend . self::getYouTubeDLCommand($addOauthFromProvider, $streamers_id) . "  --no-check-certificate --no-playlist --force-ipv4 --skip-download -e {$link}";
        exec($cmd . "  2>&1", $output, $return_val);
        if ($return_val !== 0) {
            _error_log("getTitleFromLink: Get Title Error: $cmd \n" . print_r($output, true));
            if (empty($addOauthFromProvider) && isYouTubeUrl($link) && Encoder::streamerHasOauth('youtube', $streamers_id)) {
                return self::getTitleFromLink($link, $streamers_id, 'youtube');
            }
            $friendlyError = self::getFriendlyYtdlpError($output);
            $response['output'] = $friendlyError !== null ? array($friendlyError) : $output;
        } else {
            _error_log("getTitleFromLink: Get Title: $cmd \n" . print_r($output, true));
            $response['output'] = end($output);
            $response['error'] = false;
        }

        return $response;
    }

    public static function getDurationFromLink($link, $streamers_id, $addOauthFromProvider = '')
    {
        if (self::isPythonAndPytubeInstalled() && isYouTubeUrl($link)) {
            $resp = self::getDurationFromLinkWithPytube($link);
            if (!empty($resp)) {
                return static::parseSecondsToDuration($resp);
            }
        }
        $link = escapeshellarg($link);
        $cmd = self::getYouTubeDLCommand($addOauthFromProvider, $streamers_id) . "  --no-check-certificate --no-playlist --force-ipv4 --get-duration --skip-download {$link}";
        exec($cmd . "  2>&1", $output, $return_val);
        if ($return_val !== 0) {
            if (empty($addOauthFromProvider) && isYouTubeUrl($link)) {
                return self::getDurationFromLink($link, $streamers_id,  'youtube');
            }
            return false;
        } else {
            $line = end($output);
            if (preg_match('/^[0-9:]+$/', $line)) {
                return self::formatDuration($line);
            } else {
                _error_log("Could not get duration {$cmd} " . json_encode($output));
                return "EE:EE:EE";
            }
        }
    }

    public static function getThumbsFromLink($link, $streamers_id, $returnFileName = false, $addOauthFromProvider = '')
    {
        if (self::isPythonAndPytubeInstalled() && isYouTubeUrl($link)) {
            $resp = self::getThumbsFromLinkWithPytube($link, $returnFileName);
            if (!empty($resp)) {
                return $resp;
            }
        }

        $link = str_replace(array('"', "'"), array('', ''), $link);
        $link = escapeshellarg($link);

        $tmpfname = _get_temp_file('thumbs');

        // Modify the command to try fetching the highest resolution thumbnail
        $cmd = self::getYouTubeDLCommand($addOauthFromProvider, $streamers_id) .
            " --no-check-certificate --no-playlist --force-ipv4 --write-thumbnail --skip-download " .
            "-o \"{$tmpfname}.%(ext)s\" --convert-thumbnails jpg {$link}";

        exec($cmd . " 2>&1", $output, $return_val);
        _error_log("getThumbsFromLink: {$cmd}");

        if ($return_val !== 0) {
            _error_log("getThumbsFromLink: Error: " . json_encode($output));
            if (empty($addOauthFromProvider) && isYouTubeUrl($link)) {
                return self::getThumbsFromLink($link, $streamers_id, $returnFileName, 'youtube');
            }
        }

        $returnTmpfname = $tmpfname . ".jpg";
        if (!@filesize($returnTmpfname)) {
            if (@filesize($tmpfname . '.webp')) {
                $returnTmpfname = $tmpfname . '.webp';
            } elseif (@filesize($tmpfname . '.jpg')) {
                $returnTmpfname = $tmpfname . '.jpg';
            }
        }

        _error_log("getThumbsFromLink: found file : {$returnFileName}");
        if ($returnFileName) {
            return $returnTmpfname;
        } else {
            $content = url_get_contents($returnTmpfname);
            //unlink($returnTmpfname);
            return $content;
        }
    }


    public static function getDescriptionFromLink($link, $streamers_id, $addOauthFromProvider = '')
    {
        if (empty($link)) {
            return '';
        }

        if (self::isPythonAndPytubeInstalled() && isYouTubeUrl($link)) {
            $resp = self::getDescriptionFromLinkWithPytube($link);
            if (!empty($resp)) {
                return $resp;
            }
        }
        $link = escapeshellarg($link);
        $tmpfname = _get_temp_file('thumbs');
        $cmd = self::getYouTubeDLCommand($addOauthFromProvider, $streamers_id) . "  --no-check-certificate --no-playlist --force-ipv4 --write-description --skip-download  -o \"{$tmpfname}\" {$link}";
        exec($cmd . "  2>&1", $output, $return_val);
        if ($return_val !== 0) {
            if (empty($addOauthFromProvider) && isYouTubeUrl($link)) {
                return self::getDescriptionFromLink($link, $streamers_id, 'youtube');
            }
            @unlink($tmpfname . ".description");
            return false;
        } else {
            $content = url_get_contents($tmpfname . ".description");
            @unlink($tmpfname . ".description");
            return $content;
        }
    }

    public static function streamerHasOauth($OauthFromProvider, $streamers_id = 0)
    {
        if (empty($streamers_id)) {
            $streamers_id = Login::getStreamerId();
        }
        if (!empty($streamers_id)) {
            $accessToken = Streamer::getAccessToken($streamers_id, $OauthFromProvider);
            if (!empty($accessToken)) {
                _error_log("streamerHasOauth($OauthFromProvider, $streamers_id) accessToken found");
                return $accessToken;
            } else {
                _error_log("streamerHasOauth($OauthFromProvider, $streamers_id) accessToken not found");
                return false;
            }
        } else {
            _error_log("streamerHasOauth($OauthFromProvider, $streamers_id) streamers_id not found");
            return false;
        }
    }

    /**
     * Detects yt-dlp failures caused by the optional curl_cffi dependency
     * being missing (needed for browser-impersonation anti-bot bypass, e.g.
     * Dailymotion), and returns an actionable message instead of the raw
     * technical yt-dlp output. Returns null if the text doesn't match.
     */
    public static function getFriendlyYtdlpError($outputText)
    {
        if (is_array($outputText)) {
            $outputText = implode("\n", $outputText);
        }
        if (preg_match('/attempting impersonation, but none of these impersonate targets are available/i', $outputText)) {
            return "This site requires browser impersonation to bypass anti-bot protection, but the required 'curl_cffi' python package is not installed on the server. Install it with: pip3 install -U --break-system-packages curl_cffi (then retry).";
        }
        return null;
    }

    /**
     * --js-runtimes was only added in a relatively recent yt-dlp release, and
     * some installs (older version, distro package, standalone binary) don't
     * support it and hard-fail with "no such option" for every download.
     * Check --help output once per request instead of assuming it's there.
     */
    public static function ytdlSupportsJsRuntimesFlag($ytdlBin)
    {
        static $cache = [];
        if (isset($cache[$ytdlBin])) {
            return $cache[$ytdlBin];
        }
        $help = shell_exec(escapeshellarg($ytdlBin) . " --help 2>&1");
        $supported = !empty($help) && strpos($help, '--js-runtimes') !== false;
        $cache[$ytdlBin] = $supported;
        return $supported;
    }

    /**
     * Read the yt-dlp output file and extract error messages for clearer logging
     * @param string $progressFile Path to the progress/output file
     * @return string The extracted error message or a summary of the output
     */
    public static function getYtdlpErrorFromFile($progressFile)
    {
        if (!file_exists($progressFile)) {
            return "Progress file not found: {$progressFile}";
        }

        $content = @file_get_contents($progressFile);
        if (empty($content)) {
            return "Progress file is empty or unreadable";
        }

        $friendlyError = self::getFriendlyYtdlpError($content);
        if ($friendlyError !== null) {
            return $friendlyError;
        }

        // Look for common yt-dlp error patterns
        $errorPatterns = [
            '/ERROR:\s*(.+)/i',
            '/WARNING:\s*(.+)/i',
            '/Sign in to confirm (you\'?re not a bot|your age)/i',
            '/Video unavailable/i',
            '/Private video/i',
            '/This video is not available/i',
            '/Unable to extract/i',
            '/HTTP Error \d+/i',
            '/This video has been removed/i',
            '/copyright/i',
            '/age-restricted/i',
            '/members-only/i',
            '/premium/i',
            '/This video requires payment/i',
            '/confirm your age/i',
            '/bot detection/i',
        ];

        $errors = [];
        foreach ($errorPatterns as $pattern) {
            if (preg_match_all($pattern, $content, $matches)) {
                foreach ($matches[0] as $match) {
                    $errors[] = trim($match);
                }
            }
        }

        if (!empty($errors)) {
            // Return unique errors, limited to avoid extremely long messages
            $uniqueErrors = array_unique($errors);
            return implode(' | ', array_slice($uniqueErrors, 0, 5));
        }

        // If no specific error found, return last lines of output (likely contains the error)
        $lines = array_filter(explode("\n", trim($content)));
        if (count($lines) > 0) {
            // Get last 3 non-empty lines
            $lastLines = array_slice($lines, -3);
            return "Last output: " . implode(' ', array_map('trim', $lastLines));
        }

        return "Unknown error (no output captured)";
    }

    /**
     * Check if a JavaScript runtime (Deno or Node.js) is installed and accessible
     * This is required by yt-dlp for YouTube downloads since YouTube now uses JS protection
     *
     * @return array ['available' => bool, 'runtime' => string|null, 'path' => string|null, 'error' => string|null]
     */
    public static function checkJSRuntimeAvailable()
    {
        static $cachedResult = null;

        // Return cached result if already checked
        if ($cachedResult !== null) {
            return $cachedResult;
        }

        $result = [
            'available' => false,
            'runtime' => null,
            'path' => null,
            'error' => null,
            'deno' => ['installed' => false, 'path' => null, 'accessible' => false],
            'nodejs' => ['installed' => false, 'path' => null, 'accessible' => false]
        ];

        // Check Deno
        $denoPaths = [
            '/usr/local/bin/deno',
            '/usr/bin/deno',
            '/root/.deno/bin/deno'
        ];

        // Try to find deno via 'which' if not in known paths
        $whichDeno = trim(shell_exec("which deno 2>/dev/null") ?? '');
        if (!empty($whichDeno) && !in_array($whichDeno, $denoPaths)) {
            array_unshift($denoPaths, $whichDeno);
        }

        foreach ($denoPaths as $path) {
            if (file_exists($path)) {
                $result['deno']['installed'] = true;
                $result['deno']['path'] = $path;

                // Check if accessible by actually running it
                $output = shell_exec("$path --version 2>&1");
                if (!empty($output) && stripos($output, 'deno') !== false) {
                    $result['deno']['accessible'] = true;
                    $result['available'] = true;
                    $result['runtime'] = 'deno';
                    $result['path'] = $path;
                }
                break;
            }
        }

        // If deno not found via file_exists, try running it directly
        if (!$result['deno']['installed']) {
            $output = shell_exec("deno --version 2>&1");
            if (!empty($output) && stripos($output, 'deno') !== false) {
                $denoPath = trim(shell_exec("command -v deno 2>/dev/null") ?? '');
                $result['deno']['installed'] = true;
                $result['deno']['path'] = !empty($denoPath) ? $denoPath : 'deno';
                $result['deno']['accessible'] = true;
                $result['available'] = true;
                $result['runtime'] = 'deno';
                $result['path'] = $result['deno']['path'];
            }
        }

        // Check Node.js (some distros use 'nodejs' binary name instead of 'node')
        $nodePaths = [
            '/usr/local/bin/node',
            '/usr/bin/node',
            '/usr/bin/nodejs',
            '/usr/local/bin/nodejs'
        ];

        // Try to find node via 'which' if not in known paths
        $whichNode = trim(shell_exec("which node 2>/dev/null") ?? '');
        if (!empty($whichNode) && !in_array($whichNode, $nodePaths)) {
            array_unshift($nodePaths, $whichNode);
        }

        foreach ($nodePaths as $path) {
            if (file_exists($path)) {
                $result['nodejs']['installed'] = true;
                $result['nodejs']['path'] = $path;

                // Check if accessible by actually running it
                $output = shell_exec("$path --version 2>&1");
                if (!empty($output) && preg_match('/v\d+/', $output)) {
                    $result['nodejs']['accessible'] = true;
                    if (!$result['available']) {
                        $result['available'] = true;
                        $result['runtime'] = 'node';
                        $result['path'] = $path;
                    }
                }
                break;
            }
        }

        // If node not found via file_exists, try running it directly
        if (!$result['nodejs']['installed']) {
            $output = shell_exec("node --version 2>&1");
            if (!empty($output) && preg_match('/v\d+/', $output)) {
                $nodePath = trim(shell_exec("command -v node 2>/dev/null") ?? '');
                $result['nodejs']['installed'] = true;
                $result['nodejs']['path'] = !empty($nodePath) ? $nodePath : 'node';
                $result['nodejs']['accessible'] = true;
                if (!$result['available']) {
                    $result['available'] = true;
                    $result['runtime'] = 'node';
                    $result['path'] = $result['nodejs']['path'];
                }
            }
        }

        // Set error message if not available
        if (!$result['available']) {
            $errorParts = [];

            if (!$result['deno']['installed'] && !$result['nodejs']['installed']) {
                $errorParts[] = "Neither Deno nor Node.js is installed";
            } else {
                if ($result['deno']['installed'] && !$result['deno']['accessible']) {
                    $errorParts[] = "Deno is installed at {$result['deno']['path']} but not accessible";
                }
                if ($result['nodejs']['installed'] && !$result['nodejs']['accessible']) {
                    $errorParts[] = "Node.js is installed at {$result['nodejs']['path']} but not accessible";
                }
            }

            $result['error'] = implode('. ', $errorParts) . ". Run 'php install/checkJSRuntime.php' for installation instructions (Ubuntu only).";
        }

        $cachedResult = $result;
        return $result;
    }

    /**
     * Returns an array of different download strategies to try as fallbacks
     * Each strategy uses a different approach to maximize chances of success
     */
    private static function getYoutubeDlStrategies($addOauthFromProvider, $streamers_id, $tmpfname, $videoURL)
    {
        global $global;

        $baseCmd = self::getYouTubeDLCommand($addOauthFromProvider, $streamers_id);
        $ytdlPath = "/usr/local/bin/yt-dlp";
        $youtubeDlPath = "/usr/local/bin/youtube-dl";

        // Check for cookies file
        $cookiesOption = '';
        $cookiesPaths = [
            '/var/www/.config/yt-dlp/cookies.txt',
            '/root/.config/yt-dlp/cookies.txt',
            '/var/www/.cache/youtube_cookies.txt',
        ];
        if (!empty($global['yt-dlp-cookies'])) {
            array_unshift($cookiesPaths, $global['yt-dlp-cookies']);
        }
        foreach ($cookiesPaths as $cookiesPath) {
            if (file_exists($cookiesPath)) {
                $cookiesOption = ' --cookies ' . escapeshellarg($cookiesPath);
                break;
            }
        }

        $strategies = [];

        // Strategy 1: Default - best quality MP4
        // Fallback chain matters: some sites (e.g. Dailymotion) have no bestaudio[ext=m4a]
        // format, so the old "/mp4" fallback silently picked a video-only mp4 (exit code 0,
        // no audio). "bestvideo+bestaudio/best" (no ext filter) is added before giving up.
        $strategies[] = [
            'name' => 'Default (best MP4)',
            'cmd' => "{$baseCmd} --no-check-certificate --force-ipv4 --no-playlist -k --merge-output-format mp4 -o {$tmpfname}.mp4 -f 'bestvideo[ext=mp4]+bestaudio[ext=m4a]/bestvideo+bestaudio/best' {$videoURL}"
        ];

        // Strategy 2: Try with web client (default, most compatible)
        if (file_exists($ytdlPath)) {
            $strategies[] = [
                'name' => 'Web client',
                'cmd' => "{$ytdlPath} --extractor-args 'youtube:player_client=web' --no-check-certificate --force-ipv4 --no-playlist -k -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        // Strategy 3: Try with mweb client (mobile web, often works when others fail)
        if (file_exists($ytdlPath)) {
            $strategies[] = [
                'name' => 'Mobile Web client',
                'cmd' => "{$ytdlPath} --extractor-args 'youtube:player_client=mweb' --no-check-certificate --force-ipv4 --no-playlist -k -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        // Strategy 4: Try with cookies if available
        if (!empty($cookiesOption)) {
            $strategies[] = [
                'name' => 'With cookies',
                'cmd' => "{$baseCmd}{$cookiesOption} --no-check-certificate --force-ipv4 --no-playlist -k -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        // Strategy 5: Accept any format (more flexible)
        $strategies[] = [
            'name' => 'Any format',
            'cmd' => "{$baseCmd} --no-check-certificate --force-ipv4 --no-playlist -k -o '{$tmpfname}.%(ext)s' {$videoURL}"
        ];

        // Strategy 6: Try with legacy server connect (helps with some servers)
        if (file_exists($ytdlPath)) {
            $strategies[] = [
                'name' => 'Legacy server connect',
                'cmd' => "{$ytdlPath} --legacy-server-connect --no-check-certificate --force-ipv4 --no-playlist -k -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        // Strategy 7: Try with web_embedded client
        if (file_exists($ytdlPath)) {
            $strategies[] = [
                'name' => 'Web Embedded client',
                'cmd' => "{$ytdlPath} --extractor-args 'youtube:player_client=web_embedded' --no-check-certificate --no-playlist -k -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        // Strategy 8: Fallback to youtube-dl if available
        if (file_exists($youtubeDlPath)) {
            $strategies[] = [
                'name' => 'youtube-dl fallback',
                'cmd' => "{$youtubeDlPath} --no-check-certificate --force-ipv4 --no-playlist -k -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        // Strategy 9: Minimal options (remove all extra flags)
        if (file_exists($ytdlPath)) {
            $strategies[] = [
                'name' => 'Minimal options',
                'cmd' => "{$ytdlPath} -o {$tmpfname}.mp4 {$videoURL}"
            ];
        }

        return $strategies;
    }

    public static function getYouTubeDLCommand($addOauthFromProvider = '', $streamers_id = 0, $forceYoutubeDL = false)
    {
        global $global;
        $cacheDir = '/var/www/.cache/';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir);
        }

        $ytdl = "youtube-dl ";
        if (!empty($global['youtube-dl'])) {
            $ytdl = $global['youtube-dl'] . ' ';
        } elseif (empty($forceYoutubeDL) && file_exists("/usr/local/bin/yt-dlp")) {
            $ytdl = "/usr/local/bin/yt-dlp ";
        } elseif (file_exists("/usr/local/bin/youtube-dl")) {
            $ytdl = "/usr/local/bin/youtube-dl ";
        }

        // Add YouTube workaround options to handle common yt-dlp issues
        // This helps bypass YouTube's bot detection and API changes
        $ytdlExtraOptions = '';

        // Use alternate player clients to bypass restrictions
        if (strpos($ytdl, 'yt-dlp') !== false) {
            $ytdlExtraOptions .= ' --extractor-retries 3';
            // Don't specify player_client - let yt-dlp use its built-in defaults
            // Specifying clients can cause issues if yt-dlp is outdated
            // IMPORTANT: Update yt-dlp frequently with: yt-dlp -U or pip install -U yt-dlp
            // Add sleep between requests to avoid rate limiting
            $ytdlExtraOptions .= ' --sleep-requests 1';
            // Add retry for fragments (keep low since we have multiple strategies)
            $ytdlExtraOptions .= ' --fragment-retries 3';
            // Ignore errors and continue if possible
            $ytdlExtraOptions .= ' --ignore-errors';
            // Use a realistic browser user agent
            $ytdlExtraOptions .= ' --user-agent "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36"';

            // Explicitly set JS runtimes with full paths so yt-dlp finds them even if www-data has a limited PATH
            $jsRuntimeCheck = self::checkJSRuntimeAvailable();
            if (!empty($jsRuntimeCheck['available']) && self::ytdlSupportsJsRuntimesFlag(trim($ytdl))) {
                $jsRuntimes = [];
                if (!empty($jsRuntimeCheck['deno']['accessible']) && !empty($jsRuntimeCheck['deno']['path'])) {
                    $jsRuntimes[] = 'deno:' . $jsRuntimeCheck['deno']['path'];
                }
                if (!empty($jsRuntimeCheck['nodejs']['accessible']) && !empty($jsRuntimeCheck['nodejs']['path'])) {
                    $jsRuntimes[] = 'node:' . $jsRuntimeCheck['nodejs']['path'];
                }
                if (!empty($jsRuntimes)) {
                    $ytdlExtraOptions .= ' --js-runtimes ' . implode(',', $jsRuntimes);
                    _error_log("getYouTubeDLCommand: JS runtimes detected: " . implode(',', $jsRuntimes));
                }
            } elseif (!empty($jsRuntimeCheck['available'])) {
                _error_log("getYouTubeDLCommand: JS runtime available but yt-dlp does not support --js-runtimes, skipping");
            } else {
                _error_log("getYouTubeDLCommand: WARNING - No JS runtime available! " . ($jsRuntimeCheck['error'] ?? 'unknown error'));
            }

            // Optional: Check for cookies file (only if admin has set one up for the server)
            $cookiesPaths = [
                '/var/www/.config/yt-dlp/cookies.txt',
                '/root/.config/yt-dlp/cookies.txt',
                $cacheDir . 'youtube_cookies.txt',
            ];
            if (!empty($global['yt-dlp-cookies'])) {
                array_unshift($cookiesPaths, $global['yt-dlp-cookies']);
            }
            foreach ($cookiesPaths as $cookiesPath) {
                if (file_exists($cookiesPath)) {
                    $ytdlExtraOptions .= ' --cookies ' . escapeshellarg($cookiesPath);
                    _error_log("getYouTubeDLCommand: Using cookies from {$cookiesPath}");
                    break;
                }
            }
        }

        $ytdl .= $ytdlExtraOptions;

        if (!empty($addOauthFromProvider) || !empty($global['usingOauth'])) {
            $accessToken = self::streamerHasOauth($addOauthFromProvider, $streamers_id);
            if (empty($accessToken)) {
                _error_log("getYouTubeDLCommand($addOauthFromProvider, $streamers_id, $forceYoutubeDL) accessToken is empty");
                return $ytdl;
            } else {
                $global['usingOauth'] = 1;
                $ytdl .= ' --add-header ' . escapeshellarg("Authorization: Bearer {$accessToken}") . ' ';
            }
        }
        _error_log("getYouTubeDLCommand($addOauthFromProvider, $streamers_id, $forceYoutubeDL)");
        return $ytdl;
    }

    public static function setStreamerLog($encoder_queue_id, $msg, $type)
    {
        global $global;
        $encoder = new Encoder($encoder_queue_id);
        $return_vars = json_decode($encoder->getReturn_vars());
        if (empty($return_vars->videos_id)) {
            return false;
        }
        $target = "objects/aVideoEncoderLog.json.php";
        $postFields = array(
            'msg' => redactPasswordsForLog($msg), // the Streamer writes it in the log of the video
            'type' => $type,
            'videos_id' => $return_vars->videos_id,
        );
        $response = self::sendToStreamer($target, $postFields, $return_vars, $encoder);
        if (!empty($response->doNotRetry)) {
            _error_log("sendToStreamer timeout. Not retrying.");
            // notifyStreamer=false: we are ALREADY inside the streamer-log path here, so routing
            // this failure back through setStatus()/setStatus_obs()'s streamer-log side effect
            // would recurse (setStreamerLog -> setStatusError -> setStatus -> setStreamerLog).
            self::setStatusError($encoder_queue_id, "sendToStreamer timeout. Not retrying.", false, false);
        }
        return $response;
    }

    public static function getVideosId($encoder_queue_id)
    {
        $e = new Encoder($encoder_queue_id);

        $rv = $e->getReturn_vars();
        if (!empty($rv)) {
            $json = json_decode($rv);
        }
        if (!empty($json)) {
            $obj = $json;
            _error_log("queue: Encoder::sendFile done line=" . __LINE__ . ' ' . json_encode($json));
        } else {
            $obj = new stdClass();
        }
        if (!empty($obj->videos_id)) {
            return $obj;
        }
        $obj->videos_id = 0;
        $obj->video_id_hash = '';
        _error_log("Encoder::getVideosId queue_id={$encoder_queue_id} attempting metadata-only bootstrap because videos_id is empty");
        $response = $e->getNewVideosId($obj);
        _error_log("queue: Encoder::getNewVideosId done line=" . __LINE__ . ' ' . jsonEncodeForLog($response));
        $obj = self::mergeVideoIdentifiersFromResponse($obj, $response, $e);
        if (empty($obj->videos_id)) {
            _error_log("Encoder::getVideosId queue_id={$encoder_queue_id} metadata-only bootstrap did not return videos_id response=" . jsonEncodeForLog($response));
        }

        $e->setReturn_vars(json_encode($obj));
        $e->save();
        return $obj;
    }
}

function stream_notification_callback($notification_code, $severity, $message, $message_code, $bytes_transferred, $bytes_max)
{
    global $global;
    static $filesize = null;
    switch ($notification_code) {
        case STREAM_NOTIFY_RESOLVE:
        case STREAM_NOTIFY_AUTH_REQUIRED:
        case STREAM_NOTIFY_COMPLETED:
        case STREAM_NOTIFY_FAILURE:
        case STREAM_NOTIFY_AUTH_RESULT:
            //var_dump($notification_code, $severity, $message, $message_code, $bytes_transferred, $bytes_max);
            //$txt = "Found the mime-type: ". $message;
            /* Ignore */
            break;
        case STREAM_NOTIFY_REDIRECTED:
            //echo "Being redirected to: ", $message;
            $txt = "Being redirected to: " . $message;
            break;

        case STREAM_NOTIFY_CONNECT:
            //echo "Connected...";
            $txt = "Connected...";
            break;

        case STREAM_NOTIFY_FILE_SIZE_IS:
            //echo "Got the filesize: ", $bytes_max;
            $txt = "Got the filesize: " . $bytes_max;
            break;

        case STREAM_NOTIFY_MIME_TYPE_IS:
            //echo "Found the mime-type: ", $message;
            $txt = "Found the mime-type: " . $message;
            break;

        case STREAM_NOTIFY_PROGRESS:
            //echo "Made some progress, downloaded ", $bytes_transferred, " so far";
            $p = number_format(($bytes_transferred / $bytes_max) * 100, 2);
            $txt = "[download]  {$p}% of {$bytes_max}Bytes";
            break;
    }
    $myfile = file_put_contents($global['systemRootPath'] . 'videos/' . $global['queue_id'] . '_tmpFile_downloadProgress.txt', $txt . PHP_EOL, FILE_APPEND | LOCK_EX);
}
