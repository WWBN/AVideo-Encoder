const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', name), 'utf8');
const source = read('view/js/queueStalled.js');

function classes(...values) {
    const names = new Set(values);
    names.contains = names.has.bind(names);
    names.remove = names.delete.bind(names);
    return names;
}

function card(id, status = 'encoding') {
    const item = {
        classList: classes('queue-item', 'queue-item-status-' + status),
        marks: [],
        querySelector(selector) {
            if (selector === '[id^="encodingProgress"]') return this.progress;
            return this.marks[0] || null;
        }
    };
    item.progress = {
        item,
        id: 'encodingProgress' + id,
        classList: classes('progress', 'encodingProgress'),
        badge: {textContent: '40%'},
        aria: '0',
        querySelector(selector) {
            if (selector === '.progress-completed .badge') return this.badge;
            if (selector === '.progress-bar') return {getAttribute: name => name === 'aria-valuenow' ? this.aria : null};
            return null;
        }
    };
    return item;
}

function run(items, config) {
    let now = 1000;
    let mutation;
    let interval;
    const root = {querySelectorAll(selector) {
        assert.equal(selector, '.queue-item');
        return items;
    }};
    function wrap(nodes) {
        return {
            length: nodes.length,
            node: nodes[0],
            find(selector) {
                return wrap(nodes[0].marks.filter(mark => selector.includes(mark.selector)));
            },
            remove() {
                for (const node of nodes) node.item.marks.splice(node.item.marks.indexOf(node), 1);
            },
            text(value) {
                if (value === undefined) return nodes[0].text;
                nodes[0].text = value;
                nodes[0].writes++;
                return this;
            },
            insertAfter(target) {
                const previous = target.node || target;
                const item = previous.item;
                nodes[0].item = item;
                item.marks.splice(item.marks.indexOf(previous) + 1, 0, nodes[0]);
                return this;
            }
        };
    }
    function jquery(value) {
        if (typeof value === 'function') return value();
        if (typeof value === 'string') {
            const selector = value.includes('encoder-stalled-badge') ? '.encoder-stalled-badge' : '.encoder-stalled-line';
            return wrap([{selector, text: '', writes: 0}]);
        }
        return wrap([value]);
    }
    const window = {
        jQuery: jquery,
        encoderStalledLabels: {stalled: 'Stalled', elapsed: 'No progress for %d min'},
        encoderStalledConfig: config,
        setInterval(fn, delay) {
            assert.equal(delay, 30000);
            interval = fn;
        }
    };
    vm.runInNewContext(source, {
        window,
        Date: {now: () => now},
        document: {getElementById: id => id === 'encoding' ? root : null},
        MutationObserver: class {
            constructor(fn) { mutation = fn; }
            observe(target, options) {
                assert.equal(target, root);
                assert.ok(options.characterData && options.subtree && options.childList);
                assert.ok(options.attributeFilter.includes('aria-valuenow'));
            }
        }
    });
    return {
        tick(ms) { now += ms; interval(); },
        mutate() { mutation(); },
        window
    };
}

function clear(item) {
    assert.equal(item.classList.has('queue-item-stalled'), false);
    assert.equal(item.marks.length, 0);
}

test('five-minute threshold, quiet updates, polling and recovery', () => {
    const item = card(1);
    const clock = run([item]);
    clock.tick(299999);
    clear(item);
    item.progress.badge = {textContent: '40.0%'};
    clock.mutate();
    clock.tick(1);
    assert.ok(item.classList.has('queue-item-stalled'));
    assert.deepEqual(item.marks.map(mark => mark.text), ['Stalled', 'No progress for 5 min']);
    const line = item.marks[1];
    clock.mutate();
    clock.tick(30000);
    assert.equal(line.writes, 1);
    assert.equal(item.marks.length, 2);
    clock.tick(30000);
    assert.equal(item.marks[1], line);
    assert.equal(line.text, 'No progress for 6 min');
    assert.equal(line.writes, 2);
    item.progress.badge.textContent = '41%';
    clock.mutate();
    clear(item);
    clock.tick(300000);
    assert.equal(item.marks.length, 2);
    item.classList.add('queue-item-status-done');
    clock.mutate();
    clear(item);
    item.classList.remove('queue-item-status-done');
    clock.tick(600000);
    clear(item);
});

test('only active encoding data is tracked and preparing resets the clock', () => {
    const items = ['queue', 'error', 'done', 'downloading', 'packing', 'transferring'].map((status, i) => card(i + 1, status));
    const active = card(20);
    active.progress.badge = null;
    active.progress.aria = '12.5';
    items.push(active);
    const clock = run(items, {seconds: 2});
    clock.tick(2000);
    items.slice(0, -1).forEach(clear);
    assert.equal(active.marks.length, 2);
    active.progress.aria = '13';
    clock.mutate();
    clear(active);
    clock.tick(2000);
    assert.equal(active.marks.length, 2);
    active.progress.classList.add('stage-pending');
    clock.mutate();
    clear(active);
    active.progress.classList.remove('stage-pending');
    for (const value of ['Preparing', '', '101%', '-1%', '40% extra']) {
        active.progress.badge = {textContent: value};
        clock.mutate();
        clock.tick(600000);
        clear(active);
    }
    active.progress.badge = null;
    active.progress.aria = null;
    clock.mutate();
    clock.tick(600000);
    clear(active);
});

test('tracks by id across redraws and forgets removed jobs', () => {
    const items = [card(8), card(9)];
    const clock = run(items, {seconds: 60});
    clock.tick(30000);
    items[0] = card(8);
    items[1].progress.badge.textContent = '42%';
    clock.mutate();
    clock.tick(30000);
    assert.equal(items[0].marks[1].text, 'No progress for 1 min');
    clear(items[1]);
    items.shift();
    clock.mutate();
    clock.tick(60000);
    items.push(card(8));
    clock.mutate();
    clear(items[1]);
    assert.equal(items[0].marks.length, 2);
    items[0].progress = null;
    clock.mutate();
    clear(items[0]);
});

test('invalid overrides retain the default and missing dependencies are harmless', () => {
    const item = card(1);
    const clock = run([item], {seconds: -1});
    clock.tick(60000);
    clear(item);
    clock.window.encoderStalledConfig.seconds = 60;
    clock.mutate();
    assert.equal(item.marks.length, 2);
    for (const window of [{}, {jQuery() { throw new Error('missing labels'); }}, {encoderStalledLabels: {}}]) {
        assert.doesNotThrow(() => vm.runInNewContext(source, {window}));
    }
});

test('header loads the watcher and the retry endpoint still restricts retries to failures', () => {
    const header = read('view/index.header.php');
    assert.ok(header.includes('view/js/queueStalled.js?cache='));
    assert.ok(header.includes("__('No progress for %d min', true)"));
    assert.ok(header.includes('encoderStalledConfig = {seconds: 300}'));
    assert.ok(read('view/retryQueueItem.json.php').includes('getStatus() !== Encoder::STATUS_ERROR'));
    assert.ok(read('view/js/queueRetry.js').includes("!item.hasClass('queue-item-status-error')"));
});
