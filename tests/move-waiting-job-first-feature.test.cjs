const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', name), 'utf8');

function setup(phone = false, extra = {}) {
    const handlers = {};
    const requests = [];
    const notices = [];
    let refreshes = 0;
    const document = {body: {}, createTextNode: text => ({text}), createComment: () => ({})};
    const cards = [];
    const root = {
        querySelectorAll: () => cards.slice(),
        querySelector: selector => cards.find(card => selector.startsWith('#' + card.id + ' '))?.button,
        replaceChild(next, old) {
            const index = cards.indexOf(old);
            assert.ok(index >= 0);
            cards[index] = next;
            next.parentNode = root;
        }
    };
    document.getElementById = () => root;
    document.activeElement = document.body;
    function card(id, rank, waiting = true) {
        const badge = {style: {display: ''}, textContent: 'Position ' + rank + ' of 3'};
        const priority = {textContent: '', isPriority: true};
        const item = {
            id: 'encodeProgress' + id, parentNode: root, badge, priority, waiting,
            classList: {contains: name => name === 'queue-item-status-queue' && item.waiting},
            querySelector(selector) {
                if (selector === '.queue-position') return badge;
                if (selector === '.queue-item-heading') return item;
                if (selector === '.queue-move-front-btn') return item.button;
                if (selector === '.queue-item-site') return {textContent: 'Video ' + id};
                if (selector === '.label-priority') return priority;
                return null;
            }
        };
        cards.push(item);
        return item;
    }
    let sync;
    function $(value) {
        if (typeof value === 'function') return value();
        if (value === document) return {on(name, ...args) { handlers[name] = args.at(-1); }};
        if (value.isPriority) return {
            empty() { value.textContent = ''; return this; },
            append(node) { if (typeof node === 'object') value.textContent += node.text; return this; }
        };
        if (typeof value === 'string') {
            const classes = new Set(['btn-xs']);
            const button = {classes, classList: {toggle(name, enabled) { if (enabled) classes.add(name); else classes.delete(name); }},
                setAttribute(key, val) { this[key] = val; },
                remove() { delete this.item.button; }, focus() { document.activeElement = this; }};
            return {0: button, attr() { return this; }, append() { return this; },
                appendTo(item) { item.button = button; button.item = item; return this; }};
        }
        return {closest: () => [value.item], hasClass: () => true};
    }
    $.ajax = options => {
        const request = {options, done(fn) { this.success = fn; return this; }, fail(fn) { this.failure = fn; return this; }};
        requests.push(request);
        return request;
    };
    const window = Object.assign({jQuery: $, encoderMoveFrontURL: 'move', encoderMoveFrontToken: 'session-token',
        encoderMoveFrontLabels: {move: 'Move to front', moved: 'Moved', already: 'Already', error: 'Error'},
        matchMedia: () => ({matches: phone}),
        refreshQueue() { refreshes++; }, swal: options => notices.push(options.text)}, extra);
    class MutationObserver { constructor(fn) { sync = fn; } observe() {} }
    vm.runInNewContext(read('js/queueMoveFront.js'), {window, document, MutationObserver});
    return {card, cards, handlers, requests, notices, sync, document, refreshes: () => refreshes};
}

test('only waiting cards behind the first receive one accessible button across redraws', () => {
    const {card, sync, cards, handlers, document} = setup();
    const last = card(3, 3);
    const processing = card(4, 2, false);
    const first = card(1, 1);
    const second = card(2, 2);
    sync();
    assert.deepEqual(cards, [first, processing, second, last]);
    assert.equal(first.button, undefined);
    assert.equal(processing.button, undefined);
    assert.equal(last.button['aria-label'], 'Move to front — Video 3');
    const original = second.button;
    sync();
    assert.equal(second.button, original);
    handlers.focusin({target: original});
    original.remove();
    sync();
    assert.equal(document.activeElement, second.button);
    second.waiting = false;
    sync();
    assert.equal(second.button, undefined);
    last.badge.style.display = 'none';
    sync();
    assert.equal(last.button, undefined);
});

test('POST carries the session token, blocks duplicates, recovers from errors and shows the new priority', () => {
    const {card, sync, handlers, requests, notices, refreshes} = setup();
    const item = card(2, 2);
    sync();
    handlers.click.call(item.button);
    handlers.click.call(item.button);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].options.type, 'POST');
    assert.equal(requests[0].options.data.id, '2');
    assert.equal(requests[0].options.data.csrfToken, 'session-token');
    item.button.remove();
    sync();
    assert.equal(item.button.disabled, true);
    requests[0].failure({responseJSON: {msg: 'Denied'}});
    assert.equal(item.button.disabled, false);
    assert.deepEqual(notices, ['Denied']);
    handlers.click.call(item.button);
    requests[1].success({id: 2, priority: 3, error: false});
    assert.equal(refreshes(), 1);
    assert.equal(notices[1], 'Moved');
    assert.equal(item.priority.textContent, '3');
});

test('polling accepts JSON text and objects and updates the priority, order and action together', () => {
    const {card, sync, handlers, cards} = setup();
    const a = card(1, 1);
    const b = card(2, 2);
    sync();
    const poll = data => handlers.ajaxSuccess(null, null, {url: 'view/status.php?poll=1'}, data);
    poll(JSON.stringify({queue_list: [
        {id: 1, queue_position: 1, priority: null, streamer_priority: '4'},
        {id: 2, queue_position: 2, priority: '7', streamer_priority: '4'}
    ]}));
    assert.equal(a.priority.textContent, '4');
    assert.equal(b.priority.textContent, '7');
    poll({queue_list: [
        {id: 1, queue_position: 2, title: 'First <video>', streamer_priority: 4},
        {id: 2, queue_position: 1, priority: 0, streamer_priority: 4}
    ]});
    assert.equal(cards[0], b);
    assert.equal(b.priority.textContent, '0');
    assert.equal(b.button, undefined);
    assert.equal(a.button['aria-label'], 'Move to front — First <video>');
    poll('invalid JSON');
    sync();
    assert.equal(cards[0], b);
    assert.equal(b.priority.textContent, '0');
});

test('uses the normal page refresh without an independent status request or timer', () => {
    const urls = [];
    const intervals = [];
    const {card, cards, sync, handlers, requests, refreshes} = setup(false, {
        fetch(url) { urls.push(url); return Promise.resolve({ok: false}); },
        setInterval(fn, ms) { intervals.push(ms); },
        encoderCancelURL: 'view/cancelQueueItem.json.php?PHPSESSID=abc'
    });
    const first = card(1, 1);
    const last = card(2, 2);
    sync();
    assert.deepEqual(urls, []);
    assert.deepEqual(intervals, []);
    assert.equal(requests.length, 0);
    handlers.click.call(last.button);
    requests[0].success({id: 2, error: false, priority: 4, already: false});
    assert.equal(refreshes(), 1);
    assert.equal(last.priority.textContent, '4');
    assert.deepEqual(urls, []);
    assert.equal(requests.length, 1);
    first.badge.textContent = 'Position 2 of 2';
    last.badge.textContent = 'Position 1 of 2';
    handlers.ajaxSuccess(null, null, {url: 'view/status.php?PHPSESSID=abc'}, {queue_list: [
        {id: 1, queue_position: 2, priority: 5},
        {id: 2, queue_position: 1, priority: 4}
    ]});
    sync();
    assert.equal(cards[0], last);
    assert.equal(last.button, undefined);
    assert.ok(first.button);
    assert.equal(first.priority.textContent, '5');
    assert.deepEqual(urls, []);
    assert.deepEqual(intervals, []);
});

test('touch screens use the regular Bootstrap button and a no-op restores the action', () => {
    const {card, sync, handlers, requests, notices} = setup(true);
    const item = card(2, 2);
    sync();
    assert.equal(item.button.classes.has('btn-xs'), false);
    assert.equal(item.button.classes.has('btn-sm'), false);
    handlers.click.call(item.button);
    requests[0].success({id: 2, error: false, already: true, priority: 5});
    assert.equal(item.button.disabled, false);
    assert.deepEqual(notices, ['Already']);
});

test('endpoint source guards the first job and the priority floor before saving', () => {
    const php = read('moveQueueItemFront.json.php');
    const save = php.indexOf('$encoder->save()');
    assert.ok(save > 0);
    for (const part of ['isEncoderAdminCSRFTokenValid()', 'Login::canUpload()', 'getStreamers_id()', 'FOR UPDATE', 'Encoder::STATUS_QUEUE', 'Encoder::getAllQueue()', 'streamer_priority', '$already = $first[1] === $id;', '!$already && $first[0] <= 0', 'moveQueueFrontError(409', '$priority = $first[0] - 1;', '$encoder->setPriority($priority)']) {
        assert.ok(php.indexOf(part) >= 0 && php.indexOf(part) < save, part);
    }
    assert.equal(php.indexOf('$first[1] === $id || $first[0] <= 0'), -1);
    assert.equal(php.split('->setPriority(').length, 2);
    assert.ok(read('index.header.php').includes('view/js/queueMoveFront.js?cache='));
});
