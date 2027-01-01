<?php

if (!function_exists('monitorRecentHistory')) {
    function monitorRecentHistory()
    {
        global $global;
        try {
            $done = defined('Encoder::STATUS_DONE') ? Encoder::STATUS_DONE : 'done';
            $sql = 'SELECT q.id, q.title, s.siteURL, q.status, q.modified,'
                . ' TIMESTAMPDIFF(SECOND, q.created, q.modified) AS seconds'
                . ' FROM ' . Encoder::getTableName() . ' q'
                . ' LEFT JOIN ' . Streamer::getTableName() . ' s ON s.id = q.streamers_id'
                . " WHERE q.status IN ('" . $done . "', '" . Encoder::STATUS_ERROR . "')"
                . ' ORDER BY q.modified DESC, q.id DESC LIMIT 20';
            $result = $global['mysqli']->query($sql);
            if (!$result) {
                _error_log('monitorRecentHistory query failed: ' . $global['mysqli']->error);
                return [];
            }
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $result->free();
            return $rows;
        } catch (\Throwable $th) {
            _error_log('monitorRecentHistory: ' . $th->getMessage());
            return [];
        }
    }
}

if (!function_exists('monitorHistoryDuration')) {
    function monitorHistoryDuration($seconds)
    {
        if (!is_numeric($seconds) || $seconds < 0) {
            return '-';
        }
        $seconds = intval($seconds);
        if ($seconds >= 3600) {
            return sprintf(__('%dh %02dm %02ds', true), intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
        }
        if ($seconds >= 60) {
            return sprintf(__('%dm %02ds', true), intdiv($seconds, 60), $seconds % 60);
        }
        return sprintf(__('%ds', true), $seconds);
    }
}
