<?php
// Environment card of the Monitor tab (included by view/monitorDashboard.php). Read-only checks:
// nothing is written to disk and no request is made.

function monitorEnvironmentVersion(array $argv)
{
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (!function_exists('execArgv') || !function_exists('proc_open') || in_array('proc_open', $disabled, true)
        || (!function_exists('exec') && !function_exists('shell_exec'))
        || (in_array('exec', $disabled, true) && in_array('shell_exec', $disabled, true))) {
        return null;
    }
    $output = [];
    $code = execArgv(array_merge($argv, ['-version']), $output);
    $first = $code === 0 && !empty($output[0]) ? (string) $output[0] : '';
    if ($first !== '' && preg_match('/version\s+(\S+)/i', $first, $m)) {
        return $m[1];
    }
    return '';
}

function monitorEnvironmentChecks()
{
    global $global;
    $rows = [];
    $add = function ($id, $label, $status, $detail, $fix = '') use (&$rows) {
        $rows[] = ['id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail, 'fix' => $fix];
    };

    foreach (['ffmpeg', 'ffprobe'] as $name) {
        try {
            $version = monitorEnvironmentVersion($name === 'ffmpeg' ? getFFmpegArgv(false, true) : getFFprobeArgv());
            if ($version === null) {
                $add($name, $name, 'warning', __('Cannot run commands', true), __('Check PHP disable_functions and allow proc_open and at least one of exec or shell_exec', true));
            } elseif ($version === '') {
                $fix = $name === 'ffmpeg'
                    ? __('Install ffmpeg or set $global["ffmpeg"] in videos/configuration.php', true)
                    : __('Install ffprobe alongside ffmpeg and check the ffmpeg path in videos/configuration.php', true);
                $add($name, $name, 'failed', __('Could not read the version', true), $fix);
            } else {
                $add($name, $name, 'ok', $version);
            }
        } catch (\Throwable $th) {
            error_log('monitorEnvironment: could not check ' . $name);
            $add($name, $name, 'warning', __('Could not check', true), __('Check the executable path and PHP command permissions', true));
        }
    }

    foreach (['videos' => __('Videos folder', true), 'temp' => __('Temp folder', true)] as $id => $label) {
        try {
            // The Encoder's _sys_get_temp_dir helper writes a test file.
            $path = $id === 'videos' ? $global['systemRootPath'] . 'videos/' : sys_get_temp_dir();
            $ok = is_dir($path) && is_writable($path);
            $add($id, $label, $ok ? 'ok' : 'failed', $path, $ok ? '' : __('Give the web server user write access to this folder', true));
        } catch (\Throwable $th) {
            error_log('monitorEnvironment: could not check ' . $id);
            $add($id, $label, 'warning', __('Could not check', true), __('Check the folder path and web server permissions', true));
        }
    }

    foreach (['upload_max_filesize', 'post_max_size', 'max_execution_time'] as $key) {
        $isTime = $key === 'max_execution_time';
        $label = __($isTime ? 'Max Execution Time' : $key, true);
        $fix = sprintf(__('Check %s in php.ini and restart Apache', true), $key);
        try {
            $raw = trim((string) ini_get($key));
            $valid = $isTime ? preg_match('/^[0-9]+$/', $raw) : preg_match('/^(?:-1|[0-9]+[KMG]?)$/i', $raw);
            if (!$valid) {
                $add($key, $label, 'warning', $raw === '' ? __('Unavailable', true) : $raw, $fix);
                continue;
            }
            if ($isTime) {
                $seconds = (int) $raw;
                $ok = $seconds === 0 || $seconds >= 7200;
                $detail = $seconds === 0 ? $raw : sprintf(__('%s s', true), $raw);
                $fix = __('Raise max_execution_time to at least 7200 in php.ini and restart Apache', true);
            } else {
                $bytes = parse_size($raw);
                $ok = $raw === '-1' || $bytes == 0 || $bytes >= parse_size('100M');
                $detail = $raw;
                $fix = sprintf(__('Raise %s to at least 100M in php.ini and restart Apache', true), $key);
            }
            $add($key, $label, $ok ? 'ok' : 'warning', $detail, $ok ? '' : $fix);
        } catch (\Throwable $th) {
            error_log('monitorEnvironment: could not check ' . $key);
            $add($key, $label, 'warning', __('Could not check', true), $fix);
        }
    }
    return $rows;
}

function monitorEnvironmentRender()
{
    $esc = function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    };
    $rows = monitorEnvironmentChecks();
    $attention = 0;
    foreach ($rows as $row) {
        if ($row['status'] !== 'ok') {
            $attention++;
        }
    }
    $words = ['ok' => __('OK', true), 'warning' => __('Warning', true), 'failed' => __('Failed', true)];
    $tones = ['ok' => 'success', 'warning' => 'warning', 'failed' => 'danger'];
    $icons = ['ok' => 'fa-check-circle', 'warning' => 'fa-exclamation-triangle', 'failed' => 'fa-times-circle'];
    ?>
    <section class="panel panel-default monitor-env" aria-labelledby="monitorEnvHeading">
        <h3 id="monitorEnvHeading"><i class="fas fa-server" aria-hidden="true"></i> <?php echo $esc(__('Environment', true)); ?>
            <small class="text-muted"><?php echo $esc($attention === 0 ? __('All OK', true) : sprintf(__('%d need attention', true), $attention)); ?></small></h3>
        <ul class="monitor-env-list">
            <?php foreach ($rows as $row) { ?>
                <li class="monitor-env-item monitor-env-<?php echo $esc($row['status']); ?>" data-env="<?php echo $esc($row['id']); ?>" data-status="<?php echo $esc($row['status']); ?>">
                    <span class="monitor-env-status text-<?php echo $esc($tones[$row['status']]); ?>"><i class="fas <?php echo $esc($icons[$row['status']]); ?>" aria-hidden="true"></i> <span class="monitor-env-word"><?php echo $esc($words[$row['status']]); ?></span></span>
                    <span class="monitor-env-label"><?php echo $esc($row['label']); ?></span>
                    <span class="monitor-env-detail text-muted"><?php echo $esc($row['detail']); ?></span>
                    <?php if ($row['fix'] !== '') { ?>
                        <p class="monitor-env-fix"><?php echo $esc($row['fix']); ?></p>
                    <?php } ?>
                </li>
            <?php } ?>
        </ul>
    </section>
    <?php
}
