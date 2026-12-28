<?php

// A Streamer posts webSiteRootURL and its API plugin secret (never in the URL, which is logged) to get the
// stream keys of its own playlists. Everybody else gets the same schedule without them.
// Runs first because objects/functions.php also declares isPIDRunning().
$keysSiteURL = '';
if (!empty($_POST['webSiteRootURL']) && !empty($_POST['APISecret']) && is_file(dirname(__FILE__) . '/../videos/configuration.php')) {
    // The configuration changes these; the schedule must be the same with and without a credential
    $originalTimezone = date_default_timezone_get();
    $originalDisplayErrors = ini_get('display_errors');
    try {
        require_once dirname(__FILE__) . '/../videos/configuration.php';
        require_once $global['systemRootPath'] . 'objects/Login.php';
        require_once $global['systemRootPath'] . 'objects/Streamer.php';
        session_write_close();
        if (Streamer::isSiteAPISecretValid($_POST['webSiteRootURL'], $_POST['APISecret'])) {
            $keysSiteURL = addLastSlash($_POST['webSiteRootURL']);
        }
    } catch (\Throwable $th) {
        error_log('videosListEPG: could not verify the site credential: ' . $th->getMessage());
    }
    date_default_timezone_set($originalTimezone);
    ini_set('display_errors', $originalDisplayErrors);
}

if (!function_exists('isPIDRunning')) {

    function isPIDRunning($pid)
    {
        return file_exists("/proc/$pid");
    }
}
error_reporting(E_ALL & ~E_DEPRECATED);
if (!empty($_REQUEST['date_default_timezone'])) {
    $dt = new DateTime();
    $dt->setTimezone(new DateTimeZone($_REQUEST['date_default_timezone']));
    date_default_timezone_set($_REQUEST['date_default_timezone']);
}

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');
$global['systemRootPath'] = dirname(__FILE__) . "/../";
$videosListToLivePath = $global['systemRootPath'] . 'videos/videosListToLive/';
$epg = new stdClass();
$epg->generated = time();
$epg->generated_date = date("Y-m-d H:i:s");
$epg->sites = array();
if (is_dir($videosListToLivePath)) {
    if ($dh = opendir($videosListToLivePath)) {
        while (($site = readdir($dh)) !== false) {
            if ($site == "." || $site == "..") {
                continue;
            }
            $dir = "{$videosListToLivePath}{$site}/epg/";
            if (is_dir($dir)) {
                if ($dh2 = opendir($dir)) {
                    while (($file2 = readdir($dh2)) !== false) {
                        if ($file2 == "." || $file2 == "..") {
                            continue;
                        }
                        $channel_id = 0;
                        $playlist_id = 0;

                        preg_match("/channel_([0-9]+)_playlist_([0-9]+).json/", $file2, $matches);

                        $channel_id = intval(@$matches[1]);
                        $playlist_id = intval(@$matches[2]);
                        if (empty($channel_id) || empty($playlist_id)) {
                            continue;
                        }

                        $epgJsonFile = "{$dir}{$file2}";
                        if (!is_readable($epgJsonFile)) {
                            error_log("videosListEPG: unreadable EPG json file {$epgJsonFile}");
                            continue;
                        }

                        $jsonRaw = file_get_contents($epgJsonFile);
                        if ($jsonRaw === false || $jsonRaw === '') {
                            error_log("videosListEPG: empty EPG json file {$epgJsonFile}");
                            continue;
                        }

                        $json = json_decode($jsonRaw);
                        if (!is_object($json)) {
                            error_log("videosListEPG: invalid JSON in {$epgJsonFile} error=" . json_last_error_msg());
                            continue;
                        }

                        if (empty($json->key)) {
                            error_log("videosListEPG: missing key in {$epgJsonFile}");
                            continue;
                        }
                        if (empty($json->playlists_id)) {
                            $json->playlists_id = $playlist_id;
                        }
                        $json->liveDir = "/HLS/live/{$json->key}_{$json->playlists_id}/";
                        $zeroFile = $json->liveDir . "0.ts";
                        if (empty($json->created)) {
                            if (is_file($zeroFile)) {
                                $json->created = filectime($zeroFile);
                                $json->created_date = date("Y-m-d H:i:s", $json->created);
                                file_put_contents($epgJsonFile, json_encode($json));
                            } else {
                                $json->created = 0;
                                $json->created_date = '';
                            }
                        } else {
                            $created = is_file($zeroFile) ? filectime($zeroFile) : 0;
                            if (!empty($created) && $created != $json->created) {
                                $json->created = $created;
                                $json->created_date = date("Y-m-d H:i:s", $json->created);
                                file_put_contents($epgJsonFile, json_encode($json));
                            }
                        }
                        if (empty($json->programme) || !is_array($json->programme)) {
                            $json->programme = array();
                        }
                        $currentProgramStart = $json->created;
                        $json_total = count($json->programme);
                        $json->finished = false;
                        $json->isPIDRunning = !empty($json->pid) ? isPIDRunning($json->pid) : false;
                        $json_not_finished = 0;
                        foreach ($json->programme as $key => $value) {
                            $json->programme[$key]->current = false;
                            $json->programme[$key]->finished = false;

                            $json->programme[$key]->start = $currentProgramStart;
                            $json->programme[$key]->start_date = date("Y-m-d H:i:s", $json->programme[$key]->start);
                            $json->programme[$key]->stop = $currentProgramStart + $json->programme[$key]->duration_seconds;
                            $json->programme[$key]->stop_date = date("Y-m-d H:i:s", $json->programme[$key]->stop);
                            $json->programme[$key]->seconds_left_to_finish = $json->programme[$key]->stop - $epg->generated;
                            $json->programme[$key]->seconds_left_to_start = 0;
                            $currentProgramStart = $json->programme[$key]->stop;

                            if ($json->programme[$key]->stop > $epg->generated) {
                                $json_not_finished++;
                            } else {
                                $json->programme[$key]->finished = true;
                            }
                            if ($json->programme[$key]->stop < $epg->generated) {
                                $json->programme[$key]->seconds_left_to_finish = 0;
                                $json->programme[$key]->finished = $epg->generated - $json->programme[$key]->stop;
                            } else if ($json->programme[$key]->start < $epg->generated) {
                                $json->programme[$key]->current = $epg->generated - $json->programme[$key]->start;
                            } else if ($json->programme[$key]->start > $epg->generated) {
                                $json->programme[$key]->seconds_left_to_start = $json->programme[$key]->start - $epg->generated;
                            }
                        }
                        $json_total = count($json->programme);
                        $json_finished = $json_total - $json_not_finished;
                        if (empty($json_not_finished)) {
                            $json->finished = true;
                            //continue;
                        }

                        if (empty($epg->sites[$site])) {
                            $epg->sites[$site] = array();
                            $epg->sites[$site] = array('site' => $site, 'channels' => array());
                        }

                        if (empty($epg->sites[$site]['channels'][$channel_id])) {
                            $epg->sites[$site]['channels'][$channel_id] = new stdClass();
                            $epg->sites[$site]['channels'][$channel_id]->users_id = $json->users_id;
                            $epg->sites[$site]['channels'][$channel_id]->name = $json->name;
                            $epg->sites[$site]['channels'][$channel_id]->icon = $json->icon;
                            $epg->sites[$site]['channels'][$channel_id]->bg = $json->bg;
                            $epg->sites[$site]['channels'][$channel_id]->playlists = array();
                        }
                        $json->playlist_id = $playlist_id;
                        // After the EPG file was saved above: the file must keep the key
                        if (!isEPGFromSite($json, $site, $keysSiteURL)) {
                            unset($json->key, $json->liveDir);
                        }
                        unset($json->users_id);
                        unset($json->name);
                        unset($json->icon);
                        unset($json->bg);

                        if (empty($epg->sites[$site]['channels'][$channel_id]->playlists[$playlist_id])) {
                            $epg->sites[$site]['channels'][$channel_id]->playlists[$playlist_id] = $json;
                        } else {
                            $epg->sites[$site]['channels'][$channel_id]->playlists[$playlist_id]->programme = array_merge($epg->sites[$site]['channels'][$channel_id]->playlists[$playlist_id]->programme, $json->programme);
                        }
                        if (empty($epg->sites[$site]['channels'][$channel_id]->playlists[$playlist_id]->programme)) {
                            unset($epg->sites[$site]['channels'][$channel_id]->playlists[$playlist_id]);
                            continue;
                        }
                        if (empty($epg->sites[$site]['channels'][$channel_id]->playlists)) {
                            unset($epg->sites[$site]['channels'][$channel_id]);
                            continue;
                        }
                        /*
                          $epg->sites[$site]['channels'][$channel_id]->playlists = array_values($epg->sites[$site]['channels'][$channel_id]->playlists);
                          usort($epg->sites[$site]['channels'][$channel_id]->playlists, function($a, $b) {
                          return strcmp($a->start, $b->start);
                          });
                         */
                    }
                    closedir($dh2);
                }
            } else {
                continue;
            }
            /*
              $epg->sites[$site]['channels'] = array_values($epg->sites[$site]['channels']);
              usort($epg->sites[$site]['channels'], function($a, $b) {
              return strcmp($a[0]->playlists[0]->start, $b[0]->playlists[0]->start);
              });

             */
        }
        closedir($dh);
    }
}
die(json_encode($epg));

/**
 * Whether videosListToLive.php saved this EPG for that site. The folder is only the host, and sites on
 * other ports or paths of the same host share it, so the site is also read from the link of the channel.
 */
function isEPGFromSite($json, $folder, $siteURL)
{
    if ($siteURL === '' || (string) $folder !== get_domain($siteURL) || !is_string($json->link ?? null)) {
        return false;
    }
    // Same format as $channel->link in videosListToLive.php
    $path = 'live/' . ($json->live_servers_id ?? '') . '/' . ($json->name ?? '') . "?playlists_id_live={$json->playlists_id}";
    if (!str_ends_with($json->link, $path)) {
        return false;
    }
    return Login::getSiteIdentity(substr($json->link, 0, -strlen($path))) === Login::getSiteIdentity($siteURL);
}
