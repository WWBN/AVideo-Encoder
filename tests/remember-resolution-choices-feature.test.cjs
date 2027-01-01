const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view/streamerResources/resolutions.php'), 'utf8');
const start = source.indexOf('<script>', source.indexOf('view/js/qualityPresets.js'));
const end = source.indexOf('</script>', start);
assert.ok(start >= 0 && end > start, 'Upload preferences script is present');
const script = source.slice(start + '<script>'.length, end);
const key = 'encoderResolutionChoice';

function load(value = null, hidden = [], blocked = false) {
    const nodes = {};
    const timers = [];
    const ready = [];
    let writes = 0;
    let reads = 0;
    for (const id of ['inputHLS', 'inputLow', 'inputSD', 'inputHD', 'inputAudioOnly', 'inputAutoMP4', 'inputWebM', 'inputAudioSpectrum']) {
        if (hidden.includes(id)) continue;
        const handlers = {};
        nodes[id] = {
            checked: id === 'inputHLS' || (hidden.includes('inputHLS') && ['inputLow', 'inputSD', 'inputHD'].includes(id)),
            changes: 0,
            addEventListener(type, handler) {
                (handlers[type] ||= []).push(handler);
            },
            dispatchEvent(event) {
                if (event.type === 'change') this.changes++;
                for (const handler of handlers[event.type] || []) handler.call(this, event);
            }
        };
    }
    const document = {
        getElementById: id => nodes[id] || null,
        addEventListener(type, handler, capture) {
            assert.equal(type, 'DOMContentLoaded');
            assert.equal(capture, true);
            ready.push(handler);
        }
    };
    const localStorage = {
        getItem(name) {
            assert.equal(name, key);
            reads++;
            if (blocked) throw new Error('Storage disabled');
            return value;
        },
        setItem(name, next) {
            assert.equal(name, key);
            if (blocked) throw new Error('Storage disabled');
            writes++;
            value = next;
        }
    };
    vm.runInNewContext(script, {
        document, localStorage,
        Event: class { constructor(type) { this.type = type; } },
        $: callback => ready.push(callback),
        setTimeout: callback => timers.push(callback)
    });
    while (ready.length) ready.shift()();
    return {
        nodes,
        saved: () => value,
        writes: () => writes,
        reads: () => reads,
        flush() { while (timers.length) timers.shift()(); },
        formats() {
            return ['inputHLS', 'inputLow', 'inputSD', 'inputHD'].filter(id => nodes[id]?.checked);
        }
    };
}

test('fresh defaults, change persistence and deferred click capture', () => {
    const page = load();
    assert.deepEqual(page.formats(), ['inputHLS']);
    assert.equal(page.writes(), 0);
    page.nodes.inputHLS.checked = false;
    page.nodes.inputHD.checked = true;
    page.nodes.inputHD.dispatchEvent({ type: 'change' });
    assert.deepEqual(JSON.parse(page.saved()), { hls: false, low: false, sd: false, hd: true, audioOnly: false });
    const next = load(page.saved());
    assert.deepEqual(next.formats(), ['inputHD']);
    next.nodes.inputHLS.checked = true;
    next.nodes.inputHLS.dispatchEvent({ type: 'click' });
    next.nodes.inputHD.checked = false;
    next.flush();
    assert.deepEqual(load(next.saved()).formats(), ['inputHLS']);
});

test('multiple MP4 resolutions survive together and HLS wins conflicts', () => {
    assert.deepEqual(load('{"low":true,"sd":true}').formats(), ['inputLow', 'inputSD']);
    assert.deepEqual(load('{"hls":true,"hd":true,"low":true}').formats(), ['inputHLS']);
});

test('missing choices retain available server defaults and are omitted on save', () => {
    const page = load('{"hls":true,"hd":false}', ['inputHLS', 'inputAudioOnly']);
    assert.deepEqual(page.formats(), ['inputLow', 'inputSD', 'inputHD']);
    page.nodes.inputLow.checked = false;
    page.nodes.inputLow.dispatchEvent({ type: 'change' });
    assert.deepEqual(JSON.parse(page.saved()), { low: false, sd: true, hd: true });
    assert.deepEqual(load('{"hd":true,"hls":false}', ['inputHD']).formats(), ['inputHLS']);
    assert.deepEqual(load('{"hd":true}', ['inputHLS']).formats(), ['inputHD']);
    assert.deepEqual(load('{"hd":true,"hls":"invalid"}', ['inputHLS']).formats(), ['inputHD']);
});

test('audio restores independently and only notifies on a changed value', () => {
    const page = load('{"audioOnly":true,"hls":false}');
    assert.deepEqual(page.formats(), ['inputHLS']);
    assert.equal(page.nodes.inputAudioOnly.checked, true);
    assert.equal(page.nodes.inputAudioOnly.changes, 1);
    assert.equal(page.writes(), 0);
    page.nodes.inputAudioOnly.checked = false;
    page.nodes.inputAudioOnly.dispatchEvent({ type: 'change' });
    assert.equal(page.writes(), 1);
    const next = load(page.saved());
    assert.equal(next.nodes.inputAudioOnly.checked, false);
    assert.equal(next.nodes.inputAudioOnly.changes, 0);
});

test('restoring audio on a site without HD preserves the previous HD choice', () => {
    const choice = JSON.stringify({ hls: false, low: false, sd: false, hd: true, audioOnly: true });
    const restricted = load(choice, ['inputHD']);
    restricted.flush();
    assert.deepEqual(restricted.formats(), ['inputHLS']);
    assert.equal(restricted.nodes.inputAudioOnly.checked, true);
    assert.equal(restricted.nodes.inputAudioOnly.changes, 1);
    assert.equal(restricted.writes(), 0);
    assert.equal(restricted.saved(), choice);
    assert.deepEqual(load(restricted.saved()).formats(), ['inputHD']);
});

test('invalid, empty and blocked storage leave the uploader usable', () => {
    for (const value of ['{', 'null', '[]', 'false', '42', '"hd"', '{}', '{"hls":false,"hd":false}', '{"hd":"true","audioOnly":1}', '{"hls":"false","hd":true}', '{"hd":true,"audioOnly":1}', '{"low":null,"audioOnly":true}']) {
        const page = load(value);
        assert.deepEqual(page.formats(), ['inputHLS']);
        assert.equal(page.nodes.inputAudioOnly.checked, false);
        assert.equal(page.writes(), 0);
    }
    const page = load(null, [], true);
    assert.deepEqual(page.formats(), ['inputHLS']);
    page.nodes.inputHD.dispatchEvent({ type: 'change' });
    page.nodes.inputHD.dispatchEvent({ type: 'click' });
    page.flush();
    assert.equal(page.writes(), 0);
});

test('automatic formats and unrelated advanced controls are untouched', () => {
    const page = load('{"hd":true}', ['inputHLS', 'inputLow', 'inputSD', 'inputHD', 'inputAudioOnly']);
    assert.equal(page.reads(), 0);
    for (const box of Object.values(page.nodes)) {
        assert.equal(box.checked, false);
        box.dispatchEvent({ type: 'change' });
    }
    assert.equal(page.writes(), 0);
});
