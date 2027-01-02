const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const source = read('view/js/queueNotify.js');

function setup({permission = 'default', mode = 'promise', supported = true, pane = true} = {}) {
    const calls = [];
    const events = [];
    const listeners = {};
    const frames = new Map();
    let serial = 0;
    let requests = 0;
    let observer;
    let button;
    let fail = false;
    const labels = {on: 'Alert me', off: 'Stop alerts', done: 'Complete', failed: 'Failure', blocked: 'Blocked'};
    const rows = [];
    const root = {
        querySelectorAll(selector) {
            assert.equal(selector, '.queue-item');
            return rows;
        },
        insertBefore(node) {
            button = node;
            node.parentNode = this;
        }
    };
    function row(id, status, name) {
        return {
            id: 'encodeProgress' + id,
            className: 'panel queue-item queue-item-status-' + status + ' other',
            parentNode: root,
            querySelector(selector) {
                assert.equal(selector, '.queue-item-site');
                return name == null ? null : {textContent: name};
            },
            scrollIntoView() { events.push('scroll ' + id); }
        };
    }
    rows.push(row(1, 'queue', '  Video <one>  '), row(2, 'encoding', 'Two'), row(3, 'error', 'Three'), row(4, 'done', 'Four'));
    class Notification {
        static permission = permission;
        static requestPermission(callback) {
            requests++;
            if (mode === 'throw') throw new Error('unavailable');
            if (mode === 'reject') return Promise.reject(new Error('unavailable'));
            this.permission = mode === 'deny' ? 'denied' : 'granted';
            if (mode === 'callback' || mode === 'both') callback(this.permission);
            if (mode !== 'callback') return Promise.resolve(this.permission);
        }
        constructor(title, options) {
            if (fail) throw new TypeError('unsupported constructor');
            this.title = title;
            this.options = options;
            calls.push(this);
        }
        close() { events.push('close'); }
    }
    const document = {
        body: root,
        hidden: true,
        readyState: 'loading',
        addEventListener(type, handler) { listeners[type] = handler; },
        getElementById(id) {
            if (id === 'encoding') return pane ? root : null;
            if (id === 'queueNotifyToggle') return button;
            return rows.find(item => item.id === id);
        },
        querySelector(selector) {
            assert.equal(selector, 'a[href="#encoding"]');
            return {click() { events.push('tab'); }};
        },
        createElement(tag) {
            return {
                tag, children: [], attrs: {},
                appendChild(node) { this.children.push(node); },
                setAttribute(key, value) { this.attrs[key] = value; },
                addEventListener(type, handler) { this[type] = handler; }
            };
        }
    };
    const window = {
        Notification: supported ? Notification : undefined,
        QUEUE_NOTIFY_LABELS: labels,
        focus() { events.push('focus'); },
        requestAnimationFrame(callback) { frames.set(++serial, callback); return serial; },
        cancelAnimationFrame(id) { frames.delete(id); }
    };
    class MutationObserver {
        constructor(callback) { observer = callback; }
        observe(target, options) {
            assert.equal(target, root);
            assert.ok(options.childList && options.subtree && options.attributes);
            assert.deepEqual(Array.from(options.attributeFilter), ['class']);
        }
    }
    vm.runInNewContext(source, {window, document, MutationObserver});
    if (listeners.DOMContentLoaded) listeners.DOMContentLoaded();
    return {
        button, calls, events, rows, row, document, Notification, frames, labels,
        requests: () => requests,
        fail(value) { fail = value; },
        scan() { observer(); },
        flush() {
            const callbacks = Array.from(frames.values());
            frames.clear();
            callbacks.forEach(callback => callback());
        },
        status(index, status) {
            rows[index].className = 'queue-item queue-item-status-' + status;
            observer();
        }
    };
}

test('header loads translated notification controls and responsive styles', () => {
    const header = read('view/index.header.php');
    const start = header.indexOf('window.QUEUE_NOTIFY_LABELS');
    const end = header.indexOf('view/js/queueNotify.js?cache=');
    assert.ok(start >= 0 && end > start);
    const labels = header.slice(start, end);
    for (const key of ['on', 'off', 'done', 'failed', 'blocked']) {
        assert.ok(labels.includes("'" + key + "' => function_exists('__') ? __("));
    }
    assert.ok(labels.includes('JSON_HEX_TAG'));
    assert.ok(header.includes("filemtime(__DIR__ . '/js/queueNotify.js')"));
    const css = read('view/css/style.css');
    assert.ok(css.includes('#queueNotifyToggle:focus-visible'));
    assert.ok(css.includes('@media (max-width: 767px) {\n    #queueNotifyToggle'));
});

test('unsupported browsers have no button or permission request', () => {
    const app = setup({supported: false});
    assert.equal(app.button, undefined);
    assert.equal(app.requests(), 0);
});

test('permission is requested only on activation and the granted toggle stays local', async () => {
    for (const mode of ['promise', 'callback', 'both']) {
        const app = setup({mode, pane: false});
        const button = app.button;
        assert.equal(button.tag, 'button');
        assert.equal(button.type, 'button');
        assert.equal(button.attrs['aria-pressed'], 'false');
        assert.equal(button.children[1].textContent.trim(), app.labels.on);
        assert.equal(app.requests(), 0);
        button.click();
        await Promise.resolve();
        assert.equal(app.requests(), 1);
        assert.equal(button.attrs['aria-pressed'], 'true');
        assert.equal(button.children[1].textContent.trim(), app.labels.off);
        button.click();
        assert.equal(button.attrs['aria-pressed'], 'false');
        button.click();
        assert.equal(app.requests(), 1);
        assert.equal(button.attrs['aria-pressed'], 'true');
    }
    assert.equal(setup({permission: 'granted'}).button.attrs['aria-pressed'], 'false');
});

test('denied permission disables the control and failed requests leave it off', async () => {
    const denied = setup({permission: 'denied'});
    assert.equal(denied.button.disabled, true);
    assert.equal(denied.button.title, denied.labels.blocked);
    assert.equal(denied.requests(), 0);
    for (const mode of ['deny', 'throw', 'reject']) {
        const app = setup({mode});
        app.button.click();
        await Promise.resolve();
        assert.equal(app.button.attrs['aria-pressed'], 'false');
        assert.equal(app.button.disabled, mode === 'deny');
        app.status(0, 'done');
        assert.equal(app.calls.length, 0);
    }
});

test('only new terminal transitions notify, including after retries and card replacement', () => {
    const app = setup({permission: 'granted'});
    app.button.click();
    app.scan();
    assert.equal(app.calls.length, 0);
    app.status(0, 'done');
    app.scan();
    assert.equal(app.calls.length, 1);
    assert.equal(app.calls[0].title, 'Complete');
    assert.equal(app.calls[0].options.body, 'Video <one> — Complete');
    assert.equal(app.calls[0].options.tag, 'encoder-queue-1');
    app.status(1, 'error');
    assert.equal(app.calls.length, 2);
    assert.equal(app.calls[1].options.body, 'Two — Failure');
    app.status(2, 'done');
    app.status(3, 'error');
    app.rows.push(app.row(5, 'done', 'Old'), app.row('bad', 'queue', 'Invalid'));
    app.scan();
    app.status(5, 'error');
    assert.equal(app.calls.length, 2);
    app.status(1, 'queue');
    app.rows[1] = app.row(2, 'done', 'Replacement');
    app.scan();
    assert.equal(app.calls.length, 3);
    assert.equal(app.calls[2].options.tag, 'encoder-queue-2');
    assert.equal(app.calls[2].options.body, 'Replacement — Complete');
    app.calls[1].onclick();
    assert.deepEqual(app.events, ['focus', 'tab', 'scroll 2', 'close']);
});

test('visible, disabled and revoked transitions stay silent and hidden scans need no animation frame', () => {
    const app = setup({permission: 'granted'});
    app.button.click();
    app.document.hidden = false;
    app.status(0, 'done');
    app.scan();
    assert.equal(app.frames.size, 1);
    app.flush();
    app.document.hidden = true;
    app.scan();
    app.button.click();
    app.status(1, 'error');
    app.button.click();
    app.scan();
    app.Notification.permission = 'denied';
    app.status(1, 'queue');
    app.status(1, 'done');
    assert.equal(app.calls.length, 0);
    app.Notification.permission = 'granted';
    app.status(0, 'queue');
    app.fail(true);
    assert.doesNotThrow(() => app.status(0, 'error'));
    app.fail(false);
    app.scan();
    assert.equal(app.calls.length, 0);
    app.status(0, 'queue');
    app.status(0, 'done');
    assert.equal(app.calls.length, 1);
    assert.equal(app.frames.size, 0);
});
