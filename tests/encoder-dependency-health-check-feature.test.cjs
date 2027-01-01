const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = p => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');

test('the guarded dashboard places Environment between KPIs and detail cards', () => {
  const src = read('view/monitorDashboard.php');
  const guard = src.indexOf('if (!Login::isAdmin())');
  const kpis = src.indexOf('<div class="monitor-kpis">');
  const card = src.indexOf('monitorEnvironmentRender();');
  const details = src.indexOf('<div class="version-cards">');
  assert.ok(guard >= 0 && guard < kpis && kpis < card && card < details);
  const refresh = read('view/monitorDashboard.refresh.php');
  assert.ok(refresh.includes('http_response_code(403)'));
  assert.ok(refresh.includes('view/monitorDashboard.php'));
});

test('environment checks use local argument lists and read-only folder inspection', () => {
  const src = read('view/monitorEnvironment.php');
  for (const token of ['getFFmpegArgv(false, true)', 'getFFprobeArgv()', "execArgv(array_merge($argv, ['-version'])", 'is_dir($path)', 'is_writable($path)', 'sys_get_temp_dir()', 'monitor-env-fix', 'htmlspecialchars']) {
    assert.ok(src.includes(token), token);
  }
  assert.doesNotMatch(src, /\b(?:exec|shell_exec|_sys_get_temp_dir|tempnam|mkdir|file_put_contents|_error_log)\s*\(/);
  assert.ok(src.includes("!function_exists('exec') && !function_exists('shell_exec')"));
});

test('the PHP validation patterns reject unreadable limits before size conversion', () => {
  const src = read('view/monitorEnvironment.php');
  const start = src.indexOf('$valid = $isTime');
  const end = src.indexOf('if (!$valid)', start);
  assert.ok(start >= 0 && end > start && end < src.indexOf('parse_size($raw)'));
  const patterns = src.slice(start, end).split("preg_match('").slice(1).map(part => {
    const literal = part.slice(0, part.indexOf("', $raw)"));
    const delimiter = literal.lastIndexOf('/');
    return new RegExp(literal.slice(1, delimiter), literal.slice(delimiter + 1));
  });
  assert.equal(patterns.length, 2);
  const [time, size] = patterns;
  for (const value of ['0', '30', '7200']) assert.ok(time.test(value), value);
  for (const value of ['', '0.5', '1e4', '30s']) assert.ok(!time.test(value), value);
  for (const value of ['0', '-1', '1024', '512k', '100M', '10G']) assert.ok(size.test(value), value);
  for (const value of ['', 'M', '100MB', '1.5G', '100Mgarbage']) assert.ok(!size.test(value), value);
  assert.ok(src.includes('$seconds === 0 || $seconds >= 7200'));
  assert.ok(src.includes("$bytes == 0 || $bytes >= parse_size('100M')"));
});

test('card styles include wrapping and phone stacking', () => {
  const css = read('view/css/monitor.css');
  const start = css.indexOf('.monitor-env {');
  const end = css.indexOf('.monitor-facts {', start);
  assert.ok(start >= 0 && end > start);
  const card = css.slice(start, end);
  for (const token of ['.monitor-env-list', '.monitor-env-item', 'overflow-wrap: anywhere', 'max-width: 767px', 'flex-direction: column']) assert.ok(card.includes(token), token);
});
