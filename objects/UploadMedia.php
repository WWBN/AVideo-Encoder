<?php

class UploadMedia
{
    // A chunk may end in the middle of a signature. Check the assembled prefix after
    // each write and validate the actual container only when the upload is finished.
    public static function unsafePrefix($path)
    {
        if (!is_file($path) || is_link($path)) {
            return true;
        }
        $prefix = file_get_contents($path, false, null, 0, 16384);
        return $prefix === false || preg_match('/<\?php\b|^\s*(?:<\?=|#!|<html\b|<!doctype\s+html|<script\b)/i', $prefix);
    }

    public static function hasMediaStream($path)
    {
        if (self::unsafePrefix($path) || !filesize($path)) {
            return false;
        }
        if (class_exists('finfo')) {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
            if (preg_match('~^(?:text/|image/|application/(?:pdf|zip|x-httpd-php|x-executable|x-dosexec))~i', (string) $mime)) {
                return false;
            }
        }
        // Local media containers only. Never let a playlist or a manifest fetch another input.
        $formats = 'mov,mp4,m4a,3gp,3g2,mj2,avi,flv,live_flv,mp3,wav,m4v,matroska,webm,asf,mpeg,mpegts,rm,ogg,flac,aac,ac3,aiff,amr,ape,au,dts,h264,hevc,mxf,opus,wv';
        $exit = execArgv([trim(get_ffprobe()), '-v', 'quiet', '-protocol_whitelist', 'file',
            '-format_whitelist', $formats, '-probesize', '5000000', '-analyzeduration', '5000000',
            '-show_entries', 'stream=codec_type', '-of', 'default=nw=1:nk=1', '-i', $path], $streams);
        return $exit === 0 && (in_array('video', $streams, true) || in_array('audio', $streams, true));
    }
}
