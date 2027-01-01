const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const script = fs.readFileSync(path.join(root, 'view/js/qualityPresets.js'), 'utf8');
const markup = fs.readFileSync(path.join(root, 'view/streamerResources/resolutions.php'), 'utf8');

function setup({ automatic = false, missing = [], disabled = [], hidden = [], checked, readyState = 'complete', hideTiles = false } = {}) {
    const elements = {};
    const changes = [];
    const ids = automatic ? ['inputAutoHLS', 'inputAutoMP4', 'inputAutoWebm', 'inputAutoAudio'] : ['inputHLS', 'inputLow', 'inputSD', 'inputHD', 'inputAudioOnly'];
    checked = checked || [ids[0]];
    for (const id of ids) {
        if (missing.includes(id)) continue;
        const wrapper = { display: hidden.includes(id) ? 'none' : 'inline' };
        elements[id] = {
            id, checked: checked.includes(id),
            matches: selector => selector === ':disabled' && disabled.includes(id),
            closest: selector => selector === (automatic ? '.input-container' : 'label') ? wrapper : null,
            addEventListener(type, listener) { this[type] = listener; },
            dispatchEvent(event) {
                assert.equal(event.type, 'change');
                assert.equal(event.bubbles, true);
                changes.push(id);
                this.change(event);
            }
        };
    }
    const tiles = elements.automaticOptions = {
        display: hideTiles ? 'none' : 'flex',
        contains: box => ids.includes(box.id),
        before(node) { this.previous = node; }
    };
    const first = markup.indexOf('<select id="qualityPreset"');
    const start = automatic ? first : markup.indexOf('<select id="qualityPreset"', first + 1);
    assert.ok(start >= 0, 'Both uploader modes render a selector');
    const block = markup.slice(start, markup.indexOf('</select>', start));
    assert.equal(block.includes('data-automatic="1"'), automatic);
    const options = [];
    for (const line of block.split('<option value="').slice(1)) {
        const value = line.slice(0, line.indexOf('"'));
        const marker = 'data-targets="';
        const at = line.indexOf(marker);
        const targets = at < 0 ? '' : line.slice(at + marker.length, line.indexOf('"', at + marker.length));
        assert.ok(line.includes('data-description='));
        options.push({ value, dataset: { targets, description: value + ' description' },
            remove() { options.splice(options.indexOf(this), 1); } });
    }
    const select = elements.qualityPreset = {
        options, dataset: automatic ? { automatic: '1' } : {}, parentElement: { hidden: automatic }, value: 'custom',
        get selectedOptions() { return options.filter(option => option.value === this.value); },
        addEventListener(type, listener) { this[type] = listener; }
    };
    const description = elements.qualityPresetDesc = {};
    const document = {
        readyState,
        getElementById: id => elements[id] || null,
        addEventListener(type, listener) { assert.equal(type, 'DOMContentLoaded'); listener(); }
    };
    class Event {
        constructor(type, init) { this.type = type; this.bubbles = init.bubbles; this.isTrusted = false; }
    }
    vm.runInNewContext(script, { document, Event, getComputedStyle: element => element });
    return {
        select, description, changes, elements, tiles,
        choose(value) {
            select.value = value;
            select.change();
        },
        state: () => ids.filter(id => elements[id] && elements[id].checked),
        values: () => options.map(option => option.value)
    };
}

test('automatic presets appear before the actual tiles and preserve the initial choice', () => {
    const ui = setup({ automatic: true, checked: ['inputAutoMP4'], readyState: 'loading' });
    assert.equal(ui.tiles.previous, ui.select.parentElement);
    assert.equal(ui.select.parentElement.hidden, false);
    assert.equal(ui.select.value, 'mp4');
    assert.deepEqual(ui.changes, []);
    ui.choose('recommended');
    assert.deepEqual(ui.state(), ['inputAutoHLS']);
    assert.deepEqual(ui.changes, ['inputAutoHLS']);
    ui.choose('webm');
    assert.deepEqual(ui.state(), ['inputAutoWebm']);
    ui.choose('audio');
    assert.deepEqual(ui.state(), ['inputAutoAudio']);
    assert.equal(ui.description.textContent, 'audio description');
    ui.elements.inputAutoAudio.checked = false;
    ui.elements.inputAutoMP4.checked = true;
    ui.elements.inputAutoMP4.change({ isTrusted: true });
    assert.equal(ui.select.value, 'custom');
});

test('automatic mode respects unavailable formats and a hidden tile group', () => {
    const ui = setup({ automatic: true, missing: ['inputAutoHLS'], hidden: ['inputAutoWebm'], disabled: ['inputAutoAudio'], checked: ['inputAutoMP4'] });
    assert.deepEqual(ui.values(), ['custom', 'mp4']);
    assert.equal(ui.select.value, 'mp4');
    const hidden = setup({ automatic: true, hideTiles: true });
    assert.equal(hidden.select.parentElement.hidden, true);
    assert.equal(hidden.tiles.previous, undefined);
});

test('manual presets set the exact checkbox combination and describe it', () => {
    const ui = setup();
    assert.equal(ui.select.parentElement.hidden, false);
    assert.equal(ui.select.value, 'recommended');
    ui.choose('smaller');
    assert.deepEqual(ui.state(), ['inputLow', 'inputSD']);
    assert.equal(ui.description.textContent, 'smaller description');
    ui.choose('best');
    assert.deepEqual(ui.state(), ['inputHD']);
    ui.choose('recommended');
    assert.deepEqual(ui.state(), ['inputHLS']);
});

test('manual change switches to Custom without modifying the choices', () => {
    const ui = setup({ checked: ['inputHD'] });
    assert.equal(ui.select.value, 'best');
    ui.elements.inputSD.checked = true;
    ui.elements.inputSD.change({ isTrusted: true });
    assert.equal(ui.select.value, 'custom');
    assert.deepEqual(ui.state(), ['inputSD', 'inputHD']);
});

test('unavailable resolutions are omitted and the selector hides when none fit', () => {
    const ui = setup({ missing: ['inputHLS'], hidden: ['inputHD'], disabled: ['inputLow'], checked: ['inputSD'] });
    assert.deepEqual(ui.values(), ['custom', 'smaller']);
    const none = setup({ missing: ['inputHLS', 'inputLow', 'inputSD', 'inputHD'], checked: [] });
    assert.equal(none.select.parentElement.hidden, true);
});

test('missing selector is harmless', () => {
    const document = { getElementById: () => null };
    assert.doesNotThrow(() => vm.runInNewContext(script, { document }));
});
