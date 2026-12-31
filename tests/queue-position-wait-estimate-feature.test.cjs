const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');
const page = read('index.php');

function loadHelpers() {
    const start = page.indexOf('function formatQueueWait(seconds)');
    const end = page.indexOf('function checkProgress()', start);
    assert.ok(start >= 0 && end > start, 'Queue wait helpers precede the status poll');
    const context = {
        queueWaitLabels: {
            position: 'Position %s of %s', short: 'under a minute',
            minutes: '%s min', hours: '%s h %s min', estimate: 'Estimated wait'
        }
    };
    vm.runInNewContext(page.slice(start, end), context);
    return context;
}

function makeCard() {
    const badge = {
        value: '', visible: false, writes: 0,
        text(value) {
            if (!arguments.length) return this.value;
            this.value = value;
            this.writes++;
            return this;
        },
        toggle(visible) { this.visible = visible; return this; },
        attr(name, value) { this[name] = value; return this; }
    };
    return {
        badge,
        find(selector) {
            assert.equal(selector, '.queue-position');
            return badge;
        }
    };
}

test('rough waits use readable units and reject invalid data', () => {
    const {formatQueueWait} = loadHelpers();
    for (const seconds of [undefined, null, 0, -1, Infinity, NaN, 1.5, '60', '<b>1</b>']) {
        assert.equal(formatQueueWait(seconds), '');
    }
    assert.equal(formatQueueWait(1), '~under a minute');
    assert.equal(formatQueueWait(59), '~under a minute');
    assert.equal(formatQueueWait(60), '~1 min');
    assert.equal(formatQueueWait(120), '~2 min');
    assert.equal(formatQueueWait(3600), '~1 h 0 min');
    assert.equal(formatQueueWait(7380), '~2 h 3 min');
});

test('one badge updates without duplicate announcements and keeps the position without history', () => {
    const {updateQueueWait} = loadHelpers();
    const card = makeCard();
    const badge = card.badge;
    const job = {status: 'queue', queue_position: 2, queue_waiting_total: 2, queue_wait_seconds: 180};
    updateQueueWait(card, job);
    assert.equal(badge.value, 'Position 2 of 2 · ~3 min');
    assert.equal(badge.title, 'Estimated wait');
    assert.equal(badge.visible, true);
    updateQueueWait(card, job);
    assert.equal(badge.writes, 1);
    updateQueueWait(card, {...job, queue_wait_seconds: undefined});
    assert.equal(badge.value, 'Position 2 of 2');
    assert.equal(badge.title, null);
    assert.equal(badge.visible, true);
    updateQueueWait(card, {...job, status: 'QUEUE', queue_position: 1, queue_waiting_total: 1, queue_wait_seconds: 90});
    assert.equal(badge.value, 'Position 1 of 1 · ~2 min');
    updateQueueWait(card, {...job, queue_wait_seconds: '<img>'});
    assert.equal(badge.value, 'Position 2 of 2');
});

test('invalid positions, processing and removed jobs clear the entire badge', () => {
    const {updateQueueWait} = loadHelpers();
    const card = makeCard();
    const job = {status: 'queue', queue_position: 2, queue_waiting_total: 2, queue_wait_seconds: 180};
    const changes = ['encoding', 'downloading', 'downloaded', 'packing', 'fixing', 'transferring', 'done', 'error', null, 123].map(status => ({status}));
    changes.push({queue_position: 0}, {queue_position: '<img>'}, {queue_position: 1.5}, {queue_waiting_total: 1}, {queue_position: undefined}, {queue_waiting_total: '2'});
    for (const change of changes) {
        updateQueueWait(card, job);
        updateQueueWait(card, {...job, ...change});
        assert.equal(card.badge.value, '');
        assert.equal(card.badge.visible, false);
        assert.equal(card.badge.title, null);
    }
    updateQueueWait(card, job);
    updateQueueWait(card, {});
    assert.equal(card.badge.value, '');
    assert.equal(card.badge.visible, false);
});

test('the poll updates a single accessible badge independently of job value rendering', () => {
    const status = read('status.php');
    const template = read('encodeProgressTemplate.html');
    const css = read('css/style.css');
    for (const key of ['queue_position', 'queue_waiting_total', 'queue_wait_seconds']) {
        assert.ok(status.includes(`['${key}']`));
    }
    assert.ok(status.includes('ORDER BY modified DESC, id DESC LIMIT 10'));
    assert.ok(status.includes('TIMESTAMPDIFF(SECOND, created, modified)'));
    assert.ok(template.includes('queue-position" aria-live="polite" aria-atomic="true" style="display: none;"'));
    assert.equal(template.split('queue-position').length, 2);
    assert.ok(!template.includes('queue-wait'));
    assert.ok(!page.includes('.queue-wait'));
    assert.ok(!css.includes('.queue-wait'));
    const visual = page.slice(page.indexOf('function updateQueueItemVisual(queueItem)'), page.indexOf('function setEncodingProgress('));
    assert.ok(!visual.includes('updateQueueWait('));
    assert.ok(visual.includes('escapeHTML(queueItem.title)'));
    assert.ok(visual.includes(".text(queueItem.name || '')"));
    const poll = page.slice(page.indexOf('function checkProgress()'), page.indexOf('var checkProgressRemoveTimeout'));
    assert.ok(poll.includes('updateQueueWait($(this), {})'));
    assert.ok(poll.indexOf("updateQueueWait($('#encodeProgress' + item.id), item)") > poll.indexOf('createQueueItem(item,'));
});
