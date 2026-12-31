const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');

function setup() {
    const document = {};
    const requests = [];
    const alerts = [];
    let click;
    const labels = {retry: 'Retry', waiting: 'Queued', confirmation: 'Requeued by user', error: 'An error occurred'};
    function element(classes = '') {
        return {
            classes: new Set(classes.split(' ')),
            attrs: {}, children: {},
            attr(key, value) {
                if (value === undefined) return this.attrs[key];
                this.attrs[key] = value;
                return this;
            },
            prop(key, value) { return this.attr(key, value); },
            closest(selector) { assert.equal(selector, '.queue-item'); return item; },
            find(selector) { return this.children[selector] ||= element(); },
            hasClass(name) { return this.classes.has(name); },
            removeClass(names) { names.split(' ').forEach(name => this.classes.delete(name)); return this; },
            addClass(name) { this.classes.add(name); return this; },
            text(value) { this.value = value; return this; },
            show() { this.visible = true; return this; }
        };
    }
    const item = element('queue-item queue-item-status-error').attr('id', 'encodeProgress3');
    const button = element('queue-retry');
    const stage = item.find('.queue-item-stage');
    const badge = item.find('#queueItemStatus3').addClass('label-status-error');
    function $(target) {
        if (typeof target === 'function') return;
        if (target === document) return {on(event, selector, handler) {
            assert.equal(event, 'click');
            assert.equal(selector, '.queue-retry');
            click = handler;
        }};
        return target;
    }
    $.ajax = options => {
        const request = {options, done(fn) { this.resolve = fn; return this; }, fail(fn) { this.reject = fn; return this; }};
        requests.push(request);
        return request;
    };
    const window = {jQuery: $, encoderRetryURL: '/retry', encoderRetryLabels: labels, alert: text => alerts.push(text)};
    vm.runInNewContext(read('js/queueRetry.js'), {document, window});
    return {item, button, stage, badge, requests, alerts, click: () => click.call(button)};
}

test('retry posts only the selected id and switches the failed card to waiting once', () => {
    const ui = setup();
    ui.click();
    ui.click();
    assert.equal(ui.requests.length, 1);
    assert.equal(ui.button.prop('disabled'), true);
    const request = ui.requests[0];
    assert.equal(request.options.url, '/retry');
    assert.equal(request.options.type, 'POST');
    assert.deepEqual({...request.options.data}, {id: '3'});
    request.resolve({error: false, id: 3, status: 'queue'});
    assert.equal(ui.item.hasClass('queue-item-status-error'), false);
    assert.equal(ui.item.hasClass('queue-item-status-queue'), true);
    assert.equal(ui.badge.value, 'Queued');
    assert.equal(ui.badge.hasClass('label-status-error'), false);
    assert.equal(ui.stage.visible, true);
    assert.equal(ui.stage.find('.queue-item-stage-text').value, 'Requeued by user');
    ui.click();
    assert.equal(ui.requests.length, 1);
});

test('server errors leave the item failed and allow a second attempt', () => {
    const ui = setup();
    ui.click();
    ui.requests[0].reject({responseJSON: {error: true, msg: 'Permission denied'}});
    assert.deepEqual(ui.alerts, ['Permission denied']);
    assert.equal(ui.button.prop('disabled'), false);
    assert.equal(ui.item.hasClass('queue-item-status-error'), true);
    ui.click();
    ui.requests[1].resolve({error: false, id: 4, status: 'queue'});
    assert.equal(ui.item.hasClass('queue-item-status-error'), true);
    assert.equal(ui.button.prop('disabled'), false);
    assert.equal(ui.alerts[1], 'An error occurred');
});

test('invalid ids and non-failed cards do not submit', () => {
    const ui = setup();
    for (const id of ['encodeProgress0', 'encodeProgress3x', 'other3', '']) {
        ui.item.attr('id', id);
        ui.click();
    }
    ui.item.attr('id', 'encodeProgress3').removeClass('queue-item-status-error').addClass('queue-item-status-encoding');
    ui.click();
    assert.equal(ui.requests.length, 0);
});

test('a polling update to processing is preserved when the request finishes', () => {
    const ui = setup();
    ui.click();
    ui.item.removeClass('queue-item-status-error').addClass('queue-item-status-encoding');
    ui.requests[0].resolve({error: false, id: 3, status: 'queue'});
    assert.equal(ui.item.hasClass('queue-item-status-encoding'), true);
    assert.equal(ui.item.hasClass('queue-item-status-queue'), false);
    assert.equal(ui.button.prop('disabled'), false);
});

test('the header builds the retry URL without requiring the session helper', () => {
    const header = read('index.header.php');
    assert.ok(header.includes("function_exists('getPHPSessionIDURL')"));
    assert.ok(!header.includes("retryQueueItem.json.php?' . getPHPSessionIDURL()"));
    assert.ok(header.includes("'view/retryQueueItem.json.php' . ("));
});

test('every retry label has a fallback when the shared header loads without translations', () => {
    const header = read('index.header.php');
    const start = header.indexOf('window.encoderRetryLabels =');
    const end = header.indexOf('], JSON_HEX_TAG', start);
    assert.ok(start >= 0 && end > start);
    const block = header.slice(start, end);
    const labels = {retry: 'Retry', waiting: 'Queued', confirmation: 'Requeued by user', error: 'An error occurred'};
    for (const [key, label] of Object.entries(labels)) {
        assert.ok(block.includes(`'${key}' => function_exists('__') ? __('${label}', true) : '${label}'`), `Missing guarded translation for ${key}`);
    }
});

test('the template, translated labels, and endpoint are connected', () => {
    const template = read('encodeProgressTemplate.html');
    assert.ok(template.includes('type="button" class="btn btn-warning btn-sm queue-retry"'));
    assert.ok(template.includes('aria-live="polite"'));
    const header = read('index.header.php');
    assert.ok(header.includes("__('Retry', true)"));
    assert.ok(header.indexOf('jquery.min.js') < header.indexOf('view/js/queueRetry.js'));
    const php = read('retryQueueItem.json.php');
    assert.ok(php.includes('Login::getStreamerId()'));
    assert.ok(php.includes('Login::isAdmin()'));
    assert.ok(php.includes('$encoder->getStreamers_id()'));
    assert.ok(php.includes('FOR UPDATE'));
    assert.ok(php.includes('$encoder->getStatus() !== Encoder::STATUS_ERROR'));
    assert.ok(php.includes('$encoder->setStatus(Encoder::STATUS_QUEUE, false)'));
    assert.ok(!php.includes('setPriority('));
    assert.ok(!php.includes('execRun('));
});
