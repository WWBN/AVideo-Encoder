const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'view/js/outputEstimate.js'), 'utf8');

class LocalFile {
    constructor(name = 'video.webm', size = 100) {
        this.name = name;
        this.size = size;
    }
}

function setup(options = {}) {
    const output = {hidden: true, textContent: '', dataset: {
        bitrates: JSON.stringify({480: 1000, 720: 2000, 1080: 4000}),
        tierRates: JSON.stringify({240: 500, 360: 800, 480: 1000, 540: 1500, 720: 2000, 1080: 4000}),
        formats: JSON.stringify({inputAutoHLS: 'HLS', inputAutoMP4: 'MP4', inputAutoWebm: 'WebM', inputAutoAudio: 'Audio', inputLow: 'Low', inputSD: 'SD', inputHD: 'HD', inputWebM: 'WebM'}),
        mp4Limit: String(options.limit || 0), sharedAudio: options.shared === false ? '0' : '1',
        hlsMp4: options.companion ? '1' : '0', saveOriginal: options.original ? '1' : '0',
        autoMp3: options.mp3 ? '1' : '0', label: 'Estimate', about: 'about', total: 'total',
        note: 'approximate', empty: 'Choose options', unavailable: 'Unavailable', loading: 'Reading'
    }};
    if (options.names !== undefined) output.dataset.formats = options.names;
    if (options.missingRates) output.dataset.bitrates = output.dataset.tierRates = '{}';
    const help = {hidden: true};
    const boxes = options.noBoxes ? [] : [480, 720, 1080].map(value => ({value: String(value), checked: true}));
    const tiles = options.legacy ? [] : ['inputAutoHLS', 'inputAutoMP4', 'inputAutoWebm', 'inputAutoAudio'].map((id, index) => ({id, checked: index === 0, hidden: !!options.hidden}));
    const controls = {outputEstimate: output, estimateResolutionHelp: help};
    const pane = {active: true};
    controls.upload = {classList: {contains: name => name === 'active' && pane.active}};
    if (options.legacy) {
        for (const id of ['inputLow', 'inputSD', 'inputHD', 'inputWebM', 'inputHLS', 'inputAudioOnly']) controls[id] = {checked: false};
    }
    const videos = [];
    const revoked = [];
    const listeners = {};
    const events = {};
    const timers = new Set();
    const document = {
        readyState: 'complete',
        getElementById(id) { return controls[id]; },
        querySelectorAll(selector) { return selector.includes('estimate-resolution') ? boxes : tiles; },
        addEventListener(name, handler) { listeners[name] = handler; },
        createElement(tag) {
            assert.equal(tag, 'video');
            const video = {
                setAttribute(key, value) { assert.equal(key, 'src'); this.mediaURL = value; },
                removeAttribute(key) { assert.equal(key, 'src'); this.removed = true; }
            };
            videos.push(video);
            return video;
        }
    };
    let nextURL = 0;
    class LocalURL {
        constructor(value) {
            this.protocol = value.slice(0, value.indexOf(':') + 1);
            this.href = value;
        }
        static createObjectURL(file) {
            assert.ok(file instanceof LocalFile);
            return options.invalidURL || 'blob:local/' + ++nextURL;
        }
        static revokeObjectURL(url) { revoked.push(url); }
    }
    const jQuery = () => ({on(names, selector, handler) { for (const name of names.split(' ')) events[name] = handler; }});
    jQuery.fn = {fileupload() {}};
    vm.runInNewContext(source, {
        document, URL: LocalURL, Blob: LocalFile, window: {URL: LocalURL, jQuery: options.noPlugin ? undefined : jQuery},
        setTimeout(fn) { timers.add(fn); return fn; }, clearTimeout(fn) { timers.delete(fn); }
    });
    function select(files = [new LocalFile()]) {
        listeners.change({target: {files, matches: selector => selector.includes('type="file"')}});
    }
    function update() {
        listeners.change({target: {matches: selector => selector.includes('automaticOptions')}});
    }
    function choose(id) {
        for (const tile of tiles) tile.checked = tile.id === id;
        update();
    }
    function metadata(index, duration, height, width = 0) {
        Object.assign(videos[index], {duration, videoHeight: height, videoWidth: width});
        videos[index].onloadedmetadata();
    }
    function expectSize(amount, unit, format) {
        const description = format ? ' (' + format + ')' : '';
        assert.equal(output.textContent, 'Estimate' + description + ': about ' + amount.toLocaleString(undefined, {maximumSignificantDigits: 3}) + ' ' + unit + ' total (approximate)');
    }
    return {output, help, boxes, tiles, controls, pane, videos, revoked, events, timers, select, update, choose, metadata, expectSize};
}

test('the uploader supplies escaped settings, translated labels and an accessible comparison', () => {
    const php = fs.readFileSync(path.join(root, 'view/index_shareVideos.php'), 'utf8');
    for (const fragment of ['id="outputEstimate"', 'aria-live="polite"', "defined('Format::ENCODING_SETTINGS')", 'htmlspecialchars(json_encode((object) $estimateBitrates)', "__('Estimated output size')", 'view/js/outputEstimate.js', 'data-mp4-limit=', 'data-shared-audio=', 'data-save-original=', 'data-hls-mp4=', 'data-auto-mp3=', '$advancedCustom->autoConvertToMp4', 'aria-describedby="estimateResolutionHelp"', "'inputAutoHLS' => __('HLS')", "'inputAutoMP4' => __('MP4')"]) {
        assert.ok(php.includes(fragment), fragment);
    }
});

test('local metadata is read once and HLS shares audio across resolutions', () => {
    const s = setup();
    assert.equal(s.output.hidden, true);
    const file = new LocalFile();
    s.select([file]);
    s.events.fileuploadadd({}, {files: [file]});
    assert.equal(s.videos.length, 1);
    assert.equal(s.videos[0].preload, 'metadata');
    assert.equal(s.videos[0].mediaURL, 'blob:local/1');
    assert.equal(s.output.textContent, 'Reading');
    s.metadata(0, 8, 720);
    assert.equal(s.output.hidden, false);
    assert.equal(s.help.hidden, false);
    s.expectSize(2.228, 'MB', 'HLS');
    assert.deepEqual(s.revoked, ['blob:local/1']);
    assert.equal(s.videos[0].removed, true);
    assert.equal(s.timers.size, 0);
    s.boxes[0].checked = false;
    s.update();
    s.expectSize(1.528, 'MB', 'HLS');
    s.boxes[0].checked = true;
    for (const [id, name] of [['inputAutoMP4', 'MP4'], ['inputAutoWebm', 'WebM']]) {
        s.choose(id);
        s.expectSize(2.356, 'MB', name);
        s.boxes[0].checked = false;
        s.update();
        s.expectSize(1.528, 'MB', name);
        s.boxes[0].checked = true;
    }
    s.boxes[1].checked = false;
    s.update();
    s.expectSize(828, 'KB', 'WebM');
    s.boxes.forEach(box => { box.checked = false; });
    s.update();
    assert.equal(s.output.textContent, 'Choose options');
    s.select([]);
    assert.equal(s.output.hidden, true);
    assert.equal(s.output.textContent, '');
    assert.equal(s.videos.length, 1);
});

test('automatic MP3 adds one audio copy for applicable video outputs', () => {
    const s = setup({mp3: true});
    s.select();
    s.metadata(0, 8, 720);
    s.expectSize(2.356, 'MB', 'HLS');
    s.choose('inputAutoMP4');
    s.expectSize(2.484, 'MB', 'MP4');
    s.choose('inputAutoAudio');
    s.expectSize(128, 'KB', 'Audio');
    const muxed = setup({mp3: true, shared: false});
    muxed.select();
    muxed.metadata(0, 8, 720);
    muxed.expectSize(2.356, 'MB', 'HLS');
});

test('the local estimate follows the From File tab without losing its selection', () => {
    const s = setup();
    s.pane.active = false;
    s.select();
    s.metadata(0, 8, 720);
    assert.equal(s.output.hidden, true);
    assert.equal(s.output.textContent, '');
    assert.ok(s.boxes.every(box => box.hidden));
    s.pane.active = true;
    s.events['shown.bs.tab']();
    s.expectSize(2.228, 'MB', 'HLS');
    s.boxes[0].checked = false;
    s.pane.active = false;
    s.events['shown.bs.tab']();
    assert.equal(s.output.hidden, true);
    s.pane.active = true;
    s.events['shown.bs.tab']();
    s.expectSize(1.528, 'MB', 'HLS');
});

test('widescreen sources use the width-equivalent tier', () => {
    const s = setup();
    s.select();
    s.metadata(0, 8, 800, 1920);
    s.expectSize(5.028, 'MB', 'HLS');
    s.boxes[2].checked = false;
    s.update();
    s.expectSize(2.228, 'MB', 'HLS');
    s.boxes[2].checked = true;
    for (const [id, name] of [['inputAutoMP4', 'MP4'], ['inputAutoWebm', 'WebM']]) {
        s.choose(id);
        s.expectSize(5.284, 'MB', name);
    }
    const capped = setup({limit: 1080});
    capped.choose('inputAutoMP4');
    capped.select();
    capped.metadata(0, 8, 800, 1920);
    capped.expectSize(2.928, 'MB', 'MP4');
});

test('the optional HLS MP4 is independent of comparison boxes and the standalone limit', () => {
    const s = setup({companion: true, limit: 480});
    s.select();
    s.metadata(0, 8, 720, 1280);
    s.expectSize(3.756, 'MB', 'HLS');
    s.boxes[1].checked = false;
    s.update();
    s.expectSize(2.356, 'MB', 'HLS');
    s.choose('inputAutoMP4');
    s.expectSize(828, 'KB', 'MP4');
    const muxed = setup({shared: false, companion: true});
    muxed.select();
    muxed.metadata(0, 8, 800, 1920);
    muxed.expectSize(3.534, 'MB', 'HLS');
});

test('hidden preselected formats permit comparisons and disabled formats do not count', () => {
    const s = setup({hidden: true});
    s.tiles.splice(0, 1);
    s.tiles.splice(1);
    s.tiles[0].checked = true;
    s.select();
    s.metadata(0, 8, 720);
    s.expectSize(2.356, 'MB', 'MP4');
    s.boxes[0].checked = false;
    s.update();
    s.expectSize(1.528, 'MB', 'MP4');
    s.tiles[0].disabled = true;
    s.update();
    assert.equal(s.output.textContent, 'Choose options');
});

test('translated text stays literal and only local Blob URLs reach the player', () => {
    for (const names of ['{', JSON.stringify({inputAutoHLS: 'Flux <local> & audio'})]) {
        const s = setup({names, noPlugin: true});
        s.select([new LocalFile('<video>')]);
        s.metadata(0, 8, 480);
        s.expectSize(828, 'KB', names === '{' ? '' : 'Flux <local> & audio');
        s.select();
        s.metadata(1, 8, 480);
        s.expectSize(828, 'KB', names === '{' ? '' : 'Flux <local> & audio');
    }
    const invalid = setup({invalidURL: 'data:text/plain,invalid'});
    invalid.select();
    assert.equal(invalid.videos[0].mediaURL, undefined);
    assert.equal(invalid.output.textContent, 'Unavailable');
    assert.equal(invalid.revoked.length, 1);
    const fake = setup();
    fake.select([{size: 10, name: 'text'}]);
    assert.equal(fake.videos.length, 0);
    assert.equal(fake.output.textContent, 'Unavailable');
});

test('small sources fall back by format and original tiers are counted once', () => {
    const s = setup({original: true});
    s.select();
    s.metadata(0, 8, 352);
    s.expectSize(828, 'KB', 'HLS');
    s.choose('inputAutoMP4');
    s.expectSize(688, 'KB', 'MP4');
    s.select([]);
    s.select();
    s.metadata(1, 8, 1080);
    s.boxes[2].checked = false;
    for (const [id, name] of [['inputAutoMP4', 'MP4'], ['inputAutoWebm', 'WebM']]) {
        s.choose(id);
        s.expectSize(5.284, 'MB', name);
        s.boxes[2].checked = true;
        s.update();
        s.expectSize(5.284, 'MB', name);
        s.boxes[2].checked = false;
    }
    s.select([]);
    s.select();
    s.metadata(2, 8, 730);
    s.expectSize(2.356, 'MB', 'WebM');
});

test('single-resolution MP4 respects its ceiling and hides comparison controls', () => {
    const s = setup({limit: 720});
    s.select();
    s.metadata(0, 8, 1080);
    s.boxes[1].checked = s.boxes[2].checked = false;
    s.choose('inputAutoMP4');
    s.expectSize(1.528, 'MB', 'MP4');
    assert.ok(s.boxes.every(box => box.hidden && box.disabled));
    assert.equal(s.help.hidden, true);
    s.choose('inputAutoHLS');
    s.expectSize(828, 'KB', 'HLS');
    assert.ok(s.boxes.every(box => !box.hidden && !box.disabled));
    s.boxes[0].checked = false;
    s.choose('inputAutoMP4');
    s.expectSize(1.528, 'MB', 'MP4');
    s.select([]);
    s.select();
    s.metadata(1, 8, 360);
    s.expectSize(688, 'KB', 'MP4');
});

test('muxed HLS includes one source rendition and lower resolutions', () => {
    const s = setup({shared: false});
    s.select();
    s.metadata(0, 8, 720);
    s.expectSize(2.356, 'MB', 'HLS');
    s.boxes[1].checked = false;
    s.update();
    s.expectSize(2.356, 'MB', 'HLS');
    s.select([]);
    s.select();
    s.metadata(1, 8, 600);
    s.expectSize(2.006, 'MB', 'HLS');
});

test('legacy options include optional WebM copies and audio-only overrides', () => {
    const s = setup({legacy: true});
    s.controls.inputLow.checked = true;
    s.select();
    s.metadata(0, 8, 1080);
    s.expectSize(688, 'KB', 'Low');
    s.controls.inputHD.checked = true;
    s.update();
    s.expectSize(2.216, 'MB', 'Low, HD');
    s.controls.inputWebM.checked = true;
    s.update();
    s.expectSize(4.432, 'MB', 'Low, HD, WebM');
    s.controls.inputAudioOnly.checked = true;
    s.update();
    s.expectSize(128, 'KB', 'Audio');
});

test('audio needs duration while missing video information gives a fallback message', () => {
    const s = setup();
    s.select();
    s.metadata(0, 8, 0);
    assert.equal(s.output.textContent, 'Unavailable');
    s.boxes.forEach(box => { box.checked = false; });
    s.choose('inputAutoAudio');
    s.expectSize(128, 'KB', 'Audio');
    assert.equal(s.help.hidden, true);
    s.choose('inputAutoHLS');
    assert.equal(s.output.textContent, 'Choose options');
    const missing = setup({noBoxes: true, missingRates: true});
    missing.select();
    missing.metadata(0, 8, 720);
    assert.equal(missing.output.textContent, 'Unavailable');
});

test('drop events accumulate files and cancellation releases pending URLs', () => {
    const s = setup();
    const a = new LocalFile('a');
    const b = new LocalFile('b');
    s.events.fileuploadadd({}, {files: [a]});
    s.events.fileuploadadd({}, {files: [b]});
    s.metadata(1, 8, 480);
    assert.equal(s.output.textContent, 'Reading');
    s.metadata(0, 8, 480);
    s.expectSize(1.656, 'MB', 'HLS');
    s.events.fileuploadfail({type: 'fileuploadfail'}, {textStatus: 'abort', files: [b]});
    s.expectSize(828, 'KB', 'HLS');
    s.events.fileuploaddone({type: 'fileuploaddone'}, {files: [a]});
    assert.equal(s.output.hidden, true);
    s.select([a]);
    s.select([]);
    assert.equal(s.timers.size, 0);
    assert.equal(s.revoked.length, 3);
    assert.equal(s.videos[2].onloadedmetadata, null);
});

test('invalid metadata, empty files and stalled reads never produce invented totals', () => {
    const s = setup();
    s.select();
    s.metadata(0, Infinity, 720);
    assert.equal(s.output.textContent, 'Unavailable');
    s.select([]);
    s.select([new LocalFile('empty', 0)]);
    assert.equal(s.output.textContent, 'Unavailable');
    s.select([]);
    s.select();
    Array.from(s.timers)[0]();
    assert.equal(s.output.textContent, 'Unavailable');
    assert.deepEqual(s.revoked, ['blob:local/1', 'blob:local/2']);
    s.choose('');
    assert.equal(s.output.textContent, 'Choose options');
});
