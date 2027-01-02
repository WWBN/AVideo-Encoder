const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const dashboard = read('view/monitorDashboard.php');
const endpoint = read('view/monitorJobsCsv.php');

test('CSV form resolves its token before dashboard output and uses the session cookie', () => {
  const token = dashboard.indexOf('getEncoderAdminCSRFToken()');
  const markup = dashboard.indexOf('<div id="encoderMonitorDashboard" class="version-dashboard');
  const start = dashboard.indexOf('<form method="post" class="monitor-csv-form"');
  const end = dashboard.indexOf('</form>', start);
  assert.ok(token >= 0 && token < markup && markup < start && end > start);
  const form = dashboard.slice(start, end);
  assert.ok(form.includes("$esc($global['webSiteRootURL'] . 'view/monitorJobsCsv.php')"));
  assert.ok(form.includes('name="csrfToken"'));
  assert.ok(form.includes('$esc($monitorCsvToken)'));
  assert.ok(form.includes('type="submit" id="monitorJobsCsv"'));
  assert.ok(!dashboard.includes('getPHPSessionIDURL'));
  assert.ok(!form.includes('getEncoderAdminCSRFToken()'));
});

test('CSV uses the dashboard job limit and checks access before reading jobs', () => {
  const query = 'EncoderMonitor::getDashboardData()';
  assert.ok(dashboard.includes(query));
  const load = endpoint.indexOf(query);
  assert.ok(load > 0);
  const guards = endpoint.slice(0, load);
  assert.ok(guards.includes('!Login::isAdmin()'));
  assert.ok(guards.includes("$_SERVER['REQUEST_METHOD'] !== 'POST'"));
  assert.ok(guards.includes('!isEncoderAdminCSRFTokenValid()'));
  assert.ok(endpoint.includes("foreach ($monitor['jobs'] as $job)"));
  assert.ok(endpoint.includes('Content-Disposition: attachment'));
  assert.ok(endpoint.includes('Cache-Control: no-store'));
  assert.ok(endpoint.includes('\\xEF\\xBB\\xBF'));
  for (const write of ['fopen(', 'fwrite(', 'fputcsv(', 'file_put_contents(']) {
    assert.ok(!endpoint.includes(write));
  }
});

test('CSV protects spreadsheet text cells and preserves numeric fields', () => {
  assert.ok(endpoint.includes(`['=', '+', '-', '@', "\\t", "\\r"]`));
  assert.ok(endpoint.includes(`$value = "'" . $value;`));
  assert.ok(endpoint.includes(`str_replace('"', '""', $value)`));
  for (const field of ['id', 'minutes', 'alerts_sent']) {
    assert.ok(endpoint.includes(`intval($job['${field}'])`));
  }
  for (const value of ['$title', '$hosts[$sid]', '$reason', '$resultLabel']) {
    assert.ok(endpoint.includes(`$text(${value})`));
  }
});

test('CSV button keeps its focus outline and phone touch target', () => {
  const css = read('view/css/monitor.css');
  assert.ok(css.includes('.monitor-csv-form .btn:focus-visible'));
  const mobile = css.indexOf('@media (max-width: 480px)');
  const button = css.indexOf('.monitor-csv-form .btn {', mobile);
  assert.ok(mobile >= 0 && button > mobile);
  assert.ok(css.slice(button, css.indexOf('}', button)).includes('min-height: 44px'));
});
