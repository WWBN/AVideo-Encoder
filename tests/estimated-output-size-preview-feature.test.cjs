const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'view/js/outputEstimate.js'), 'utf8');

function setup(options = {}) {
    const output = {hidden: true, textContent: '', dataset: {
        bitrates: JSON.stringify({480: 1000, 720: 2000, 1080: 4000}),
        tierRates: JSON.stringify({240: 500, 360: 800, 480: 1000, 540: 1500, 720: 2000, 1080: 4000}),
        formats: JSON.stringify({inputAutoHLS: 'HLS', inputAutoMP4: 'MP4', inputAutoWebm: 'WebM', inputAutoAudio: 'Audio', inputLow: 'Low', inputSD: 'SD', inputHD: 'HD', inputWebM: 'WebM'}),
        mp4Limit: String(options.limit || 0), sharedAudio: options.shared === false ? '0' : '1',
        hlsMp4: options.companion ? '1' : '0', saveOriginal: options.original ? '1' : '0',
        autoMp3: options.mp3 ? '1' : '0',
        label: 'Estimate', about: 'about', total: 'total', note: 'approximate',
        empty: 'Choose options', unavailable: 'Unavailable', loading: 'Reading'
    }};
    if (options.names !== undefined) output.dataset.formats = options.names;
    const help = {hidden: true};
    const boxes = [480, 720, 1080].map(value => ({value: String(value), checked: true}));
    const tiles = options.legacy ? [] : ['inputAutoHLS', 'inputAutoMP4', 'inputAutoWebm', 'inputAutoAudio'].map((id, index) => ({id, checked: index === 0, hidden: !!options.hidden}));
    const controls = {outputEstimate: output, estimateResolutionHelp: help};
    const pane = {active: true};
    if (options.tabs) {
        controls.upload = {classList: {contains: name => name === 'active' && pane.active}};
    }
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
            const video = {removeAttribute() {}};
            videos.push(video);
            return video;
        }
    };
    const URL = {createObjectURL(file) { return 'blob:' + file.name; }, revokeObjectURL(url) { revoked.push(url); }};
    const jQuery = () => ({on(names, selector, handler) { for (const name of names.split(' ')) events[name] = handler; }});
    jQuery.fn = {fileupload() {}};
    vm.runInNewContext(source, {
        document, URL, window: {URL, jQuery: options.noPlugin ? undefined : jQuery},
        setTimeout(fn) { timers.add(fn); return fn; }, clearTimeout(fn) { timers.delete(fn); }
    });
    function select(files) {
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

test('the uploader supplies translated labels, settings and live status text', () => {
    const php = fs.readFileSync(path.join(root, 'view/index_shareVideos.php'), 'utf8');
    for (const fragment of ['id="outputEstimate"', 'aria-live="polite"', 'Format::ENCODING_SETTINGS[$height]', 'htmlspecialchars(json_encode((object) $estimateBitrates)', "__('Estimated output size')", '/js/outputEstimate.js', 'data-mp4-limit=', 'data-shared-audio=', 'data-save-original=', 'data-hls-mp4=', 'data-auto-mp3=', '$advancedCustom->autoConvertToMp4', 'aria-describedby="estimateResolutionHelp"', 'data-formats="<?php echo htmlspecialchars(json_encode([', "'inputAutoHLS' => __('HLS')", "'inputAutoMP4' => __('MP4')"]) {
        assert.ok(php.includes(fragment), fragment);
    }
});

test('automatic MP3 adds one audio file per applicable video and none for muxed HLS or audio-only', () => {
    const s = setup({mp3: true});
    s.select([{name: 'a.mp4', size: 100}]);
    s.metadata(0, 8, 720);
    s.expectSize(2.356, 'MB', 'HLS');
    s.choose('inputAutoMP4');
    s.expectSize(2.484, 'MB', 'MP4');
    s.choose('inputAutoAudio');
    s.expectSize(128, 'KB', 'Audio');
    const muxed = setup({mp3: true, shared: false});
    muxed.select([{name: 'b.mp4', size: 100}]);
    muxed.metadata(0, 8, 720);
    muxed.expectSize(2.356, 'MB', 'HLS');
    const off = setup();
    off.select([{name: 'c.mp4', size: 100}]);
    off.metadata(0, 8, 720);
    off.expectSize(2.228, 'MB', 'HLS');
});

test('the estimate is shown only while the From File pane is active', () => {
    const s = setup({tabs: true});
    s.pane.active = false;
    s.select([{name: 'a.mp4', size: 100}]);
    s.metadata(0, 8, 720);
    assert.equal(s.output.hidden, true);
    assert.equal(s.output.textContent, '');
    assert.ok(s.boxes.every(box => box.hidden));
    s.pane.active = true;
    s.update();
    assert.equal(s.output.hidden, false);
    s.expectSize(2.228, 'MB', 'HLS');
    s.pane.active = false;
    s.update();
    assert.equal(s.output.hidden, true);
    assert.equal(s.output.textContent, '');
    s.pane.active = true;
    s.update();
    s.expectSize(2.228, 'MB', 'HLS');
});

test('widescreen video uses the width-equivalent tier for multitrack HLS and dynamic video', () => {
    const s = setup();
    s.select([{name: 'wide.webm', size: 100}]);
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
    capped.select([{name: 'wide', size: 100}]);
    capped.metadata(0, 8, 800, 1920);
    capped.expectSize(2.928, 'MB', 'MP4');
});

test('the optional HLS MP4 is counted once independently of comparison boxes and the standalone MP4 limit', () => {
    const s = setup({companion: true, limit: 480});
    s.select([{name: 'video', size: 100}]);
    s.metadata(0, 8, 720, 1280);
    s.expectSize(3.756, 'MB', 'HLS');
    s.boxes[1].checked = false;
    s.update();
    s.expectSize(2.356, 'MB', 'HLS');
    s.choose('inputAutoMP4');
    s.expectSize(828, 'KB', 'MP4');
    const muxed = setup({shared: false, companion: true});
    muxed.select([{name: 'wide', size: 100}]);
    muxed.metadata(0, 8, 800, 1920);
    muxed.expectSize(3.534, 'MB', 'HLS');
});

test('a hidden preselected format identifies the output and permits comparisons', () => {
    const s = setup({hidden: true});
    s.tiles.splice(0, 1);
    s.tiles.splice(1);
    s.tiles[0].checked = true;
    s.select([{name: 'fixed.webm', size: 99}]);
    s.metadata(0, 8, 720);
    s.expectSize(2.356, 'MB', 'MP4');
    s.boxes[0].checked = false;
    s.update();
    s.expectSize(1.528, 'MB', 'MP4');
    s.boxes[0].checked = true;
    s.update();
    s.expectSize(2.356, 'MB', 'MP4');
});

test('HLS shares audio while dynamic MP4 and WebM count each eligible output', () => {
    const s = setup();
    assert.equal(s.output.hidden, true);
    const file = {name: 'one.mp4', size: 10000};
    s.select([file]);
    s.events.fileuploadadd({}, {files: [file]});
    assert.equal(s.videos.length, 1);
    assert.equal(s.videos[0].preload, 'metadata');
    assert.equal(s.output.textContent, 'Reading');
    s.metadata(0, 8, 720);
    assert.equal(s.output.hidden, false);
    assert.equal(s.help.hidden, false);
    s.expectSize(2.228, 'MB', 'HLS');
    assert.deepEqual(s.revoked, ['blob:one.mp4']);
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

test('missing and disabled formats give guidance', () => {
    const s = setup();
    s.tiles[0].disabled = true;
    s.select([{name: 'source', size: 100}]);
    s.metadata(0, 8, 720);
    assert.equal(s.output.textContent, 'Choose options');
    s.choose('inputAutoMP4');
    s.expectSize(2.356, 'MB', 'MP4');
    s.choose('');
    assert.equal(s.output.textContent, 'Choose options');
});

test('translated names remain plain text and missing plugin allows replacement', () => {
    for (const names of ['{', JSON.stringify({inputAutoHLS: 'Flux <local>'})]) {
        const s = setup({names, noPlugin: true});
        s.select([{name: 'video', size: 22}]);
        s.metadata(0, 8, 480);
        s.expectSize(828, 'KB', names === '{' ? '' : 'Flux <local>');
        s.select([{name: 'next', size: 23}]);
        s.metadata(1, 8, 480);
        s.expectSize(828, 'KB', names === '{' ? '' : 'Flux <local>');
    }
});

test('small sources use format-specific fallback tiers', () => {
    const s = setup();
    s.select([{name: 'small', size: 100}]);
    s.metadata(0, 8, 352);
    s.expectSize(828, 'KB', 'HLS');
    s.choose('inputAutoMP4');
    s.expectSize(688, 'KB', 'MP4');
    s.choose('inputAutoWebm');
    s.expectSize(688, 'KB', 'WebM');
});

test('saving the original adds a distinct source file only once', () => {
    const s = setup({original: true});
    s.select([{name: 'source', size: 100}]);
    s.metadata(0, 8, 1080);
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
    s.select([{name: 'near', size: 100}]);
    s.metadata(1, 8, 730);
    s.expectSize(2.356, 'MB', 'WebM');
});

test('single-resolution MP4 uses its configured ceiling independently of comparison boxes', () => {
    const s = setup({limit: 720});
    s.select([{name: 'big', size: 100}]);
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
    s.select([{name: 'small', size: 100}]);
    s.metadata(1, 8, 360);
    s.expectSize(688, 'KB', 'MP4');
});

test('muxed HLS includes lower tiers and exactly one source-height rendition', () => {
    const s = setup({shared: false});
    s.select([{name: 'muxed', size: 100}]);
    s.metadata(0, 8, 720);
    s.expectSize(2.356, 'MB', 'HLS');
    s.boxes[1].checked = false;
    s.update();
    s.expectSize(2.356, 'MB', 'HLS');
    s.select([]);
    s.select([{name: 'other', size: 100}]);
    s.metadata(1, 8, 600);
    s.expectSize(2.006, 'MB', 'HLS');
});

test('legacy qualities count optional WebM copies', () => {
    const s = setup({legacy: true});
    s.controls.inputLow.checked = true;
    s.select([{name: 'legacy', size: 100}]);
    s.metadata(0, 8, 1080);
    s.expectSize(688, 'KB', 'Low');
    s.boxes.forEach(box => { box.checked = false; });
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

test('audio requires duration but no video tier or comparison resolution', () => {
    const s = setup();
    s.select([{name: 'song.mp3', size: 100}]);
    s.metadata(0, 8, 0);
    assert.equal(s.output.textContent, 'Unavailable');
    s.choose('inputAutoMP4');
    assert.equal(s.output.textContent, 'Unavailable');
    s.boxes.forEach(box => { box.checked = false; });
    s.choose('inputAutoAudio');
    s.expectSize(128, 'KB', 'Audio');
    assert.equal(s.help.hidden, true);
    s.choose('inputAutoHLS');
    assert.equal(s.output.textContent, 'Choose options');
});

test('drop events accumulate files and cancellation releases pending URLs', () => {
    const s = setup();
    const a = {name: 'a', size: 1};
    const b = {name: 'b', size: 2};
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
    s.select([{name: 'broken', size: 99}]);
    s.metadata(0, Infinity, 720);
    assert.equal(s.output.textContent, 'Unavailable');
    s.select([]);
    s.select([{name: 'empty', size: 0}]);
    assert.equal(s.output.textContent, 'Unavailable');
    s.select([]);
    s.select([{name: 'stalled', size: 99}]);
    Array.from(s.timers)[0]();
    assert.equal(s.output.textContent, 'Unavailable');
    assert.deepEqual(s.revoked, ['blob:broken', 'blob:stalled']);
    s.choose('');
    assert.equal(s.output.textContent, 'Choose options');
});
