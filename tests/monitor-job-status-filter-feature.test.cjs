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
            hidden: false,
            classList: {toggle(name, on) { row.hidden = on; }}
        };
        return row;
    });
    const chips = ['all', 'waiting', 'processing', 'failed', 'stalled'].map(group => ({
        dataset: {monitorFilter: group},
        setAttribute(name, value) { this.pressed = value; }
    }));
    const elements = {
        '.monitor-reason-filter': {hidden: true},
        '[data-monitor-reason-filter]': {value: 'all'},
        '.monitor-filter-empty': {hidden: true}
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
    assert.ok(start >= 0 && end > start, 'filter code is present');
    let jobs = makeJobs(entries);
    const handlers = {};
    const context = {
        document: {querySelector() { return jobs; }},
        $: () => ({on(event, selector, handler) { handlers[event] = handler; }})
    };
    vm.runInNewContext(script.slice(start, end), context);
    return {
        get jobs() { return jobs; },
        apply() { context.applyMonitorFilter(); },
        click(group) { handlers.click.call(jobs.chips.find(chip => chip.dataset.monitorFilter === group)); },
        reason(value) { handlers.change.call({value}); },
        refresh(next) { jobs = next === null ? null : makeJobs(next); context.applyMonitorFilter(); }
    };
}

const entries = [['waiting'], ['waiting'], ['processing'], ['stalled'], ['failed', 'download'], ['failed', 'conversion'], ['failed']];

test('chips show only matching jobs and All restores them', () => {
    const ui = setup(entries);
    ui.apply();
    assert.equal(ui.jobs.visible().length, entries.length);
    for (const group of ['waiting', 'processing', 'stalled', 'failed']) {
        ui.click(group);
        assert.deepEqual(ui.jobs.pressed(), [group]);
        assert.deepEqual(ui.jobs.visible(), entries.filter(e => e[0] === group).map(e => e[0]));
        assert.equal(ui.jobs.elements['.monitor-reason-filter'].hidden, group !== 'failed');
    }
    ui.click('all');
    assert.equal(ui.jobs.visible().length, entries.length);
});

test('filter and reason survive refreshed markup and missing markup', () => {
    const ui = setup(entries);
    ui.click('failed');
    ui.reason('download');
    assert.equal(ui.jobs.visible().length, 1);
    ui.refresh(null);
    ui.refresh([['waiting'], ['failed', 'download'], ['failed', 'conversion']]);
    assert.deepEqual(ui.jobs.pressed(), ['failed']);
    assert.deepEqual(ui.jobs.rows.filter(r => !r.hidden).map(r => r.dataset.monitorReason), ['download']);
    ui.reason('transfer');
    assert.equal(ui.jobs.elements['.monitor-filter-empty'].hidden, false);
});

test('dashboard renders groups, chips and the refresh reapplies the filter', () => {
    const dashboard = read('monitorDashboard.php');
    assert.ok(dashboard.includes('data-monitor-group='));
    assert.ok(dashboard.includes('data-monitor-filter='));
    assert.ok(dashboard.includes('aria-pressed='));
    const replace = script.indexOf("$('#encoderMonitorDashboard').replaceWith(html);");
    const update = script.indexOf('updateDot();', replace);
    assert.ok(replace >= 0 && update > replace);
    assert.ok(script.slice(replace, update).includes('applyMonitorFilter();'));
    assert.ok(read('css/monitor.css').includes('monitor-row-hidden'));
});
