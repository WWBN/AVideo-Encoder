<?php

/**
 * Maps a source video to the 16:9 quality tiers (..., 720, 1080, ...).
 *
 * Comparing only the height drops the best tier of a widescreen source: a 1920x1040 or
 * 1920x800 film is a 1080p master, but 1040 < 1080. Landscape sources wider than 16:9 are
 * classified by width and fitted inside the 16:9 frame of the tier, never upscaled.
 * Everything else (16:9, 4:3, portrait, rotated) keeps the height-only behavior.
 */
class VideoTier
{
    // Cropped masters are often a few pixels narrower than the nominal width (e.g. 1916)
    const WIDTH_TOLERANCE_PERCENT = 2;

    // Request-local file facts only. Never cache a Streamer's settings or chosen tiers here.
    private static $probes = [];

    public static function sourcePath($path)
    {
        // Some callers already wrapped the local path as a shell argument. Keep literal
        // quotes in real file names, including apostrophes escaped by escapeshellarg().
        if (strlen($path) >= 2 && ($path[0] === '"' || $path[0] === "'")
            && $path[0] === substr($path, -1) && !is_file($path)) {
            $raw = substr($path, 1, -1);
            return $path[0] === "'" ? str_replace("'\\''", "'", $raw) : $raw;
        }
        return $path;
    }

    public static function ffmpegInputArgument($path)
    {
        $path = self::sourcePath($path);
        if (PHP_OS_FAMILY !== 'Windows' || strpbrk($path, '%!') === false) {
            return escapeshellarg($path);
        }
        // Windows escapeshellarg() replaces % and ! with spaces. Escape those two
        // characters outside the quoted segments, keeping the path a single argument.
        $parts = preg_split('/([%!])/', $path, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 ? '^' . $part : escapeshellarg($part);
        }
        return implode('', $parts);
    }

    public static function forget($path)
    {
        unset(self::$probes[self::sourcePath($path)]);
    }

    private static function fileVersion($path)
    {
        clearstatcache(true, $path);
        $stat = is_file($path) ? stat($path) : false;
        if (!$stat) {
            return null;
        }
        // Timestamps have second precision. A retry can overwrite a file in place with
        // the same length; sample both ends without hashing a multi-GB movie per tier.
        $head = file_get_contents($path, false, null, 0, 4096);
        $tail = $stat['size'] > 4096 ? file_get_contents($path, false, null, -4096) : '';
        return [$stat['dev'], $stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime'], md5($head . $tail)];
    }

    private static function probe($path)
    {
        $path = self::sourcePath($path);
        $version = self::fileVersion($path);
        if ($version !== null && (self::$probes[$path]['version'] ?? null) === $version) {
            return self::$probes[$path];
        }
        unset(self::$probes[$path]);

        // Pass the path as one literal argument. A shell would need separate escaping
        // and escapeshellarg() on Windows replaces literal percent and exclamation marks.
        // FFprobe 4.x rejects "stream_side_data" (named only since 5.0); the list exists in all.
        $exit = execArgv(array_merge(getFFprobeArgv(), ['-v', 'error', '-show_entries',
            'stream=codec_type,width,height,r_frame_rate,avg_frame_rate,field_order:stream_tags=rotate,language,title:stream_side_data_list'
            . ':stream_disposition=attached_pic:format=format_name', '-of', 'json', '-i', $path]), $lines);
        $info = json_decode(implode("\n", $lines), true);
        if ($exit !== 0 || !is_array($info['streams'] ?? null)) {
            _error_log("VideoTier: ffprobe failed for {$path}");
            return null;
        }
        $audio = [];
        $video = null;
        foreach ($info['streams'] as $stream) {
            $type = $stream['codec_type'] ?? ''; // FFprobe omits it for an unknown stream type
            if ($type === 'audio') {
                $audio[] = $stream;
            } elseif ($type === 'video' && ($video === null
                || (!empty($video['disposition']['attached_pic']) && empty($stream['disposition']['attached_pic'])))) {
                // FFmpeg encodes cover art when there is no other video: use its size, never enlarge it
                $video = $stream;
            }
        }
        $result = ['version' => $version, 'audio' => $audio, 'video' => $video,
            'format' => $info['format']['format_name'] ?? ''];
        if ($version !== null) {
            self::$probes[$path] = $result;
        }
        return $result;
    }

    public static function getAudioStreams($path)
    {
        return self::probe($path)['audio'] ?? [];
    }

    /** FFprobe data of the encoded video stream (never the cover of a movie), or an empty array. */
    public static function getVideoStream($path)
    {
        return self::probe($path)['video'] ?? [];
    }

    public static function hasNonAttachedVideo($path)
    {
        $video = self::probe($path)['video'] ?? null;
        return $video !== null && empty($video['disposition']['attached_pic']);
    }

    /**
     * Coded size of the first video stream.
     * @param string $pathFileName local source path
     * @return array|null ['width' => int, 'height' => int, 'wide' => bool, 'sideways' => bool]
     */
    public static function getDimensions($pathFileName)
    {
        $probe = self::probe($pathFileName);
        $stream = $probe['video'] ?? [];
        $width = intval($stream['width'] ?? 0);
        $height = intval($stream['height'] ?? 0);
        if ($width <= 0 || $height <= 0) {
            return null;
        }

        $rotation = $stream['tags']['rotate'] ?? 0;
        foreach ($stream['side_data_list'] ?? [] as $sideData) {
            $rotation = $sideData['rotation'] ?? $rotation;
        }
        $rotated = fmod((float) $rotation, 360.0) != 0;
        $image = !empty($stream['disposition']['attached_pic'])
            || preg_match('/^image2|_pipe$|^(gif|apng|ico)$/', $probe['format']);

        return [
            'width' => $width,
            'height' => $height,
            'wide' => !$rotated && !$image && $width * 9 > $height * 16,
            'sideways' => abs((int) round((float) $rotation)) % 180 === 90,
        ];
    }

    /** Height to compare with the tiers, or $default when the size is unknown. */
    public static function getTierHeight($pathFileName, $default = 0)
    {
        $source = self::getDimensions($pathFileName);
        if (empty($source)) {
            return $default;
        }
        if (!$source['wide']) {
            return $source['height'];
        }
        $tierHeight = intdiv($source['width'] * 9, 16);
        foreach (array_keys(Format::ENCODING_SETTINGS) as $tier) {
            if ($tierHeight < $tier && $source['width'] * 9 * 100 >= $tier * 16 * (100 - self::WIDTH_TOLERANCE_PERCENT)) {
                return $tier;
            }
        }
        return $tierHeight;
    }

    // FFmpeg scale=-2:height rounds to the nearest even width, including ties upwards.
    public static function scaledWidth($source, $height)
    {
        // Autorotation runs before the scale filter, but never changes tier selection.
        if ($source['sideways']) {
            return 2 * intval(round($height * $source['height'] / $source['width'] / 2));
        }
        return 2 * intval(round($height * $source['width'] / $source['height'] / 2));
    }

    /** Real output height of a tier, for scale=-2:height. Always even for widescreen sources. */
    public static function getOutputHeight($pathFileName, $tier)
    {
        $source = self::getDimensions($pathFileName);
        if (empty($source) || !$source['wide']) {
            return $tier;
        }
        $height = $source['height'];
        if ($source['width'] * 9 > $tier * 16) {
            $scaled = $tier * 16 * $height;
            $divisor = $source['width'] * 9;
            // 854x480 and 1366x768 are 16:9 rounded up to an even width: they miss the tier by
            // less than one pixel and keep its exact height
            $height = $height >= $tier && $scaled > ($tier - 1) * $divisor ? $tier : intdiv($scaled, $divisor);
        }
        $height -= $height % 2;
        // An odd source width can round up by a pixel, as can the near-16:9 exception.
        $frameWidth = 2 * round($tier * 8 / 9);
        if (self::scaledWidth($source, $height) > min($source['width'], $frameWidth)) {
            $height -= 2;
        }
        return max(2, $height);
    }
}
