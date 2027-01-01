const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'index_formats.php'), 'utf8');
const ids = ['inputAutoHLS', 'inputAutoMP4', 'inputAutoWebm', 'inputAutoAudio'];

function getScript() {
    const start = source.indexOf('<script>');
    const end = source.indexOf('</script>', start);
    assert.ok(start >= 0 && end > start, 'The format hint needs an inline update script');
    return source.slice(start + '<script>'.length, end);
}

function mount(initial) {
    let selected = initial;
    const attributes = {
        'data-hint-inputautohls': 'Adaptive playback',
        'data-hint-inputautomp4': 'Compatible playback',
        'data-hint-inputautowebm': 'WebM <video> & resolutions',
        'data-hint-inputautoaudio': 'Audio only',
        'data-hint-default': 'Choose a format',
        'data-warn-webm': 'Slow encoding'
    };
    const hint = {
        children: [],
        getAttribute(name) { return attributes[name.toLowerCase()] || null; },
        set textContent(value) { this.text = value; this.children = []; },
        appendChild(child) { this.children.push(child); }
    };
    const tiles = {
        querySelector(selector) {
            assert.equal(selector, 'input[name="format"]:checked');
            return selected ? { id: selected } : null;
        },
        addEventListener(type, callback) { assert.equal(type, 'change'); this.change = callback; }
    };
    const document = {
        getElementById(id) { return { automaticOptions: tiles, formatHint: hint }[id]; },
        createElement(tag) { return { tag }; },
        addEventListener(type, callback) { assert.equal(type, 'change'); this.change = callback; }
    };
    const pending = [];
    vm.runInNewContext(getScript(), {
        document,
        setTimeout(callback, delay) { assert.equal(delay, 0); pending.push(callback); }
    });
    return {
        hint, pending,
        choose(id) { selected = id; tiles.change({ target: { id } }); },
        preset(id) {
            document.change({ target: { id: 'qualityPreset' } });
            selected = id;
        }
    };
}

test('each format radio describes itself through the live hint', () => {
    for (const id of ids) {
        const start = source.indexOf('id="' + id + '"');
        assert.ok(start >= 0);
        const line = source.slice(start, source.indexOf('\n', start));
        assert.ok(line.includes('aria-describedby="formatHint"'), id);
        assert.ok(source.includes("'" + id + "' => __("), id);
    }
    assert.ok(source.includes('id="formatHint" class="format-hint text-muted" aria-live="polite"'));
    assert.ok(source.includes('#automaticOptions, #formatHint{display: none;}'));
});

test('initial selection, changes and missing selections update the hint safely', () => {
    const { hint, choose } = mount('inputAutoHLS');
    assert.equal(hint.text, 'Adaptive playback');
    assert.equal(hint.children.length, 0);
    choose('inputAutoMP4');
    assert.equal(hint.text, 'Compatible playback');
    choose('inputAutoWebm');
    assert.equal(hint.text, 'WebM <video> & resolutions');
    assert.equal(hint.children.length, 1);
    assert.equal(hint.children[0].tag, 'strong');
    assert.equal(hint.children[0].className, 'format-hint-warn');
    assert.equal(hint.children[0].textContent, 'Slow encoding');
    choose('inputAutoWebm');
    assert.equal(hint.children.length, 1);
    choose('inputAutoAudio');
    assert.equal(hint.text, 'Audio only');
    assert.equal(hint.children.length, 0);
    choose(null);
    assert.equal(hint.text, 'Choose a format');
    choose('unknown');
    assert.equal(hint.text, 'Choose a format');
    assert.equal(mount(null).hint.text, 'Choose a format');
});

test('preset updates read the final radio state after the change event', () => {
    const { hint, preset, pending } = mount('inputAutoWebm');
    assert.equal(hint.children.length, 1);
    preset('inputAutoMP4');
    assert.equal(pending.length, 1);
    pending.shift()();
    assert.equal(hint.text, 'Compatible playback');
    assert.equal(hint.children.length, 0);
});

test('missing format controls do not interrupt the page', () => {
    assert.doesNotThrow(() => vm.runInNewContext(getScript(), {
        document: { getElementById() { return null; } }
    }));
});
