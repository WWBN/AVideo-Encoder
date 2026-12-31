const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');
const tab = read('monitorTab.php');
const scriptStart = tab.indexOf('<script>');
const scriptEnd = tab.indexOf('</script>', scriptStart);
const script = tab.slice(scriptStart + '<script>'.length, scriptEnd);

function makeJobs(entries) {
    const rows = entries.map(([group, reason]) => {
        const row = {
            dataset: {monitorGroup: group, monitorReason: reason},
            classList: {toggle(name, hidden) {
                assert.equal(name, 'monitor-row-hidden');
                row.hidden = hidden;
            }}
        };
        return row;
    });
    const chips = ['all', 'waiting', 'processing', 'failed', 'stalled'].map(group => ({
        dataset: {monitorFilter: group},
        setAttribute(name, value) {
            assert.equal(name, 'aria-pressed');
            this.pressed = value;
        }
    }));
    const elements = {
        '.monitor-reason-filter': {},
        '[data-monitor-reason-filter]': {},
        '.monitor-empty': entries.length ? null : {},
        '.monitor-filter-empty': {}
    };
    return {
        rows, chips, elements,
        querySelectorAll(selector) {
            return {'[data-monitor-group]': rows, '[data-monitor-filter]': chips}[selector];
        },
        querySelector(selector) { return elements[selector]; },
        visible() { return rows.filter(row => !row.hidden).map(row => row.dataset.monitorGroup); },
        pressed() { return chips.filter(chip => chip.pressed === 'true').map(chip => chip.dataset.monitorFilter); }
    };
}

function setup(entries) {
    const start = script.indexOf('var monitorFilter =');
    const end = script.indexOf('function isOpen()', start);
    assert.ok(start >= 0 && end > start, 'Monitor filtering code is present');
    let jobs = makeJobs(entries);
    const handlers = {};
    const context = {
        document: {querySelector(selector) {
            assert.equal(selector, '#monitor .monitor-jobs');
            return jobs;
        }},
        $: () => ({on(event, selector, handler) { handlers[event] = handler; }})
    };
    vm.runInNewContext(script.slice(start, end), context);
    context.applyMonitorFilter();
    return {
        get jobs() { return jobs; },
        click(group) { handlers.click.call(jobs.chips.find(chip => chip.dataset.monitorFilter === group)); },
        reason(value) { handlers.change.call({value}); },
        refresh(next) {
            jobs = next === null ? null : makeJobs(next);
            context.applyMonitorFilter();
        }
    };
}

const entries = [['waiting'], ['waiting'], ['processing'], ['stalled'], ['failed', 'download'], ['failed', 'conversion'], ['failed', 'transfer'], ['failed']];

test('status buttons select only matching jobs and restore all rows', () => {
    const ui = setup(entries);
    assert.deepEqual(ui.jobs.pressed(), ['all']);
    assert.equal(ui.jobs.visible().length, entries.length);
    for (const group of ['waiting', 'processing', 'stalled', 'failed']) {
        ui.click(group);
        assert.deepEqual(ui.jobs.pressed(), [group]);
        assert.deepEqual(ui.jobs.visible(), entries.filter(entry => entry[0] === group).map(entry => entry[0]));
        assert.equal(ui.jobs.elements['.monitor-reason-filter'].hidden, group !== 'failed');
    }
    ui.click('all');
    assert.equal(ui.jobs.visible().length, entries.length);
});

test('failure reasons survive new markup, missing data and zero matches', () => {
    const ui = setup(entries);
    ui.click('failed');
    for (const reason of ['download', 'conversion', 'transfer']) {
        ui.reason(reason);
        assert.deepEqual(ui.jobs.rows.filter(row => !row.hidden).map(row => row.dataset.monitorReason), [reason]);
    }
    ui.refresh([['waiting'], ['failed', 'download']]);
    assert.deepEqual(ui.jobs.pressed(), ['failed']);
    assert.equal(ui.jobs.elements['[data-monitor-reason-filter]'].value, 'transfer');
    assert.deepEqual(ui.jobs.visible(), []);
    assert.equal(Boolean(ui.jobs.elements['.monitor-filter-empty'].hidden), false);
    ui.refresh(null);
    ui.refresh(entries);
    assert.deepEqual(ui.jobs.visible(), ['failed']);
    assert.equal(ui.jobs.elements['.monitor-filter-empty'].hidden, true);
    ui.reason('all');
    assert.equal(ui.jobs.visible().length, 4);
    ui.reason('download');
    ui.click('waiting');
    ui.click('failed');
    assert.equal(ui.jobs.visible().length, 4);
    ui.refresh([]);
    assert.equal(ui.jobs.elements['.monitor-empty'].hidden, true);
    assert.equal(ui.jobs.elements['.monitor-filter-empty'].hidden, false);
    ui.click('all');
    assert.equal(ui.jobs.elements['.monitor-empty'].hidden, false);
    assert.equal(ui.jobs.elements['.monitor-filter-empty'].hidden, true);
});

test('dashboard uses the existing job and worker state and reapplies filters on replacement', () => {
    const dashboard = read('monitorDashboard.php');
    assert.ok(dashboard.includes('data-monitor-group='));
    assert.ok(dashboard.includes('data-monitor-reason='));
    assert.ok(dashboard.includes("$group === EncoderMonitor::GROUP_PROCESSING && !empty($job['dead_since'])"));
    assert.ok(dashboard.includes("$failedCount = intval($stats['errors'] ?? 0);"));
    assert.ok(dashboard.includes('$esc($filterCounts[$filter])'));
    const replace = script.indexOf("$('#encoderMonitorDashboard').replaceWith(html);");
    const update = script.indexOf('updateDot();', replace);
    assert.ok(replace >= 0 && update > replace);
    assert.ok(script.slice(replace, update).includes('applyMonitorFilter();'));
    assert.ok(read('css/monitor.css').includes('.monitor-jobs .monitor-row-hidden'));
});
