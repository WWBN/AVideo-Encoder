const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');
const dashboard = read('monitorDashboard.php');
const tab = read('monitorTab.php');
const css = read('css/monitor.css');

test('activity follows history as a closed, keyboard-accessible disclosure', () => {
    const history = dashboard.indexOf('id="monitorHistorySummary"');
    const close = dashboard.indexOf('</details>', history);
    const activity = dashboard.indexOf('<details class="monitor-activity ');
    assert.ok(history > 0 && close > history && activity > close);
    assert.equal(dashboard.indexOf('<details', close), activity);
    const panel = dashboard.slice(activity, dashboard.indexOf('</details>', activity));
    assert.ok(!panel.slice(0, panel.indexOf('>')).includes(' open'));
    assert.ok(panel.includes('<summary id="monitorActivitySummary">'));
    assert.ok(panel.includes('aria-labelledby="monitorActivitySummary"'));
    assert.ok(css.includes('.monitor-activity > summary:focus-visible'));
    assert.equal(panel.split('class="monitor-duration-label"').length - 1, 3);
    for (const field of ['time', 'job', 'action']) {
        assert.ok(panel.includes(`$esc($entry['${field}'])`));
    }
});

test('activity uses the listed jobs and limits entries after sorting', () => {
    const selected = dashboard.indexOf("$monitor['jobs'] = array_merge(");
    const start = dashboard.indexOf('$activity = [];');
    const sort = dashboard.indexOf('usort($activity,', start);
    const limit = dashboard.indexOf('array_slice($activity, 0, 20)', sort);
    assert.ok(selected > 0 && start > selected && sort > start && limit > sort);
    const collection = dashboard.slice(start, sort);
    assert.ok(collection.includes("'time' => $job['last_alert_at']"));
    assert.ok(collection.includes("'time' => $job['dead_since']"));
    assert.ok(collection.includes('A later alert attempt was not accepted'));
    assert.ok(dashboard.slice(sort, limit).includes("strcmp($b['time'], $a['time'])"));
});

test('refresh preserves native activity and history states independently and restores focus', () => {
    const begin = tab.indexOf('var focused = document.activeElement;', tab.indexOf('function refresh(manual)'));
    const end = tab.indexOf('logScroll.forEach', begin);
    const restore = tab.indexOf('function restoreDetails(focusId)');
    const restoreEnd = tab.indexOf("$(document).on('click', '.monitor-details-toggle'", restore);
    assert.ok(begin > 0 && end > begin && restore > 0 && restoreEnd > restore);
    const script = new vm.Script(tab.slice(restore, restoreEnd) + '\n' + tab.slice(begin, end));
    for (const activity of [true, false, null]) {
        for (const history of [true, false]) {
            for (const missing of [false, true]) {
                const makePanels = (a, h) => ({
                    '#monitor details.monitor-activity': a === null ? null : {open: a},
                    '#monitor details.monitor-history': {open: h}
                });
                let panels = makePanels(activity, history);
                let replaced = false;
                let focus = '';
                const id = activity === null ? 'monitorHistorySummary' : 'monitorActivitySummary';
                const document = {
                    activeElement: {id, matches: selector => selector.split(', ').includes('#' + id)},
                    querySelector: selector => panels[selector] || null,
                    getElementById: key => missing && key === 'monitorActivitySummary' ? null : {
                        focus(options) {
                            assert.ok(replaced);
                            assert.equal(options.preventScroll, true);
                            focus = key;
                        }
                    }
                };
                const $ = () => ({
                    scrollTop: () => 0,
                    each() {},
                    replaceWith() {
                        replaced = true;
                        panels = makePanels(missing ? null : false, false);
                    }
                });
                script.runInNewContext({document, $, html: '', openJobs: new Set(), isOpen: () => true, applyMonitorFilter() {}});
                assert.ok(replaced);
                assert.equal(panels['#monitor details.monitor-history'].open, history);
                if (!missing) assert.equal(panels['#monitor details.monitor-activity'].open, activity === true);
                assert.equal(focus, missing && activity !== null ? '' : id);
            }
        }
    }
});
