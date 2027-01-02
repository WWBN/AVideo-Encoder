const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'streamerResources', 'resolutions.php'), 'utf8');

function setup(average = '720', automatic = false, loading = false) {
    const start = source.indexOf('(function initUploadTiming()');
    assert.ok(start >= 0, 'Timing can initialize after the document has loaded');
    const end = source.indexOf('</script>', start);
    assert.ok(end > start);
    const events = {};
    const videos = [];
    const revoked = [];
    const reference = {
        hidden: true, textContent: '',
        dataset: { average, message: 'Video %1$s. All qualities %2$s including queue time.', seconds: '%s sec', minutes: '%s min', hours: '%s hr' }
    };
    const audio = { checked: false, addEventListener(name, fn) { events.audio = fn; } };
    const autoAudio = { checked: false };
    const formats = { addEventListener(name, fn) { events.format = fn; } };
    const hint = { after(node) { assert.equal(node, reference); reference.placement = 'formats'; } };
    const panel = { appendChild(node) { assert.equal(node, reference); reference.placement = 'panel'; } };
    const preset = { addEventListener(name, fn) { events.preset = fn; } };
    let active = true;
    const upload = {
        classList: { contains(name) { return name === 'active' && active; } },
        addEventListener(name, fn) { events[name] = fn; }
    };
    const document = {
        readyState: loading ? 'loading' : 'complete',
        addEventListener(name, fn) { events[name] = fn; },
        querySelector(selector) {
            assert.equal(selector, '#resolutionPanel .panel-body');
            return automatic ? null : panel;
        },
        getElementById(id) {
            return { uploadTimingReference: reference, upload, inputAudioOnly: automatic ? null : audio,
                automaticOptions: automatic ? formats : null, inputAutoAudio: automatic ? autoAudio : null,
                formatHint: hint, qualityPreset: preset }[id];
        },
        createElement(tag) {
            assert.equal(tag, 'video');
            const video = { videoWidth: 320, videoHeight: 240, removeAttribute(key) { delete this[key]; } };
            videos.push(video);
            return video;
        }
    };
    const URL = {
        createObjectURL(file) { return 'blob:' + file.name; },
        revokeObjectURL(url) { revoked.push(url); }
    };
    const window = {
        URL, addEventListener(name, fn) { events[name] = fn; },
        jQuery(element) {
            if (element !== upload) {
                assert.equal(element, 'a[data-toggle="tab"][href="#upload"]');
            }
            return { on(names, fn) { for (const name of names.split(' ')) events[name.split('.')[0]] = fn; return this; } };
        }
    };
    vm.runInNewContext(source.slice(start, end), { document, window, URL, setTimeout: fn => fn() });
    if (loading) {
        assert.equal(events.change, undefined);
        document.readyState = 'interactive';
        events.DOMContentLoaded();
    }
    function choose(...files) {
        events.change({ target: { matches: selector => selector === 'input[type="file"]', files } });
    }
    function finish(seconds, width = 320) {
        const video = videos.at(-1);
        assert.equal(video.preload, 'metadata');
        video.duration = seconds;
        video.videoWidth = width;
        video.onloadedmetadata();
    }
    function showUpload(value) {
        active = value;
        events[value ? 'shown' : 'hidden']?.();
    }
    return { reference, audio, autoAudio, events, videos, revoked, choose, finish, showUpload };
}

const file = name => ({ name, type: 'video/webm', size: 300 });

test('loads the encoder model before reading bounded, authorized history in the shared layout', () => {
    const model = source.indexOf("require_once __DIR__ . '/../../objects/Encoder.php'");
    assert.ok(model > source.indexOf('label id="webm"'));
    assert.ok(model < source.indexOf('Encoder::getTableName()'));
    for (const fragment of ['Login::canUpload()', 'Login::isAdmin()', '(int) Login::getStreamerId()',
        "' AND streamers_id = ' . $uploadStreamerId", "WHERE status = 'done'",
        'TIMESTAMPDIFF(SECOND, created, modified) BETWEEN 1 AND 604800',
        'ORDER BY modified DESC, id DESC LIMIT 10', 'AVG(seconds)', 'if ($uploadAverageSeconds > 0)',
        'json_encode($uploadAverageSeconds)', 'including queue time', 'not a prediction']) {
        assert.ok(source.includes(fragment), fragment);
    }
    assert.equal(setup('0').events.change, undefined);
});

test('manual choices retain a fixed average and audio mode hides the reference', () => {
    const s = setup('720', false, true);
    assert.equal(s.reference.placement, 'panel');
    assert.equal(s.reference.hidden, true);
    s.choose(file('first'));
    assert.equal(s.reference.hidden, true);
    s.finish(480);
    assert.equal(s.reference.hidden, false);
    assert.equal(s.reference.textContent, 'Video 8 min. All qualities 12 min including queue time.');
    s.events.change({ target: { matches: () => false } });
    assert.equal(s.reference.hidden, false);
    s.audio.checked = true;
    s.events.audio();
    assert.equal(s.reference.textContent, '');
    s.audio.checked = false;
    s.events.audio();
    assert.equal(s.reference.hidden, false);
    s.events.fileuploaddrop({}, { files: [file('second')] });
    s.finish(3720);
    assert.equal(s.reference.textContent, 'Video 1 hr 2 min. All qualities 12 min including queue time.');
    assert.deepEqual(s.revoked, ['blob:first', 'blob:second']);
    s.events.reset();
    assert.equal(s.reference.hidden, true);
});

test('automatic format tiles and presets respect audio-only selection', () => {
    const s = setup('720', true);
    assert.equal(s.reference.placement, 'formats');
    s.choose(file('clip'));
    s.finish(8);
    const message = s.reference.textContent;
    assert.equal(message, 'Video 8 sec. All qualities 12 min including queue time.');
    s.autoAudio.checked = true;
    s.events.format();
    assert.equal(s.reference.hidden, true);
    assert.equal(s.reference.textContent, '');
    s.autoAudio.checked = false;
    s.events.preset();
    assert.equal(s.reference.textContent, message);
    assert.equal(s.reference.hidden, false);
});

test('shared format header shows local timing only on the From File tab', () => {
    const s = setup('720', true);
    s.choose(file('first'));
    s.finish(8);
    const message = s.reference.textContent;
    assert.equal(s.reference.hidden, false);
    s.showUpload(false);
    assert.equal(s.reference.hidden, true);
    assert.equal(s.reference.textContent, '');
    s.events.format();
    assert.equal(s.reference.hidden, true);
    s.showUpload(true);
    assert.equal(s.reference.textContent, message);
    s.choose(file('next'));
    s.showUpload(false);
    s.finish(14);
    assert.equal(s.reference.hidden, true);
    assert.equal(s.reference.textContent, '');
    s.showUpload(true);
    assert.equal(s.reference.hidden, false);
    assert.equal(s.reference.textContent, 'Video 14 sec. All qualities 12 min including queue time.');
    assert.deepEqual(s.revoked, ['blob:first', 'blob:next']);
});

test('replacement, cancellation, errors and invalid media release URLs and ignore stale callbacks', () => {
    const s = setup('3600');
    s.choose(file('old'));
    const stale = s.videos[0].onloadedmetadata;
    s.videos[0].duration = 90;
    s.choose(file('new'));
    stale();
    assert.equal(s.reference.hidden, true);
    s.finish(2.2);
    assert.equal(s.reference.textContent, 'Video 2 sec. All qualities 1 hr including queue time.');
    s.choose(file('a'), file('b'));
    assert.equal(s.reference.hidden, true);
    s.choose({ ...file('audio'), type: 'audio/webm' });
    assert.equal(s.videos.length, 2);
    for (const seconds of [0, -1, Infinity, NaN]) {
        s.choose(file(String(seconds)));
        s.finish(seconds);
        assert.equal(s.reference.hidden, true);
    }
    s.choose(file('no-track'));
    s.finish(34, 0);
    assert.equal(s.reference.hidden, true);
    s.choose(file('bad'));
    s.videos.at(-1).onerror();
    for (const event of ['cancel', 'reset', 'fileuploadfail', 'fileuploaddone', 'pagehide']) {
        s.choose(file(event));
        s.events[event]();
        assert.equal(s.reference.hidden, true);
    }
    assert.equal(s.revoked.length, s.videos.length);
    assert.equal(new Set(s.revoked).size, s.revoked.length);
});
