const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const script = read('view/js/audioResolutionLock.js');
const ids = ['inputHLS', 'inputLow', 'inputSD', 'inputHD'];

function setup({ automatic = false, restored = false, jquery = true } = {}) {
    const elements = {};
    const listeners = {};
    const timers = [];
    const attributes = new Map();
    const classes = new Set();
    function input(id, checked = false) {
        return elements[id] = { id, checked, disabled: false };
    }
    const audio = input('inputAutoAudio');
    const mp4 = input('inputAutoMP4', true);
    audio.name = mp4.name = 'format';
    const preset = input('qualityPreset');
    const extract = automatic ? null : input('inputAudioOnly', restored);
    const boxes = automatic ? [] : ids.map((id, i) => input(id, i === 1 || i === 2));
    if (!automatic) {
        elements.resolutionPanel = {
            dataset: { audioHint: 'Audio only' },
            querySelectorAll: selector => selector === '#qualityPreset' ? [preset] : boxes,
            classList: { toggle(name, on) { if (on) classes.add(name); else classes.delete(name); } },
            setAttribute(name, value) { attributes.set(name, value); },
            removeAttribute(name) { attributes.delete(name); }
        };
    }
    const document = {
        readyState: 'loading',
        getElementById: id => elements[id] || null,
        addEventListener(name, fn) { listeners[name] = fn; }
    };
    function $(selector) {
        const element = elements[selector.slice(1)];
        return Object.assign(Object.create($.fn), { 0: element, length: element ? 1 : 0 });
    }
    $.fn = {
        is(selector) {
            if (selector === ':disabled') return !!this[0]?.disabled;
            return !!this[0]?.checked;
        },
        val() { return ''; },
        map() { return { get: () => [] }; }
    };
    const originalIs = $.fn.is;
    const window = jquery ? { jQuery: $ } : {};
    const context = { window, document, setTimeout: fn => timers.push(fn), $, timezone: 'UTC', data: {} };
    vm.runInNewContext(script, context);
    listeners.DOMContentLoaded();
    const flush = () => { while (timers.length) timers.shift()(); };
    flush();
    function change(target, checked) {
        target.checked = checked;
        if (target === audio) mp4.checked = !checked;
        if (target === mp4) audio.checked = !checked;
        listeners.change({ target });
        flush();
    }
    function payload() {
        const uploader = read('view/mini-upload-form/assets/js/script.js');
        const start = uploader.indexOf('data.formData =');
        const end = uploader.indexOf('};', start);
        assert.ok(start >= 0 && end > start);
        vm.runInNewContext(uploader.slice(start, end + 2), context);
        return context.data.formData;
    }
    return { audio, mp4, extract, boxes, preset, window, $, originalIs, attributes, classes, change, payload };
}

test('both audio controls lock the panel independently and preserve the upload selection', () => {
    const ui = setup();
    const selected = [false, true, true, false];
    function verify(locked) {
        assert.equal(ui.window.avResolutionsLocked(), locked);
        assert.equal(ui.classes.has('resolutions-locked'), locked);
        assert.equal(ui.attributes.get('aria-disabled'), locked ? 'true' : undefined);
        assert.equal(ui.preset.disabled, locked);
        assert.deepEqual(ui.boxes.map(box => box.checked), selected);
        assert.ok(ui.boxes.every(box => box.disabled === locked));
        const data = ui.payload();
        assert.deepEqual(ids.map(id => data[id]), locked ? [false, false, false, false] : selected);
        assert.equal(data.audioOnly, ui.extract.checked);
        assert.equal(ui.$('#inputAutoAudio').is(':checked'), ui.audio.checked);
        assert.equal(ui.$('#inputLow').is(':disabled'), locked);
    }
    verify(false);
    ui.change(ui.audio, true);
    verify(true);
    ui.change(ui.mp4, true);
    verify(false);
    ui.change(ui.extract, true);
    verify(true);
    ui.change(ui.audio, true);
    ui.change(ui.extract, false);
    verify(true);
    ui.change(ui.mp4, true);
    verify(false);
});

test('restored audio locks immediately and existing disabled controls remain disabled', () => {
    const ui = setup({ restored: true, jquery: false });
    assert.ok(ui.boxes.every(box => box.disabled));
    ui.change(ui.extract, false);
    ui.boxes[0].disabled = true;
    ui.change(ui.extract, true);
    ui.change(ui.extract, false);
    assert.ok(ui.boxes[0].disabled);
    assert.ok(ui.boxes.slice(1).every(box => !box.disabled));
    ui.audio.checked = true;
    ui.change(ui.preset, false);
    assert.ok(ui.boxes.every(box => box.disabled));
});

test('automatic formats without manual resolutions keep their preset and jQuery behavior', () => {
    const ui = setup({ automatic: true });
    ui.audio.checked = true;
    assert.equal(ui.window.avResolutionsLocked(), true);
    assert.equal(ui.preset.disabled, false);
    assert.equal(ui.$.fn.is, ui.originalIs);
});
