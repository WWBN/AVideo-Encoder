const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');

function monitor() {
    const page = read('monitorTab.php');
    const start = page.indexOf('var openJobs = new Set();');
    const end = page.indexOf('function refresh(manual)', start);
    assert.ok(start >= 0 && end > start, 'Monitor details handlers are present');
    const nodes = new Map();
    const handlers = {};
    const downloads = [];
    const urls = new Map();
    const timers = [];
    const document = {
        getElementById: id => nodes.get(id),
        body: {appendChild(link) { link.attached = true; }},
        createElement(tag) {
            assert.equal(tag, 'a');
            return {
                click() {
                    assert.ok(this.attached);
                    downloads.push({name: this.download, blob: urls.get(this.href), link: this});
                },
                remove() { this.attached = false; }
            };
        }
    };
    const context = {
        document,
        isOpen: () => true,
        $: target => ({on(event, selector, handler) {
            assert.equal(target, document);
            assert.equal(event, 'click');
            handlers[selector] = handler;
        }}),
        Blob: class {
            constructor(parts, options) { this.text = parts.join(''); this.type = options.type; }
        },
        URL: {
            createObjectURL(blob) { urls.set('blob:local', blob); return 'blob:local'; },
            revokeObjectURL(url) { urls.delete(url); }
        },
        setTimeout: callback => timers.push(callback)
    };
    vm.runInNewContext(page.slice(start, end), context);
    function row(id) {
        const panel = {hidden: true};
        const attrs = {'aria-controls': 'monitor-details-' + id, 'aria-expanded': 'false'};
        const button = {
            id: 'monitor-toggle-' + id,
            dataset: {job: id, details: 'Detalhes', hide: 'Ocultar'},
            getAttribute: key => attrs[key],
            setAttribute: (key, value) => { attrs[key] = value; },
            focus() { this.focused = true; }
        };
        nodes.set(button.id, button);
        nodes.set(attrs['aria-controls'], panel);
        return {button, panel, attrs, click: () => handlers['.monitor-details-toggle'].call(button)};
    }
    return {row, nodes, handlers, downloads, urls, timers, restore: context.restoreDetails};
}

test('failed jobs with diagnostic text use escaped content and existing admin and copy controls', () => {
    const dashboard = read('monitorDashboard.php');
    assert.ok(dashboard.includes('if (!Login::isAdmin())'));
    assert.ok(dashboard.includes("$job['status'] === Encoder::STATUS_ERROR && trim($errorText) !== ''"));
    assert.ok(dashboard.includes('$esc($errorText)'));
    assert.ok(dashboard.includes('$reasonHelp[$reason] ?? $reasonHelp[EncoderMonitor::REASON_UNKNOWN]'));
    for (const attribute of ['data-monitor-copy', 'data-monitor-download']) {
        assert.ok(dashboard.includes(attribute + '="<?php echo $escapedError; ?>"'));
    }
    assert.ok(dashboard.includes('class="monitor-details" hidden'));
    assert.ok(dashboard.includes('class="monitor-details-text"><span><?php echo $escapedError; ?></span>'));
    assert.ok(read('monitorTab.php').includes('restoreDetails(focusId);'));
});

test('independent panels restore after redraw, discard vanished jobs and retain toggle focus', () => {
    const m = monitor();
    const first = m.row('3');
    const second = m.row('8');
    first.click();
    assert.equal(first.panel.hidden, false);
    assert.equal(first.attrs['aria-expanded'], 'true');
    assert.equal(first.button.textContent, 'Ocultar');
    assert.equal(second.panel.hidden, true);
    second.click();
    m.nodes.clear();
    const replacement = m.row('3');
    m.restore(first.button.id);
    assert.equal(replacement.panel.hidden, false);
    assert.equal(replacement.button.focused, true);
    assert.equal(replacement.attrs['aria-expanded'], 'true');
    const returned = m.row('8');
    m.restore('');
    assert.equal(returned.panel.hidden, true);
    replacement.click();
    assert.equal(replacement.panel.hidden, true);
    assert.equal(replacement.attrs['aria-expanded'], 'false');
    assert.equal(replacement.button.textContent, 'Detalhes');
    m.restore('');
    assert.equal(replacement.panel.hidden, true);
});

test('download preserves multiline diagnostic text and releases the object URL', () => {
    const m = monitor();
    const text = '\nFFmpeg <input> & "café"\r\n' + 'x'.repeat(10000) + '\n';
    const filename = 'encoder-job-3-error.txt';
    m.handlers['[data-monitor-download]'].call({dataset: {monitorDownload: text, filename}});
    assert.equal(m.downloads.length, 1);
    const download = m.downloads[0];
    assert.equal(download.name, filename);
    assert.equal(download.blob.type, 'text/plain;charset=utf-8');
    assert.equal(download.blob.text, text);
    assert.equal(download.link.attached, false);
    m.timers.forEach(callback => callback());
    assert.equal(m.urls.size, 0);
});
