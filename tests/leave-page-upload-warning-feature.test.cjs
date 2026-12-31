const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'index.php'), 'utf8');

function dashboard() {
    const marker = source.indexOf('fileuploadstart.encoderLeave');
    assert.ok(marker >= 0, 'Dashboard listens for upload batches');
    const start = source.lastIndexOf('<script>', marker);
    const end = source.indexOf('</script>', marker);
    assert.ok(start >= 0 && end > marker);
    const events = new Map();
    const listeners = new Set();
    let additions = 0;
    let removals = 0;
    const pane = {
        on(name, callback) {
            const [type, namespace] = name.split('.');
            assert.equal(namespace, 'encoderLeave');
            events.set(type, callback);
            return this;
        }
    };
    function $(value) {
        if (typeof value === 'function') return value();
        assert.equal(value, '#upload');
        return pane;
    }
    const window = {
        addEventListener(type, callback) {
            assert.equal(type, 'beforeunload');
            additions++;
            listeners.add(callback);
        },
        removeEventListener(type, callback) {
            assert.equal(type, 'beforeunload');
            assert.equal(listeners.delete(callback), true, 'Removes the original handler');
            removals++;
        }
    };
    vm.runInNewContext(source.slice(start + '<script>'.length, end), { $, window });
    return {
        emit(type, target) {
            const callback = events.get(type);
            if (callback) callback.call(pane, { target, currentTarget: pane });
        },
        protection(expected) {
            assert.equal(listeners.size, Number(expected));
            let prevented = false;
            const event = { preventDefault() { prevented = true; } };
            for (const callback of listeners) callback(event);
            assert.equal(prevented, expected);
            assert.equal(event.returnValue, expected ? true : undefined);
        },
        counts() { return [additions, removals]; }
    };
}

test('Selection, queue activity and tab changes do not enable a warning', () => {
    const page = dashboard();
    const widget = {};
    for (const type of ['fileuploadadd', 'fileuploadchange', 'fileuploadprogressall', 'shown.bs.tab', 'ajaxStart', 'fileuploadstop']) {
        page.emit(type, widget);
        page.protection(false);
    }
    assert.deepEqual(page.counts(), [0, 0]);
});

test('Only the aggregate stop ends protection, including after failure and cancellation', () => {
    const page = dashboard();
    const widget = {};
    for (const outcome of ['fileuploaddone', 'fileuploadfail', 'fileuploadcancel']) {
        page.emit('fileuploadstart', widget);
        page.emit('fileuploadstart', widget);
        page.protection(true);
        for (const type of ['fileuploadprogress', 'fileuploadchunkdone', 'shown.bs.tab', outcome, 'fileuploadalways']) {
            page.emit(type, widget);
            page.protection(true);
        }
        page.emit('fileuploadstop', widget);
        page.emit('fileuploadstop', widget);
        page.protection(false);
    }
    assert.deepEqual(page.counts(), [3, 3]);
});

test('Independent widgets share one handler until the final batch stops', () => {
    const page = dashboard();
    const first = {};
    const second = {};
    page.emit('fileuploadstart', first);
    page.emit('fileuploadstart', second);
    page.emit('fileuploadstop', {});
    page.emit('fileuploadstop', first);
    page.protection(true);
    assert.deepEqual(page.counts(), [1, 0]);
    page.emit('fileuploadstop', second);
    page.protection(false);
    assert.deepEqual(page.counts(), [1, 1]);
});
