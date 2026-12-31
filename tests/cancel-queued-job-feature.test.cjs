const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', name), 'utf8');

function setup() {
    const state = {id: 'encodeProgress12', waiting: true, disabled: false, confirms: 0, requests: [], refreshes: 0};
    const document = {};
    const button = {
        closest: () => item,
        prop(name, value) {
            assert.equal(name, 'disabled');
            if (value === undefined) return state.disabled;
            state.disabled = value;
            return this;
        }
    };
    const item = {
        length: 1,
        0: {},
        attr: name => name === 'id' ? state.id : undefined,
        hasClass: name => name === 'queue-item-status-queue' && state.waiting,
        find: () => button,
        remove() { state.removed = true; },
        removeClass() { return this; },
        css() { return this; },
        on(name, handler) { state.end = handler; return this; },
        addClass(names) { state.animation = names; return this; }
    };
    function $(target) {
        if (typeof target === 'function') return;
        if (target === document) return {on(event, selector, handler) {
            assert.equal(event, 'click');
            assert.equal(selector, '.queue-cancel-btn');
            state.click = () => handler.call(button);
        }};
        if (target === button) return button;
        assert.equal(target, '#' + state.id);
        return item;
    }
    $.ajax = options => {
        state.requests.push(options);
        return {
            done(handler) { state.done = handler; return this; },
            fail(handler) { state.fail = handler; return this; }
        };
    };
    const window = {
        jQuery: $, encoderCancelURL: '/cancel?session=example',
        encoderCancelLabels: {cancel: 'Cancel', confirm: 'Confirm cancellation?', error: 'Failed'},
        confirm(message) { assert.equal(message, 'Confirm cancellation?'); state.confirms++; return state.accept; },
        alert(message) { state.message = message; },
        matchMedia: () => ({matches: state.reduced}),
        refreshQueue() { state.refreshes++; },
        setTimeout(handler, delay) { state.timer = handler; state.delay = delay; return 1; },
        clearTimeout() { state.timer = null; }
    };
    vm.runInNewContext(read('js/queueCancel.js'), {window, document});
    return state;
}

test('only canonical waiting cards can prompt, and dismissing sends nothing', () => {
    const state = setup();
    for (const id of ['encodeProgress0', 'encodeProgress01', 'encodeProgress-1', 'encodeProgress1x', 'other12']) {
        state.id = id;
        state.click();
    }
    state.id = 'encodeProgress12';
    state.waiting = false;
    state.click();
    assert.equal(state.confirms, 0);
    state.waiting = true;
    state.click();
    assert.equal(state.confirms, 1);
    assert.equal(state.requests.length, 0);
    assert.equal(state.disabled, false);
});

test('confirmation posts once, waits for matching success, then fades and refreshes', () => {
    const state = setup();
    state.accept = true;
    state.click();
    state.click();
    assert.equal(state.requests.length, 1);
    const request = state.requests[0];
    assert.equal(request.type, 'POST');
    assert.equal(request.url, '/cancel?session=example');
    assert.equal(request.data.id, '12');
    assert.equal(state.disabled, true);
    state.done({error: false, id: 12});
    assert.ok(state.animation.includes('animate__fadeOut'));
    assert.equal(state.removed, undefined);
    assert.equal(state.delay, 600);
    state.end({target: {}});
    assert.equal(state.removed, undefined);
    state.end();
    assert.equal(state.removed, true);
    assert.equal(state.timer, null);
    assert.equal(state.refreshes, 1);
});

test('errors and mismatched responses preserve the card and allow another attempt', () => {
    const state = setup();
    state.accept = true;
    state.click();
    state.fail({responseJSON: {error: true, msg: 'No longer waiting'}});
    assert.equal(state.message, 'No longer waiting');
    assert.equal(state.disabled, false);
    state.click();
    state.done({error: false, id: 13});
    assert.equal(state.message, 'Failed');
    assert.equal(state.disabled, false);
    assert.equal(state.removed, undefined);
    assert.equal(state.refreshes, 0);
});

test('reduced motion removes immediately and missing animation events have a fallback', () => {
    for (const reduced of [true, false]) {
        const state = setup();
        state.accept = true;
        state.reduced = reduced;
        state.click();
        state.done({error: false, id: '12'});
        if (reduced) assert.equal(state.animation, undefined);
        else state.timer();
        assert.equal(state.removed, true);
        assert.equal(state.refreshes, 1);
    }
});

test('handler locks and authorizes the waiting job before cleanup and record deletion', () => {
    const php = read('cancelQueueItem.json.php');
    let previous = -1;
    for (const fragment of ["$_SERVER['REQUEST_METHOD'] !== 'POST'", 'Login::getStreamerId()', 'FILTER_VALIDATE_INT', 'begin_transaction()', 'FOR UPDATE', 'new Encoder($id)', '!$isAdmin && $streamerId !== intval($encoder->getStreamers_id())', 'getStatus() !== Encoder::STATUS_QUEUE', '$encoder->deleteQueue(false);', '$encoder->delete();', '$remaining = $db->query(', '$remaining->fetch_assoc()', '$db->commit()', "'error' => false"]) {
        const index = php.indexOf(fragment);
        assert.ok(index > previous, fragment);
        previous = index;
    }
    const header = read('index.header.php');
    assert.ok(header.includes('window.encoderCancelURL'));
    assert.ok(header.indexOf('view/js/queueCancel.js') > header.indexOf('view/js/queueRetry.js'));
});
