const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');

test('the admin dashboard shares its single history snapshot with the weekly card', () => {
    const dashboard = read('monitorDashboard.php');
    const history = read('monitorHistory.php');
    const load = dashboard.indexOf('$history = monitorRecentHistory();');
    const render = dashboard.indexOf('monitorSummaryRender($history, $tr, $esc);');
    const details = dashboard.indexOf('<details class="monitor-history');
    assert.ok(load >= 0 && load < render && render < details);
    assert.equal(dashboard.split('monitorRecentHistory()').length, 2);
    const integration = dashboard.slice(load, details);
    assert.ok(integration.includes("require_once __DIR__ . '/monitorSummary.php'"));
    assert.ok(integration.includes('catch (\\Throwable'));
    assert.ok(integration.includes('error_log('));
    assert.ok(history.includes('LIMIT 20'));
    assert.ok(history.includes('TIMESTAMPDIFF(SECOND, q.created, q.modified) AS seconds'));
    assert.ok(read('monitorDashboard.refresh.php').includes('view/monitorDashboard.php'));
});

test('the server-side summary uses calendar dates and only successful job durations', () => {
    const source = read('monitorSummary.php');
    const start = source.indexOf('function monitorSummaryBuild(array $rows, int $now)');
    const end = source.indexOf('function monitorSummaryRender(');
    assert.ok(start > 0 && end > start);
    assert.ok(source.slice(0, start).includes('!Login::isAdmin()'));
    const build = source.slice(start, end);
    assert.ok(build.includes('setTimestamp($now)->setTime(0, 0)'));
    assert.ok(build.includes('for ($i = 6; $i >= 0; $i--)'));
    assert.ok(build.includes("$row['modified']"));
    assert.ok(build.includes('$date->getTimestamp() > $now'));
    assert.ok(build.includes('!isset($failures[$day])'));
    const failure = build.indexOf('$status === Encoder::STATUS_ERROR');
    const success = build.indexOf('$status === $doneStatus');
    const timing = build.indexOf('$times[]');
    assert.ok(failure >= 0 && failure < success && success < timing);
    assert.ok(build.slice(failure, success).includes('$failures[$day]++'));
    assert.ok(build.slice(success, timing).includes('$seconds >= 0'));
    assert.ok(build.includes('$done + array_sum($failures)'));
    assert.ok(build.includes('round(100 * $done / $total)'));
    assert.ok(build.includes('round(array_sum($times) / count($times))'));
    assert.ok(build.includes('max($times)'));
    assert.doesNotMatch(source, /->query\(|->prepare\(|monitorRecentHistory\(|\$_(?:GET|POST|REQUEST)/);
});

test('the card describes retained history and elapsed job durations accurately', () => {
    const source = read('monitorSummary.php');
    const empty = source.indexOf("if (!$week['total'])");
    const populated = source.indexOf('else {', empty);
    const figures = source.indexOf('<dl>', populated);
    assert.ok(empty >= 0 && populated > empty && figures > populated);
    assert.ok(source.slice(empty, populated).includes('No finished jobs from the last 7 days are available in Recent history.'));
    const note = source.slice(populated, figures);
    assert.ok(note.includes('up to 20 finished jobs'));
    assert.ok(note.includes('Deleted jobs are excluded.'));
    assert.ok(note.includes('queue wait and delivery'));
    assert.ok(source.includes("$tr('Average job duration')"));
    assert.ok(source.includes("$tr('Longest job duration')"));
});

test('the refreshed markup pairs the chart with a text list and adds no focus stops', () => {
    const source = read('monitorSummary.php');
    const markup = source.slice(source.indexOf('<section class="monitor-summary'));
    assert.ok(markup.includes('aria-labelledby="monitorSummaryTitle"'));
    assert.equal(markup.split('<dt>').length - 1, 4);
    assert.equal(markup.split('monitorHistoryDuration(').length - 1, 2);
    assert.equal(markup.split("foreach ($week['failures'] as $day => $count)").length - 1, 2);
    assert.ok(markup.includes('class="monitor-summary-chart" aria-hidden="true"'));
    assert.ok(markup.includes('<ul class="sr-only">'));
    assert.ok(markup.includes('100 * $count / $peak'));
    for (const token of ['<script', 'tabindex=', '<button', '<input', '<a ', '<select']) {
        assert.equal(markup.includes(token), false);
    }
    const css = read('css/monitor.css');
    const bar = css.indexOf('.monitor-summary-bar {');
    assert.ok(bar >= 0);
    assert.ok(css.slice(bar, css.indexOf('}', bar)).includes('min-height: 2px'));
    assert.ok(css.includes('.monitor-summary dl { grid-template-columns: minmax(0, 1fr); }'));
});
