const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', name), 'utf8');
const source = read('js/queueDelayNotice.js');

function setup(hasUpload = true) {
    const events = {};
    const requests = [];
    const timers = [];
    let banner;
    function element(tag) {
        const attrs = new Map();
        return {
            tag, children: [], events: {},
            setAttribute(key, value) { attrs.set(key, value); },
            getAttribute(key) { return attrs.get(key) ?? null; },
            addEventListener(name, fn) { this.events[name] = fn; },
            appendChild(child) { this.children.push(child); },
            set innerHTML(value) { assert.fail('HTML must not be used'); }
        };
    }
    const target = {parentNode: {insertBefore(node, before) {
        assert.equal(before, target);
        assert.equal(banner, undefined);
        banner = node;
    }}};
    const upload = {closest: () => target};
    const document = {
        readyState: 'loading', hidden: false,
        createElement: element,
        querySelector: () => hasUpload ? upload : null,
        getElementById: id => banner && banner.id === id ? banner : null,
        addEventListener(name, fn) { events[name] = fn; }
    };
    const window = {
        encoderDelayLabels: {busy: 'Busy <b>safe</b> %d', delayed: 'Delayed, safe %d', close: 'Dismiss'},
        setInterval(fn, ms) { timers.push({fn, ms}); },
        fetch(url, options) {
            return new Promise((resolve, reject) => requests.push({url, options, resolve, reject}));
        }
    };
    vm.runInNewContext(source, {window, document});
    events.DOMContentLoaded();
    async function reply(data, ok = true) {
        requests.at(-1).resolve({ok, json: async () => data});
        for (let i = 0; i < 8; i++) await Promise.resolve();
    }
    return {banner, document, requests, timers, events, reply};
}

test('the notice only starts on upload pages and never duplicates itself', () => {
    const absent = setup(false);
    assert.equal(absent.banner, undefined);
    assert.equal(absent.requests.length, 0);
    assert.equal(absent.timers.length, 0);
    const ui = setup();
    ui.events.DOMContentLoaded();
    assert.equal(ui.timers.length, 1);
    assert.equal(ui.timers[0].ms, 30000);
    assert.equal(ui.requests.length, 1);
    assert.equal(ui.requests[0].url, 'view/queueDelayNotice.json.php');
    assert.equal(ui.requests[0].options.credentials, 'same-origin');
    assert.equal(ui.banner.hidden, true);
    assert.equal(ui.banner.getAttribute('role'), 'status');
    assert.equal(ui.banner.getAttribute('aria-live'), 'polite');
});

test('renders translated text safely and remembers dismissal only for the current state', async () => {
    const ui = setup();
    const {banner, reply} = ui;
    const [message, close] = banner.children;
    const poll = ui.timers[0].fn;
    assert.equal(close.tag, 'button');
    assert.equal(close.type, 'button');
    assert.equal(close.getAttribute('aria-label'), 'Dismiss');
    await reply({state: 'normal', ahead: 2});
    assert.equal(banner.hidden, true);
    poll();
    await reply({state: 'busy', ahead: 7});
    assert.equal(banner.hidden, false);
    assert.equal(message.textContent, 'Busy <b>safe</b> 7');
    close.events.click();
    assert.equal(banner.hidden, true);
    poll();
    await reply({state: 'busy', ahead: 9});
    assert.equal(banner.hidden, true);
    poll();
    await reply({state: 'delayed', ahead: 3});
    assert.equal(banner.getAttribute('data-state'), 'delayed');
    assert.equal(message.textContent, 'Delayed, safe 3');
    assert.equal(banner.hidden, false);
    close.events.click();
    poll();
    await reply({state: 'normal', ahead: 0});
    assert.equal(banner.hidden, true);
    poll();
    await reply({state: 'delayed', ahead: 1});
    assert.equal(banner.hidden, false);
    poll();
    await reply({state: 'normal', ahead: 0});
    assert.equal(banner.hidden, true);
});

test('polls only when visible, skips overlapping requests and tolerates failures', async () => {
    const ui = setup();
    const poll = ui.timers[0].fn;
    await poll();
    assert.equal(ui.requests.length, 1);
    await ui.reply({state: 'busy', ahead: 5});
    ui.document.hidden = true;
    await ui.events.visibilitychange();
    await poll();
    assert.equal(ui.requests.length, 1);
    ui.document.hidden = false;
    const resumed = ui.events.visibilitychange();
    assert.equal(ui.requests.length, 2);
    ui.requests.at(-1).reject(new Error('offline'));
    await resumed;
    for (const data of [null, {state: 'unknown', ahead: 3}, {state: 'normal', ahead: -1}, {state: 'delayed', ahead: '<img>'}]) {
        poll();
        await ui.reply(data);
    }
    poll();
    await ui.reply({state: 'normal', ahead: 0}, false);
    assert.equal(ui.banner.hidden, false);
    assert.equal(ui.banner.getAttribute('data-state'), 'busy');
    poll();
    await ui.reply({state: 'normal', ahead: 0});
    assert.equal(ui.banner.hidden, true);
});

test('endpoint gates the read-only queue snapshot and avoids building the admin dashboard', () => {
    const php = read('queueDelayNotice.json.php');
    const gate = php.indexOf('Login::canUpload()');
    assert.ok(gate >= 0 && gate < php.indexOf('$noticeResponse = queueNoticeSnapshot();'));
    assert.ok(php.includes('EncoderMonitor::isWorkerGone($job)'));
    assert.ok(php.includes('EncoderMonitor::getConfig()'));
    assert.ok(php.includes('Cache-Control: no-store'));
    assert.ok(php.includes("'ahead' => $waiting + $processing"));
    assert.doesNotMatch(php, /getDashboardData\s*\(|execRun\s*\(|EncoderMonitor::run\s*\(|->save\s*\(|\b(?:INSERT|UPDATE|DELETE)\b/);
    const header = read('index.header.php');
    assert.ok(header.includes('view/js/queueDelayNotice.js?cache='));
    const labels = header.slice(header.indexOf('window.encoderDelayLabels'), header.indexOf('window.QUEUE_NOTIFY_LABELS'));
    assert.ok(labels.includes('If your video is queued'));
    assert.ok(labels.includes('Videos waiting or processing: %d'));
    assert.doesNotMatch(labels, /Videos ahead|processed in order/);
    assert.ok(read('css/style.css').includes('#queueDelayBanner[hidden]'));
});
