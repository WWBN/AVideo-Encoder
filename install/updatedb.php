<?php

// Apply the Encoder's existing update/updateDb.v*.sql migrations from any working directory.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command Line only');
}

$arguments = array_slice($argv, 1);
if ($arguments === ['--help'] || $arguments === ['-h']) {
    echo "Usage: php install/updatedb.php [--dry-run]" . PHP_EOL;
    echo "Apply pending Encoder database migrations, or only list them with --dry-run." . PHP_EOL;
    exit(0);
}
if ($arguments !== [] && $arguments !== ['--dry-run']) {
    fwrite(STDERR, "Usage: php install/updatedb.php [--dry-run]" . PHP_EOL);
    exit(1);
}

// Some configuration bootstrap errors call die() without an error exit status.
$finished = false;
register_shutdown_function(function () use (&$finished) {
    if (!$finished) {
        exit(1);
    }
});

$lock = null;
$updateFile = '';
try {
    $rootPath = str_replace('\\', '/', dirname(__DIR__)) . '/';
    if (!is_file($rootPath . 'videos/configuration.php')) {
        throw new RuntimeException('Install the Encoder first: videos/configuration.php is missing.');
    }
    $lock = fopen(sys_get_temp_dir() . '/encoder_updatedb.' . md5($rootPath) . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another database update is running, or the update lock is unavailable.');
    }

    require_once $rootPath . 'videos/configuration.php';
    require_once $rootPath . 'objects/Configuration.php';
    $config = new Configuration();
    if (!preg_match('/^[0-9]+(?:\.[0-9]+)*$/D', (string) $config->getVersion())) {
        throw new RuntimeException('Cannot determine the installed Encoder database version.');
    }
    if (!is_dir($global['systemRootPath'] . 'update') || !is_readable($global['systemRootPath'] . 'update')) {
        throw new RuntimeException('Cannot read the Encoder migration directory.');
    }
    $updateFiles = getUpdatesFiles();
    usort($updateFiles, function ($a, $b) {
        return version_compare($a['version'], $b['version']);
    });
    echo 'Encoder database version: ' . $config->getVersion() . PHP_EOL;
    if (empty($updateFiles)) {
        echo 'No pending database updates.' . PHP_EOL;
    }
    foreach ($updateFiles as $update) {
        // Some historical migrations advance past their filename (5.1 records 5.2).
        if (!$config->currentVersionLowerThen($update['version'])) {
            continue;
        }
        $updateFile = $update['filename'];
        if ($updateFile !== 'updateDb.v' . $update['version'] . '.sql') {
            throw new RuntimeException('Invalid migration filename.');
        }
        echo (in_array('--dry-run', $arguments, true) ? 'Pending: ' : 'Applying: ') . $updateFile . PHP_EOL;
        if (in_array('--dry-run', $arguments, true)) {
            continue;
        }
        $lines = file($rootPath . 'update/' . $updateFile);
        if ($lines === false) {
            throw new RuntimeException('Cannot read migration file.');
        }
        $statement = '';
        foreach ($lines as $line) {
            if (trim($line) === '' || preg_match('/^\s*(--|#)/', $line)) {
                continue;
            }
            $statement .= $line;
            // Same statement boundaries as update/update.php; semicolons inside values are retained.
            if (substr(rtrim($line), -1) !== ';') {
                continue;
            }
            $query = trim($statement);
            $prefix = $global['tablesPrefix'] ?? '';
            if ($prefix !== '') {
                $query = addPrefixIntoQuery($query, $prefix);
                // The shared helper does not cover these two legacy migration forms.
                if (preg_match('/^TRUNCATE\s+`/', $query)) {
                    $query = preg_replace_callback('/^TRUNCATE\s+`/', function ($match) use ($prefix) {
                        return $match[0] . $prefix;
                    }, $query, 1);
                }
                if (preg_match('/^RENAME TABLE\s+`/', $query)) {
                    $query = preg_replace_callback('/\sTO\s+`/', function ($match) use ($prefix) {
                        return $match[0] . $prefix;
                    }, $query, 1);
                }
            }
            try {
                // The Encoder has no sqlDAL; use the configured connection, as the web updater does.
                if (!$global['mysqli']->query($query)) {
                    throw new mysqli_sql_exception($global['mysqli']->error, $global['mysqli']->errno);
                }
            } catch (mysqli_sql_exception $exception) {
                // Match update/update.php: early fresh installs already have this column at version 8.1.
                $retryCountQuery = 'ALTER TABLE `' . $prefix . 'encoder_queue` ADD COLUMN `retry_count` INT NOT NULL DEFAULT 0;';
                if ($exception->getCode() !== 1060 || $updateFile !== 'updateDb.v8.2.sql' || $query !== $retryCountQuery) {
                    throw $exception;
                }
            }
            $statement = '';
        }
        if (trim($statement) !== '') {
            throw new RuntimeException('Incomplete SQL statement at the end of the migration.');
        }
        $config = new Configuration();
        if ($config->currentVersionLowerThen($update['version'])) {
            throw new RuntimeException('Migration did not record its database version.');
        }
        echo 'Database version is now ' . $config->getVersion() . PHP_EOL;
    }
    if (!in_array('--dry-run', $arguments, true)) {
        echo 'Database update complete.' . PHP_EOL;
    }
    $finished = true;
} catch (Throwable $exception) {
    $message = 'Encoder database update failed' . ($updateFile !== '' ? ' in ' . $updateFile : '') . ': ' . $exception->getMessage();
    if (function_exists('_error_log')) {
        _error_log($message);
    } else {
        error_log($message);
    }
    fwrite(STDERR, 'Encoder database update failed' . ($updateFile !== '' ? ' in ' . $updateFile : '') . '. Check the Encoder/PHP error log before retrying.' . PHP_EOL);
} finally {
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
exit($finished ? 0 : 1);
