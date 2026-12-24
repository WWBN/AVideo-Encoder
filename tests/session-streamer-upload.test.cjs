'use strict';

// node --test tests/session-streamer-upload.test.cjs
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../view/jquery-file-upload/js/main.js'), 'utf8');

test('the language selector works with or without the configured Streamer plugin', () => {
    const index = fs.readFileSync(path.join(__dirname, '../view/index.php'), 'utf8');
    const script = index.split('<script>').find(block => block.split('</script>')[0].includes('.selectpicker()'));
    let calls = 0;
    const $ = selector => selector === '.selectpicker' ? $.fn : { ready: callback => callback() };
    $.fn = {};
    const initialize = () => vm.runInNewContext(script.split('</script>')[0], { $, document: {} });
    initialize();
    $.fn.selectpicker = () => calls++;
    initialize();
    assert.equal(calls, 1);
});

function loadUpload(editorEnabled = true) {
    const fields = { '#user': 'alice', '#pass': 'test-value', '#title': 'Example', '#videos_id': '' };
    const requests = [];
    const frames = [];
    const events = {};
    let waiting = false;
    let uploadURL;
    const widget = {
        fileupload(option, key) {
            if (typeof option === 'object') uploadURL = option.url;
            if (key === 'url') return uploadURL;
            return this;
        },
        addClass() { return this; },
        bind(event, handler) { events[event] = handler; return this; }
    };
    function $(selector) {
        if (typeof selector === 'function') return selector();
        if (selector === '#fileupload') return widget;
        return {
            val(value) {
                if (arguments.length) fields[selector] = String(value);
                return fields[selector];
            },
            is: () => false,
            map: () => ({ get: () => [] })
        };
    }
    $.ajax = options => {
        if (options.url === uploadURL) return { always() { return this; }, done() {} };
        requests.push(options);
        return Promise.resolve({ videos_id: 42 });
    };
    const page = {
        $, window: { location: { href: 'https://encoder.invalid/' } },
        webSiteRootURL: 'https://request.invalid/', PHPSESSID: '', acceptFileTypes: /mp4$/,
        empty: value => !value, isEditorEnabled: () => editorEnabled,
        videoEditorForcePlaylist: false, playlists_id: 7,
        modal: { showPleaseWait() { waiting = true; }, hidePleaseWait() { waiting = false; } },
        avideoModalIframe: url => frames.push(new URL(url))
    };
    vm.runInNewContext(source, page);
    return { fields, requests, frames, page, events, waiting: () => waiting, uploadURL };
}

test('upload creates and opens the video on the site read at submit time', async () => {
    const { fields, requests, frames, events, waiting, uploadURL } = loadUpload();
    fields['#sessionStreamerURL'] = 'https://studio.invalid:8443/sub/';
    let resumed = 0;
    const data = { submit() { resumed++; } };
    await events.fileuploadsubmit({ preventDefault() {} }, data);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, 'https://studio.invalid:8443/sub/objects/videoAddNew.json.php');
    assert.equal(requests[0].type, 'POST');
    assert.equal(requests[0].data.user, fields['#user']);
    assert.equal(requests[0].data.pass, fields['#pass']);
    assert.equal(frames.length, 1);
    assert.equal(frames[0].origin + frames[0].pathname, 'https://studio.invalid:8443/sub/view/managerVideosLight2.php');
    assert.deepEqual(Object.fromEntries(frames[0].searchParams), {
        videos_id: '42', user: fields['#user'], pass: fields['#pass'], playlists_id: '7'
    });
    assert.equal(waiting(), false);
    assert.equal(resumed, 1);
    await events.fileuploadsubmit({}, data);
    assert.equal(data.formData.videos_id, '42');
    assert.equal('pass' in data.formData, false);
    assert.match(uploadURL, /^view\/jquery-file-upload\/server\/php\//);
});

test('the editor address keeps complete credentials and no HTML characters', () => {
    const { fields, page } = loadUpload();
    const opened = [];
    page.avideoModalIframe = url => opened.push(url);
    fields['#sessionStreamerURL'] = 'https://studio.invalid/';
    fields['#user'] = 'Ren\u00e9e & "Co" <i>#1';
    fields['#pass'] = 'a+b=c&d"';
    page.editVideos(42);
    // The Streamer's avideoModalIframe() writes this address into an iframe src attribute.
    assert.doesNotMatch(opened[0], /["<>]/);
    const params = new URL(opened[0]).searchParams;
    assert.equal(params.get('user'), fields['#user']);
    assert.equal(params.get('pass'), fields['#pass']);
    assert.equal(params.get('playlists_id'), '7');
});

test('missing and empty site fields stop both editor actions', async () => {
    const { fields, requests, frames, page, waiting } = loadUpload();
    for (const site of [undefined, '']) {
        fields['#sessionStreamerURL'] = site;
        assert.equal(await page.createVideo(), false);
        assert.equal(page.editVideos(42), false);
        assert.equal(waiting(), false);
    }
    assert.equal(requests.length, 0);
    assert.equal(frames.length, 0);
});

test('an upload without a session site does not require Streamer scripts', async () => {
    const { fields, requests, frames, page, events, waiting } = loadUpload();
    fields['#sessionStreamerURL'] = '';
    delete page.empty;
    delete page.isEditorEnabled;
    assert.equal(await page.createVideo(), false);
    assert.equal(page.editVideos(42), false);
    let resumed = 0;
    const data = { submit() { resumed++; } };
    await events.fileuploadsubmit({ preventDefault() {} }, data);
    assert.equal(resumed, 1);
    await events.fileuploadsubmit({}, data);
    assert.equal(data.formData.videos_id, '0');
    assert.equal('user' in data.formData || 'pass' in data.formData, false);
    assert.equal(waiting(), false);
    assert.equal(requests.length, 0);
    assert.equal(frames.length, 0);
});

test('upload completion posts the release date to the Encoder without Streamer scripts', () => {
    const { fields, requests, events, page } = loadUpload();
    fields['#sessionStreamerURL'] = '';
    fields['#releaseDate'] = '2026-12-23 12:30';
    const data = { result: { files: [{ name: 'example.mp4' }] } };
    events.fileuploaddone({}, data);
    assert.equal(requests.length, 1);
    assert.match(requests[0].url, /^view\/jquery-file-upload\/server\/php\/fileuploadchunkdone\.php\?/);
    assert.equal(requests[0].data.timezone, Intl.DateTimeFormat().resolvedOptions().timeZone);
    assert.equal(requests[0].data.releaseDate, fields['#releaseDate']);
    assert.equal('user' in requests[0].data || 'pass' in requests[0].data, false);

    fields['#sessionStreamerURL'] = 'https://studio.invalid/';
    page.timezone = 'Pacific/Auckland';
    events.fileuploaddone({}, data);
    assert.equal(requests[1].data.timezone, page.timezone);
});

test('an upload without the editor continues without creating a video or opening an iframe', async () => {
    const { fields, requests, frames, events } = loadUpload(false);
    fields['#sessionStreamerURL'] = 'https://studio.invalid/';
    let resumed = 0;
    await events.fileuploadsubmit({ preventDefault() {} }, { submit() { resumed++; } });
    assert.equal(resumed, 1);
    assert.equal(fields['#videos_id'], '0');
    assert.equal(requests.length, 0);
    assert.equal(frames.length, 0);
});
