<?php
// php tests/encoder-updatedb-regression.php -- isolated CLI fixtures, no real database or site changes.
if (PHP_SAPI !== 'cli') { exit(1); }

function updatedbExpect($condition, $message)
{
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: {$message}\n";
}

function updatedbRun($directory, $arguments = [])
{
    $process = proc_open(array_merge([PHP_BINARY, $directory . '/install/updatedb.php'], $arguments),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, sys_get_temp_dir());
    if (!is_resource($process)) { throw new RuntimeException('Could not start fixture CLI'); }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['code' => proc_close($process), 'out' => $stdout, 'err' => $stderr];
}

function updatedbFixture($directory, $version, $files, $settings = [])
{
    foreach (glob($directory . '/update/*') as $file) { unlink($file); }
    foreach ($files as $name => $content) { file_put_contents($directory . '/update/' . $name, $content); }
    file_put_contents($directory . '/state.json', json_encode(array_merge([
        'version' => $version, 'queries' => [], 'prefix' => '',
    ], $settings)));
}

$fixtureDirectory = str_replace('\\', '/', sys_get_temp_dir()) . '/encoder-updatedb-' . bin2hex(random_bytes(8));
mkdir($fixtureDirectory);
foreach (['install', 'videos', 'objects', 'update'] as $subdirectory) { mkdir($fixtureDirectory . '/' . $subdirectory); }
$encoderRoot = dirname(__DIR__);
copy($encoderRoot . '/install/updatedb.php', $fixtureDirectory . '/install/updatedb.php');
copy($encoderRoot . '/objects/functions.php', $fixtureDirectory . '/objects/functions.php');
copy($encoderRoot . '/objects/Object.php', $fixtureDirectory . '/objects/Object.php');
copy($encoderRoot . '/objects/Configuration.php', $fixtureDirectory . '/objects/Configuration.php');
$fixtureConfiguration = <<<'PHP'
<?php
$fixtureStateFile = dirname(__DIR__) . '/state.json';
$fixtureState = json_decode(file_get_contents($fixtureStateFile), true);
if (!empty($fixtureState['bootstrapExit'])) { die('Bootstrap failed'); }
$global = ['systemRootPath' => dirname(__DIR__) . '/', 'tablesPrefix' => $fixtureState['prefix']];
require __DIR__ . '/../objects/functions.php';
// Like include_config.php, a current installation loads Object.php but not Configuration.php.
require __DIR__ . '/../objects/Object.php';
class FixtureConfigurationRow {
    private $version;
    public function __construct($version) { $this->version = $version; }
    public function fetch_assoc() { return ['id' => 1, 'version' => $this->version]; }
}
class FixtureDatabase {
    public $error = 'Fixture query failed';
    public $errno = 1234;
    public function query($sql) {
        $path = dirname(__DIR__) . '/state.json';
        $state = json_decode(file_get_contents($path), true);
        if (preg_match('/^SELECT\s+(?:SQL_NO_CACHE\s+)?\*\s+FROM\s+\w*configurations(?:_encoder)?\s+WHERE\b/i', $sql)) {
            return new FixtureConfigurationRow($state['version']);
        }
        $state['queries'][] = $sql;
        $fail = isset($state['fail']) && strpos($sql, $state['fail']) !== false;
        if (!$fail && preg_match('/UPDATE\s+`?\w+`?\s+SET\s+`?version`?\s*=\s*\'([0-9.]+)\'/i', $sql, $match)) {
            $state['version'] = $match[1];
        }
        file_put_contents($path, json_encode($state));
        if ($fail) {
            $this->errno = $state['errno'] ?? 1234;
            if (($state['failureMode'] ?? '') === 'throw') { throw new mysqli_sql_exception($this->error, $this->errno); }
            return false;
        }
        return true;
    }
}
$global['mysqli'] = new FixtureDatabase();
PHP;

try {
    $result = updatedbRun($fixtureDirectory, ['--help']);
    updatedbExpect($result['code'] === 0 && strpos($result['out'], 'Usage:') !== false, 'help works before installation');
    $result = updatedbRun($fixtureDirectory);
    updatedbExpect($result['code'] === 1, 'missing configuration fails with nonzero status');
    file_put_contents($fixtureDirectory . '/videos/configuration.php', $fixtureConfiguration);

    $migrations = [
        'updateDb.v8.3.sql' => file_get_contents($encoderRoot . '/update/updateDb.v8.3.sql'),
        'updateDb.v8.2.sql' => file_get_contents($encoderRoot . '/update/updateDb.v8.2.sql'),
    ];
    updatedbFixture($fixtureDirectory, '8.1', $migrations);
    $result = updatedbRun($fixtureDirectory, ['--dry-run']);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && $state['queries'] === [] && $state['version'] === '8.1', 'CLI loads the real Configuration class and dry run executes no migration SQL');
    updatedbExpect(strpos($result['out'], 'v8.2.sql') < strpos($result['out'], 'v8.3.sql'), 'pending versions are listed in order');

    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && $state['version'] === '8.3' && count($state['queries']) === 5, 'real 8.2 and 8.3 SQL files execute from an unrelated working directory');
    $queries = $state['queries'];
    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && $state['queries'] === $queries && strpos($result['out'], 'No pending') !== false, 'a second run does not reapply migrations');

    foreach (['false', 'throw'] as $mode) {
        updatedbFixture($fixtureDirectory, '8.1', $migrations, ['failureMode' => $mode, 'fail' => 'ADD COLUMN', 'errno' => 1060]);
        $result = updatedbRun($fixtureDirectory);
        $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
        updatedbExpect($result['code'] === 0 && $state['version'] === '8.3', '8.2 accepts the known preexisting retry_count column: ' . $mode);

        updatedbFixture($fixtureDirectory, '8.1', $migrations, ['failureMode' => $mode, 'fail' => 'ADD COLUMN']);
        $result = updatedbRun($fixtureDirectory);
        $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
        updatedbExpect($result['code'] === 1 && $state['version'] === '8.1' && count($state['queries']) === 1,
            'other SQL errors stop before version advancement or subsequent migrations: ' . $mode);
        updatedbExpect(strpos($result['out'], 'complete') === false && strpos($result['err'], 'updateDb.v8.2.sql') !== false,
            'failure names the migration without claiming completion: ' . $mode);
    }

    updatedbFixture($fixtureDirectory, '8.1', $migrations, ['prefix' => 'test_', 'fail' => 'ADD COLUMN', 'errno' => 1060]);
    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    $sql = implode("\n", $state['queries']);
    updatedbExpect($result['code'] === 0 && strpos($sql, '`test_encoder_queue_monitor`') !== false
        && strpos($sql, 'REFERENCES `test_encoder_queue`') !== false && strpos($sql, 'UPDATE test_configurations_encoder') !== false
        && strpos($sql, 'ON UPDATE CASCADE') !== false, 'table prefixes cover monitor tables, references and version records');

    updatedbFixture($fixtureDirectory, '3.8', ['updateDb.v3.9.sql' => file_get_contents($encoderRoot . '/update/updateDb.v3.9.sql')], ['prefix' => 'test_']);
    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && $state['queries'][0] === 'RENAME TABLE `test_configurations` TO `test_configurations_encoder`;',
        'historical configuration-table rename keeps both table prefixes');

    updatedbFixture($fixtureDirectory, '1.9', ['updateDb.v2.0.sql' => file_get_contents($encoderRoot . '/update/updateDb.v2.0.sql')], ['prefix' => 'test_']);
    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && in_array('TRUNCATE `test_encoder_queue`;', $state['queries'], true)
        && in_array('TRUNCATE `test_formats`;', $state['queries'], true), 'legacy TRUNCATE statements stay within the configured prefix');

    updatedbFixture($fixtureDirectory, '8.3', [
        'updateDb.v10.0.sql' => "SELECT 'tenth; version';\nUPDATE configurations_encoder SET version = '10.0';\n",
        'updateDb.v9.0.sql' => "SELECT 'ninth';\nUPDATE configurations_encoder SET version = '9.0';\n",
    ]);
    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && $state['queries'][0] === "SELECT 'ninth';" && $state['queries'][2] === "SELECT 'tenth; version';",
        'numeric ordering and quoted semicolons are preserved');

    updatedbFixture($fixtureDirectory, '5.0', [
        'updateDb.v5.1.sql' => "UPDATE configurations_encoder SET version = '5.2';\n",
        'updateDb.v5.2.sql' => "SELECT 'must not run twice';\n",
    ]);
    $result = updatedbRun($fixtureDirectory);
    $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
    updatedbExpect($result['code'] === 0 && count($state['queries']) === 1, 'reloads the recorded version after each migration');

    foreach (["SELECT 'unterminated'", "SELECT 'no version update';\n"] as $sql) {
        updatedbFixture($fixtureDirectory, '8.3', ['updateDb.v9.0.sql' => $sql]);
        $result = updatedbRun($fixtureDirectory);
        updatedbExpect($result['code'] === 1, 'incomplete or unversioned migrations cannot claim success');
    }
    updatedbFixture($fixtureDirectory, '', $migrations);
    updatedbExpect(updatedbRun($fixtureDirectory)['code'] === 1, 'unknown installed version is refused');
    updatedbFixture($fixtureDirectory, '8.1', $migrations);
    $fixtureLock = fopen(sys_get_temp_dir() . '/encoder_updatedb.' . md5($fixtureDirectory . '/') . '.lock', 'c');
    flock($fixtureLock, LOCK_EX);
    try {
        $result = updatedbRun($fixtureDirectory);
        $state = json_decode(file_get_contents($fixtureDirectory . '/state.json'), true);
        updatedbExpect($result['code'] === 1 && $state['queries'] === [], 'concurrent CLI update is refused before executing SQL');
    } finally {
        flock($fixtureLock, LOCK_UN);
        fclose($fixtureLock);
    }
    rename($fixtureDirectory . '/update', $fixtureDirectory . '/unavailable-update');
    try {
        $result = updatedbRun($fixtureDirectory);
        updatedbExpect($result['code'] === 1 && strpos($result['out'], 'No pending') === false, 'missing migration directory cannot appear up to date');
    } finally {
        rename($fixtureDirectory . '/unavailable-update', $fixtureDirectory . '/update');
    }
    updatedbFixture($fixtureDirectory, '8.1', $migrations, ['bootstrapExit' => true]);
    updatedbExpect(updatedbRun($fixtureDirectory)['code'] === 1, 'bootstrap die() cannot report a successful update');
    updatedbExpect(updatedbRun($fixtureDirectory, ['--unknown'])['code'] === 1, 'unknown arguments are rejected before loading configuration');
} finally {
    // Only fixture files under the random temporary directory are removed.
    foreach (['install', 'videos', 'objects', 'update'] as $subdirectory) {
        foreach (glob($fixtureDirectory . '/' . $subdirectory . '/*') as $file) { unlink($file); }
        rmdir($fixtureDirectory . '/' . $subdirectory);
    }
    @unlink($fixtureDirectory . '/state.json');
    rmdir($fixtureDirectory);
    @unlink(sys_get_temp_dir() . '/encoder_updatedb.' . md5($fixtureDirectory . '/') . '.lock');
}
