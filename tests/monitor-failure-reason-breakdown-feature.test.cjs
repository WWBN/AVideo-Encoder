const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');
const dashboard = read('monitorDashboard.php');
const tab = read('monitorTab.php');

function section(start, end) {
    const from = tab.indexOf(start);
    assert.ok(from >= 0, start);
    const to = tab.indexOf(end, from + start.length);
    assert.ok(to > from, end);
    return tab.slice(from, to);
}

test('the card uses the retained failures and maps every reason to a native button', () => {
    assert.ok(dashboard.includes('$monitor = EncoderMonitor::getDashboardData();'));
    assert.ok(dashboard.includes('$monitor = EncoderMonitor::getDashboardData(PHP_INT_MAX);'));
    assert.ok(dashboard.includes('arsort($reasonCounts, SORT_NUMERIC)'));
    assert.ok(dashboard.includes('$reasonExamples[] = $job;'));
    assert.ok(dashboard.includes('<button type="button" class="monitor-reason-bar"'));
    assert.ok(dashboard.includes('data-reason-value="<?php echo $esc($reasonFilters[$reasonKey]); ?>"'));
    assert.ok(dashboard.includes("$tr('No failed jobs')"));
    for (const [key, value] of Object.entries({DOWNLOAD: 'download', CONVERSION: 'conversion', TRANSFER: 'transfer', WORKER: 'worker', NO_VIDEO: 'no_video', UNKNOWN: 'unknown'})) {
        assert.ok(dashboard.includes(`EncoderMonitor::REASON_${key} => '${value}'`));
    }
    assert.ok(tab.includes('#monitorHistorySummary, #monitor [data-monitor-reason-jump]'));
});

test('a reason jump clears search, filters failures and focuses the selector', () => {
    const values = ['download', 'conversion', 'transfer', 'worker', 'no_video', 'unknown'];
    const rows = ['waiting', ...values].map(value => {
        const row = {dataset: {monitorGroup: value === 'waiting' ? 'waiting' : 'failed', monitorReason: value, monitorSearch: 'sample'}};
        row.classList = {toggle(name, hidden) { assert.equal(name, 'monitor-row-hidden'); row.hidden = hidden; }};
        return row;
    });
    const chips = ['all', 'failed'].map(value => ({dataset: {monitorFilter: value}, setAttribute(name, pressed) { assert.equal(name, 'aria-pressed'); this.pressed = pressed; }}));
    const select = {options: ['all', ...values].map(value => ({value})), focus() { this.focused = true; }, scrollIntoView() { this.scrolled = true; }};
    const reasonBox = {hidden: true};
    const input = {value: 'missing'};
    const jobs = {
        querySelectorAll(selector) { return selector === '[data-monitor-group]' ? rows : chips; },
        querySelector(selector) { return ({'input[data-monitor-search]': input, '.monitor-reason-filter': reasonBox, '[data-monitor-reason-filter]': select})[selector] || null; }
    };
    const document = {querySelector(selector) { return selector === '#monitor .monitor-jobs' ? jobs : select; }};
    let jump;
    const context = {document, $: () => ({on(event, selector, fn) {
        assert.equal(event, 'click');
        assert.equal(selector, '#monitor [data-monitor-reason-jump]');
        jump = fn;
    }})};
    vm.runInNewContext(section("var monitorFilter = 'all';", 'function clearMonitorSearch()') + section("$(document).on('click', '#monitor [data-monitor-reason-jump]'", 'var openJobs = new Set();'), context);
    context.monitorSearch = 'missing';
    jump.call({dataset: {reasonValue: 'invalid'}});
    assert.equal(context.monitorFilter, 'all');
    assert.equal(context.monitorSearch, 'missing');
    for (const value of values) {
        jump.call({dataset: {reasonValue: value}});
        assert.equal(input.value, '');
        assert.equal(select.value, value);
        assert.equal(select.focused, true);
        assert.equal(select.scrolled, true);
        assert.equal(reasonBox.hidden, false);
        assert.deepEqual(chips.map(chip => chip.pressed), ['false', 'true']);
        assert.deepEqual(rows.filter(row => !row.hidden).map(row => row.dataset.monitorReason), [value]);
    }
});
