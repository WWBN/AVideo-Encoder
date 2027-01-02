const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', name), 'utf8');
const script = read('js/sourceInfo.js');
const markup = read('streamerResources/resolutions.php');

function fixture(withPanel = true) {
    const info = {textContent: '', dataset: {source: 'Source', duration: 'Duration', larger: 'Larger than the source', error: 'Unreadable'}};
    const handlers = {};
    const native = {};
    const upload = {addEventListener(name, fn) { native[name] = fn; }};
    const videos = [];
    const revoked = [];
    const boxes = [];
    const estimates = [];
    function box(value, sourceHeight, group = boxes) {
        const classes = new Set();
        const attrs = new Map([['aria-describedby', 'other']]);
        const label = {
            classList: {add: name => classes.add(name), remove: name => classes.delete(name)},
            classes, hint: null,
            querySelector() { return this.hint; },
            appendChild(hint) { this.hint = hint; hint.remove = () => { this.hint = null; }; },
            removeAttribute(key) { delete this[key]; }
        };
        const input = {label, value, checked: true, disabled: false, hidden: false, dataset: {sourceHeight}, closest: () => label,
            getAttribute: key => attrs.get(key), setAttribute: (key, val) => attrs.set(key, val), removeAttribute: key => attrs.delete(key)};
        group.push(input);
        return input;
    }
    for (const id of ['inputLow', 'inputSD', 'inputHD', 'inputHLS']) {
        const start = markup.indexOf('id="' + id + '"');
        assert.ok(start >= 0);
        const tag = markup.slice(start, markup.indexOf('>', start));
        const match = tag.match(/data-source-height="(\d+)"/);
        box('on', match && match[1]);
    }
    const panel = {querySelectorAll: () => boxes.filter(b => b.dataset.sourceHeight)};
    const footer = {querySelectorAll: () => estimates};
    const document = {
        readyState: 'complete',
        getElementById: id => ({sourceInfo: info, upload, resolutionPanel: withPanel ? panel : null})[id],
        querySelector: selector => selector === '.availableResolutionsLabels' ? footer : null,
        createElement(tag) {
            const element = {removeAttribute(key) { delete this[key]; }, setAttribute(key, value) { this[key] = value; }};
            if (tag === 'video') videos.push(element);
            return element;
        }
    };
    const URL = {createObjectURL: file => 'blob:' + file.name, revokeObjectURL: url => revoked.push(url)};
    const jQuery = () => ({on(names, selector, fn) {
        assert.equal(selector, '#upload');
        for (const name of names.split(' ')) handlers[name] = fn;
    }});
    class MutationObserver {
        constructor(fn) { this.fn = fn; }
        observe(group, options) {
            if (group === footer) {
                assert.ok(options.attributeFilter.includes('hidden'));
                handlers.footer = this.fn;
            } else handlers.panel = this.fn;
        }
    }
    const window = {URL, jQuery, MutationObserver, addEventListener() {}};
    vm.runInNewContext(script, {document, window, URL, MutationObserver, setTimeout: () => 1, clearTimeout() {}});
    const add = file => handlers.fileuploadadd({}, {files: [file]});
    function load(width, height, duration) {
        const video = videos.at(-1);
        Object.assign(video, {videoWidth: width, videoHeight: height, duration});
        video.onloadedmetadata();
    }
    return {info, handlers, native, videos, revoked, boxes, estimates, box, add, load};
}

test('720p is the legacy HD height and only taller options receive warnings', () => {
    const f = fixture();
    const file = {name: 'clip', type: 'video/webm'};
    f.native.change({target: {matches: () => true, files: [file]}});
    f.add(file);
    assert.equal(f.videos.length, 1);
    assert.equal(f.videos[0].preload, 'metadata');
    assert.equal(f.videos[0].muted, true);
    f.load(1280, 720, 65.8);
    assert.equal(f.info.textContent, 'Source: 1280x720 · Duration 1:05');
    assert.deepEqual(f.revoked, ['blob:clip']);
    assert.deepEqual(f.boxes.map(b => b.dataset.sourceHeight), ['360', '480', '720', null]);
    assert.ok(f.boxes.every(b => !b.label.hint));
    const taller = f.box('on', '1080');
    f.handlers.panel();
    f.handlers.panel();
    assert.equal(taller.label.hint.textContent, f.info.dataset.larger);
    assert.equal(taller.label.hint['aria-hidden'], 'true');
    assert.equal(taller.label.title, f.info.dataset.larger);
    assert.ok(taller.label.classes.has('source-smaller'));
    assert.equal(taller.getAttribute('aria-describedby'), 'other ' + taller.label.hint.id);
    assert.ok(f.boxes.every(b => b.checked && !b.disabled));
    f.add({type: 'text/plain'});
    assert.equal(f.info.textContent, '');
    assert.ok(f.boxes.every(b => !b.label.hint && b.getAttribute('aria-describedby') === 'other'));
    assert.equal(taller.label.title, undefined);
});

test('automatic estimate choices follow visibility without changing the estimate selection', () => {
    const f = fixture(false);
    const equal = f.box('720', null, f.estimates);
    const larger = f.box('1080', null, f.estimates);
    larger.hidden = true;
    larger.disabled = true;
    larger.checked = false;
    f.add({name: 'clip', type: 'video/webm'});
    f.load(1280, 720, 65);
    assert.equal(larger.label.hint, null);
    larger.hidden = false;
    larger.disabled = false;
    f.handlers.footer();
    assert.equal(equal.label.hint, null);
    assert.equal(larger.label.hint.textContent, f.info.dataset.larger);
    assert.equal(larger.checked, false);
    assert.equal(larger.disabled, false);
    assert.equal(larger.getAttribute('aria-describedby'), 'other ' + larger.label.hint.id);
    larger.hidden = true;
    f.handlers.footer();
    assert.equal(larger.label.hint, null);
    assert.equal(larger.getAttribute('aria-describedby'), 'other');
    larger.hidden = false;
    f.handlers.footer();
    assert.ok(larger.label.hint);
    f.native.reset();
    assert.equal(larger.label.hint, null);
});

test('stale metadata and earlier completions cannot replace the current file', () => {
    const f = fixture();
    const first = {name: 'first', type: 'video/mp4'};
    const next = {name: 'next', type: 'video/mp4'};
    f.add(first);
    const stale = f.videos[0].onloadedmetadata;
    f.add(next);
    stale();
    assert.equal(f.info.textContent, '');
    f.load(640, 360, 3662);
    f.handlers.fileuploaddone({}, {files: [first]});
    assert.equal(f.info.textContent, 'Source: 640x360 · Duration 1:01:02');
    assert.deepEqual(f.boxes.map(b => !!b.label.hint), [false, true, true, false]);
    f.handlers.fileuploadfail({}, {files: [next]});
    assert.equal(f.info.textContent, '');
    assert.ok(f.boxes.every(b => !b.label.hint));
    assert.deepEqual(f.revoked, ['blob:first', 'blob:next']);
});

test('audio, unreadable files and reset work without the manual panel', () => {
    const f = fixture(false);
    f.add({name: 'audio', type: 'audio/ogg'});
    f.load(0, 0, 9);
    assert.equal(f.info.textContent, 'Duration 0:09');
    f.add({name: 'broken', type: 'video/mp4'});
    f.videos.at(-1).onerror();
    assert.equal(f.info.textContent, 'Unreadable');
    f.add({name: 'pending', type: 'video/webm'});
    f.native.reset();
    assert.equal(f.info.textContent, '');
    assert.deepEqual(f.revoked, ['blob:audio', 'blob:broken', 'blob:pending']);
});
