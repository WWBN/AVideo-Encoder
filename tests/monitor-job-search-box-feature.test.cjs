const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');
const source = read('monitorTab.php');
const start = source.indexOf('var monitorFilter =');
const end = source.indexOf('function isOpen()', start);

function monitor() {
    assert.ok(start >= 0 && end > start);
    const handlers = new Map();
    const rows = [
        ['waiting', '', 'summer concert #12 media.example'],
        ['failed', 'download', 'École concert #3 video.example'],
        ['failed', 'transfer', 'lecture #45 media.example']
    ].map(([monitorGroup, monitorReason, monitorSearch]) => ({
        dataset: {monitorGroup, monitorReason, monitorSearch},
        classList: {toggle(name, hidden) { assert.equal(name, 'monitor-row-hidden'); this.hidden = hidden; }}
    }));
    const input = {value: '', focus() { this.focused = true; }};
    const controls = {
        'input[data-monitor-search]': input,
        '[data-monitor-search-clear]': {},
        '[data-monitor-search-empty]': {},
        '.monitor-filter-empty': {},
        '.monitor-reason-filter': {},
        '[data-monitor-reason-filter]': {}
    };
    const jobs = {
        querySelector: selector => controls[selector] || null,
        querySelectorAll: selector => selector === '[data-monitor-group]' ? rows : []
    };
    const context = {
        document: {querySelector: selector => selector === '#monitor .monitor-jobs' ? jobs : controls[selector.slice('#monitor '.length)]},
        $: () => ({on(type, selector, handler) { handlers.set(type + ' ' + selector, handler); }})
    };
    vm.runInNewContext(source.slice(start, end), context);
    const send = (type, selector, target, event) => handlers.get(type + ' #monitor ' + selector).call(target, event);
    return {
        rows, controls, input, context, send,
        search(value) { input.value = value; send('input', 'input[data-monitor-search]', input); },
        filter(value) { send('click', '[data-monitor-filter]', {dataset: {monitorFilter: value}}); },
        visible() { return rows.map(row => !row.classList.hidden); }
    };
}

test('search matches title, job number and host as literal case-insensitive text', () => {
    const m = monitor();
    m.search('  CoNCerT  ');
    assert.deepEqual(m.visible(), [true, true, false]);
    m.search('école');
    assert.deepEqual(m.visible(), [false, true, false]);
    m.search('#12');
    assert.deepEqual(m.visible(), [true, false, false]);
    m.search('45');
    assert.deepEqual(m.visible(), [false, false, true]);
    m.search('MEDIA.EX');
    assert.deepEqual(m.visible(), [true, false, true]);
    m.search('.*');
    assert.deepEqual(m.visible(), [false, false, false]);
    m.search('   ');
    assert.deepEqual(m.visible(), [true, true, true]);
    assert.equal(m.controls['[data-monitor-search-clear]'].hidden, true);
});

test('search intersects status and reason, restores the input and clears independently', () => {
    const m = monitor();
    m.search('Concert');
    m.filter('failed');
    assert.deepEqual(m.visible(), [false, true, false]);
    m.send('change', '[data-monitor-reason-filter]', {value: 'transfer'});
    assert.deepEqual(m.visible(), [false, false, false]);
    assert.equal(m.controls['[data-monitor-search-empty]'].hidden, false);
    assert.equal(m.controls['.monitor-filter-empty'].hidden, true);
    assert.equal(m.controls['[data-monitor-search-clear]'].hidden, false);
    m.input.value = '';
    m.context.applyMonitorFilter();
    assert.equal(m.input.value, 'Concert');
    assert.deepEqual(m.visible(), [false, false, false]);
    m.send('click', '[data-monitor-search-clear]', {});
    assert.equal(m.input.value, '');
    assert.equal(m.input.focused, true);
    assert.deepEqual(m.visible(), [false, false, true]);
    assert.equal(m.controls['[data-monitor-search-empty]'].hidden, true);
    m.search('missing');
    let prevented = false;
    m.send('keydown', 'input[data-monitor-search]', m.input, {key: 'Escape', preventDefault() { prevented = true; }});
    assert.equal(prevented, true);
    assert.equal(m.input.value, '');
    assert.deepEqual(m.visible(), [false, false, true]);
});

test('an empty list shows only the applicable empty message', () => {
    const m = monitor();
    m.rows.length = 0;
    m.controls['.monitor-empty'] = {};
    m.search('missing');
    assert.equal(m.controls['.monitor-empty'].hidden, true);
    assert.equal(m.controls['[data-monitor-search-empty]'].hidden, false);
    m.search('');
    assert.equal(m.controls['.monitor-empty'].hidden, false);
    assert.equal(m.controls['[data-monitor-search-empty]'].hidden, true);
    assert.equal(m.controls['.monitor-filter-empty'].hidden, true);
});

test('dashboard places the labeled search before the chips and escapes row metadata', () => {
    const html = read('monitorDashboard.php');
    const input = html.indexOf('<input type="search"');
    assert.ok(input >= 0 && input < html.indexOf('<div class="monitor-chips" role="group"'));
    assert.ok(html.includes('data-monitor-search aria-label="<?php echo $esc($searchLabel); ?>"'));
    assert.ok(html.includes("$jobTitle . ' #' . $jobId . ' ' . $streamerHost($job['streamers_id'], true)"));
    assert.ok(html.includes('data-monitor-search="<?php echo $esc(strtolower($searchText)); ?>"'));
    assert.ok(html.includes('data-monitor-search-empty role="status" hidden'));
});
