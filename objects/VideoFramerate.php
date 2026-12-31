<?php

/**
 * Keeps the frame rate of the source video (24, 25, 29.97, 50, 60, …) in the HLS renditions.
 *
 * ffmpeg could copy it by itself, but some sources report a useless rate (1000 or 90000 fps in
 * screen recordings, the field rate in interlaced video), so the value is read and checked here.
 */
class VideoFramerate
{
    const MAX = 120;
    // The bitrates of Format::ENCODING_SETTINGS are meant for this rate
    const BITRATE_REFERENCE = 30;
    // Renditions from this height may use more than 30 fps
    const HIGH_FRAMERATE_MIN_HEIGHT = 720;
    const LOW_RESOLUTION_MAX = 30;
    const HIGH_RESOLUTION_MAX = 60;
    const STANDARD = ['24000/1001', '24/1', '25/1', '30000/1001', '30/1', '48/1', '50/1', '60000/1001', '60/1', '100/1', '120000/1001', '120/1'];

    public static function toFloat($rate)
    {
        $parts = explode('/', (string) $rate);
        $denominator = floatval($parts[1] ?? 1);
        return $denominator > 0 ? floatval($parts[0]) / $denominator : 0.0;
    }

    /**
     * $source must already be safe for the shell, exactly as it is given to ffmpeg.
     * Returns a value for ffmpeg -r ("50/1", "24000/1001"), or $default when it is unknown.
     */
    public static function get($source, $default = '30')
    {
        $command = get_ffprobe() . " -v error -select_streams v:0 -show_entries stream=r_frame_rate,avg_frame_rate,field_order -of json {$source}";
        $info = json_decode((string) shell_exec($command), true);
        return self::choose($info['streams'][0] ?? [], $default);
    }

    public static function choose($stream, $default = '30')
    {
        $base = self::toFloat($stream['r_frame_rate'] ?? '');
        $average = self::toFloat($stream['avg_frame_rate'] ?? '');
        $interlaced = in_array($stream['field_order'] ?? '', ['tt', 'bb', 'tb', 'bt'], true);

        // Normal case. With a variable rate it is the highest one, so no movement is lost. Very high
        // values are trusted only when the average confirms them.
        if (!$interlaced && $base >= 1 && $base <= self::MAX && ($base <= 60 || $average >= $base * 0.9)) {
            return $stream['r_frame_rate'];
        }
        if ($average < 1) {
            return $default;
        }
        if ($average > self::MAX) {
            return self::MAX . '/1';
        }
        $closest = null;
        foreach (self::STANDARD as $rate) {
            if ($closest === null || abs(self::toFloat($rate) - $average) < abs(self::toFloat($closest) - $average)) {
                $closest = $rate;
            }
        }
        return abs(self::toFloat($closest) - $average) <= $average * 0.02 ? $closest : $stream['avg_frame_rate'];
    }

    /**
     * Frame rate for one HLS rendition. Below 720p the rate is at most 30 fps and from 720p at most 60 fps,
     * because small screens gain little from more frames and many devices cannot decode high rates.
     * The source rate is divided by a whole number (50 -> 25, 59.94 -> 29.97, 120 -> 30), never changed to
     * another family: 25 fps converted to 30 fps repeats frames and the movement stutters.
     */
    public static function forResolution($rate, $height)
    {
        $value = self::toFloat($rate);
        $max = $height >= self::HIGH_FRAMERATE_MIN_HEIGHT ? self::HIGH_RESOLUTION_MAX : self::LOW_RESOLUTION_MAX;
        if ($value <= 0) {
            return $rate;
        }
        // round() keeps 59.94 / 60 or 29.97 / 30 from counting as more than the maximum
        $divisor = (int) ceil(round($value / $max, 3));
        if ($divisor <= 1) {
            return $rate;
        }
        $parts = explode('/', (string) $rate);
        $numerator = (int) round(floatval($parts[0]));
        $denominator = (int) round(floatval($parts[1] ?? 1)) * $divisor;
        if ($numerator <= 0 || $denominator <= 0 || floatval($parts[0]) != $numerator) {
            return $max . '/1';
        }
        $gcd = self::gcd($numerator, $denominator);
        return ($numerator / $gcd) . '/' . ($denominator / $gcd);
    }

    /** Value for the FRAME-RATE attribute of the HLS master playlist, e.g. 29.970 */
    public static function toPlaylistAttribute($rate)
    {
        $value = self::toFloat($rate);
        return $value > 0 ? sprintf('%.3f', $value) : '';
    }

    private static function gcd($a, $b)
    {
        while ($b !== 0) {
            list($a, $b) = [$b, $a % $b];
        }
        return $a;
    }

    /** More frames need more data for the same picture quality: x1.33 at 50 fps, x1.5 from 60 fps. */
    public static function scaleBitrate($bitrate, $rate)
    {
        $extra = (self::toFloat($rate) - self::BITRATE_REFERENCE) / self::BITRATE_REFERENCE;
        return intval(round($bitrate * (1 + 0.5 * max(0, min(1, $extra)))));
    }
}
