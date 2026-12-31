const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const tab = read('view/monitorTab.php');
const start = tab.indexOf('    function retryNotice(');
const end = tab.indexOf("    $(document).on('click', '[data-monitor-dismiss]'", start);

function setup(withToast = true) {
    assert.ok(start >= 0 && end > start, 'delegated retry handler exists');
    const requests = [];
    const notices = [];
    const dialogs = [];
    const elements = new Map();
    let handler;
    let accepted = true;
    let focused = false;
    let refreshed = 0;
    let refreshRequest;
    function deferred() {
        return {
            done(fn) { this.success = fn; return this; },
            fail(fn) { this.failure = fn; return this; }
        };
    }
    function element() {
        return {
            attrs: {},
            attr(key, value) {
                if (value === undefined) return this.attrs[key];
                this.attrs[key] = value;
                return this;
            },
            removeAttr(key) { delete this.attrs[key]; return this; },
            prop(key, value) { this[key] = value; return this; },
            toggleClass(key, value) { this[key] = value; return this; },
            text(value) { this.value = value; return this; },
            html() { return this.value; }
        };
    }
    const document = {
        getElementById(id) {
            assert.equal(id, 'monitorJobsHeading');
            return {focus() { focused = true; }};
        }
    };
    function $(key) {
        if (key === document) return {on(event, selector, fn) {
            assert.equal(event, 'click');
            assert.equal(selector, '#monitorRetryAll');
            handler = fn;
        }};
        if (typeof key !== 'string') return key;
        if (!elements.has(key)) elements.set(key, element());
        return elements.get(key);
    }
    $.ajax = options => {
        const request = deferred();
        requests.push({options, request});
        return request;
    };
    if (withToast) $.toast = options => notices.push(options);
    const context = {
        $, document, loading: false, retrying: false,
        retryURL: 'retry', dismissToken: 'session-token',
        retryConfirm: 'Retry all %d failed jobs?', retrySuccess: '%d job(s) requeued',
        retryFailed: 'Retry failed', failedText: 'Refresh failed',
        window: {
            confirm(message) { dialogs.push(message); return accepted; },
            matchMedia() { return {matches: true}; }
        },
        isOpen: () => true,
        refresh() { refreshed++; refreshRequest = deferred(); return refreshRequest; }
    };
    vm.runInNewContext(tab.slice(start, end), context);
    const button = element().attr('data-count', '2');
    return {
        requests, dialogs, notices, button, context,
        status: $('#monitorRetryStatus'),
        click(accept = true) { accepted = accept; handler.call(button); },
        get focused() { return focused; },
        get refreshed() { return refreshed; },
        get refreshRequest() { return refreshRequest; }
    };
}

test('cancel, invalid counts and an active refresh send no retry request', () => {
    const ui = setup();
    ui.click(false);
    assert.deepEqual(ui.dialogs, ['Retry all 2 failed jobs?']);
    for (const count of ['0', '-1', 'abc', '1.5']) {
        ui.button.attr('data-count', count);
        ui.click();
    }
    ui.button.attr('data-count', '2');
    ui.context.loading = true;
    ui.click();
    assert.equal(ui.dialogs.length, 1);
    assert.equal(ui.requests.length, 0);
    assert.ok(!ui.button.disabled);
});

test('one confirmed POST uses the session token and announces the actual count after refresh', () => {
    const ui = setup();
    ui.click();
    ui.click();
    assert.equal(ui.requests.length, 1);
    assert.equal(ui.dialogs.length, 1);
    assert.equal(ui.button.disabled, true);
    assert.equal(ui.button.attr('aria-busy'), 'true');
    const {options, request} = ui.requests[0];
    assert.equal(options.url, 'retry');
    assert.equal(options.type, 'POST');
    assert.equal(options.dataType, 'json');
    assert.equal(options.timeout, 15000);
    assert.equal(options.data.csrfToken, 'session-token');
    request.success({error: false, requeued: 1});
    assert.equal(ui.refreshed, 1);
    assert.equal(ui.notices.length, 0);
    ui.refreshRequest.success();
    assert.equal(ui.focused, true);
    assert.equal(ui.notices[0].text, '1 job(s) requeued');
    assert.equal(ui.notices[0].icon, 'success');
    assert.equal(ui.notices[0].showHideTransition, 'plain');
});

test('missing toast plugin leaves a visible live result, including zero after a race', () => {
    const ui = setup(false);
    ui.click();
    ui.requests[0].request.success({error: false, requeued: 0});
    ui.refreshRequest.success();
    assert.equal(ui.status.value, '0 job(s) requeued');
    assert.equal(ui.status['sr-only'], false);
});

test('network and response errors restore the control and allow another attempt', () => {
    const ui = setup();
    for (const response of [null, {error: true}, {error: false, requeued: -1}, {error: false, requeued: '<b>'}]) {
        ui.click();
        const request = ui.requests.at(-1).request;
        if (response === null) request.failure();
        else request.success(response);
        assert.equal(ui.button.disabled, false);
        assert.equal(ui.button.attr('aria-busy'), undefined);
        assert.equal(ui.notices.at(-1).icon, 'error');
        assert.equal(ui.notices.at(-1).text, 'Retry failed');
    }
    assert.equal(ui.requests.length, 4);
    assert.equal(ui.refreshed, 0);
});

test('the endpoint guards the queue and checks the current error state under a row lock', () => {
    const php = read('view/monitorRetryFailed.json.php');
    const write = php.indexOf('$encoder->save()');
    assert.ok(write > 0);
    for (const guard of ['!Login::isAdmin()', "$_SERVER['REQUEST_METHOD'] !== 'POST'", '!isEncoderAdminCSRFTokenValid()', 'FOR UPDATE', '$encoder->getStatus() !== Encoder::STATUS_ERROR', 'setStatus(Encoder::STATUS_QUEUE', 'setRetry_count($attempt)']) {
        const position = php.indexOf(guard);
        assert.ok(position >= 0 && position < write, guard);
    }
    assert.ok(php.includes("$cfg['retentionDays']"));
    assert.ok(php.includes('modified > NOW() - INTERVAL'));
    assert.ok(php.indexOf('$requeued++') > write);
    assert.ok(!php.includes('execRun('));
    assert.ok(!php.includes('sendToStreamer('));
});
