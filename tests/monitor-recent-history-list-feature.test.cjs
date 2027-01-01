const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');

test('history reads only the newest finished queue rows with their site and elapsed seconds', () => {
    const source = read('monitorHistory.php');
    assert.match(source, /function_exists\('monitorRecentHistory'\)/);
    assert.match(source, /Encoder::getTableName\(\)/);
    assert.match(source, /LEFT JOIN .*Streamer::getTableName\(\).*s\.id = q\.streamers_id/);
    assert.match(source, /TIMESTAMPDIFF\(SECOND, q\.created, q\.modified\) AS seconds/);
    assert.match(source, /WHERE q\.status IN .*\$done.*Encoder::STATUS_ERROR/);
    assert.match(source, /ORDER BY q\.modified DESC, q\.id DESC LIMIT 20/);
    assert.equal(source.split('->query(').length - 1, 1);
    assert.doesNotMatch(source, /\b(?:INSERT|UPDATE|DELETE|ALTER|DROP)\b/i);
    assert.ok(source.includes('catch (\\Throwable'));
    assert.ok(source.includes('if (!$result)'));
    assert.ok(source.includes('!is_numeric($seconds) || $seconds < 0'));
    for (const format of ['%dh %02dm %02ds', '%dm %02ds', '%ds']) {
        assert.ok(source.includes(format));
    }
});

test('history follows watched jobs and uses the admin dashboard escaping and translation helpers', () => {
    const source = read('monitorDashboard.php');
    const guard = source.indexOf('if (!Login::isAdmin())');
    const include = source.indexOf("require_once __DIR__ . '/monitorHistory.php'");
    const start = source.indexOf('<details class="monitor-history');
    assert.ok(guard >= 0 && include > guard && start > include);
    assert.ok(start > source.indexOf('id="monitorJobsHeading"'));
    const history = source.slice(start, source.indexOf('</details>', start));
    for (const text of ['Recent history', 'No finished jobs to show.', 'Done', 'Failed', 'Duration', 'Completed']) {
        assert.ok(history.includes(`$tr('${text}')`));
    }
    assert.ok(history.includes('$esc($title'));
    assert.ok(history.includes('$esc($site'));
    assert.ok(history.includes('$esc(monitorHistoryDuration('));
    assert.ok(history.includes("$esc($finished['modified']"));
    assert.ok(!history.includes('data-monitor-group'));
    const css = read('css/monitor.css');
    assert.ok(css.includes('.monitor-history > summary:focus-visible'));
    assert.ok(css.includes('.monitor-history .monitor-table > tbody > tr > td'));
});

test('refresh restores expanded history without opening collapsed history or requiring a panel', () => {
    const source = read('monitorTab.php');
    const script = source.slice(source.indexOf('<script>') + 8, source.indexOf('</script>'));
    const start = script.indexOf('var historyOpen =');
    const end = script.indexOf('applyMonitorFilter();', start);
    assert.ok(start >= 0 && end > start);
    const refresh = new vm.Script(script.slice(start, end));
    for (const before of [true, false, null]) {
        for (const available of [true, false]) {
            let panel = before === null ? null : {open: before};
            let replaced = false;
            const document = {querySelector(selector) {
                assert.equal(selector, '#monitor details.monitor-history');
                return panel;
            }};
            const $ = selector => {
                assert.equal(selector, '#encoderMonitorDashboard');
                return {replaceWith(html) {
                    assert.equal(html, 'new dashboard');
                    panel = available ? {open: false} : null;
                    replaced = true;
                }};
            };
            refresh.runInNewContext({document, $, html: 'new dashboard'});
            assert.equal(replaced, true);
            assert.equal(panel?.open, available ? before === true : undefined);
        }
    }
});
