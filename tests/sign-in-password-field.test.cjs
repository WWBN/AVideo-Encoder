'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// A sign-in link fills the form with an encoded password and can wait for the person's click.
test('only a changed password value stops being sent as encoded', () => {
    const page = fs.readFileSync(path.join(__dirname, '../view/index.php'), 'utf8');
    const binding = page.match(/\$\('#inputPassword'\)\.(?:on\('input', |keyup\()function[\s\S]*?\}\);/);
    assert.ok(binding, 'password field handler not found');
    const handlers = {};
    const field = { on(name, handler) { handlers[name] = handler; return this; } };
    for (const name of ['keyup', 'keydown', 'focus', 'blur', 'change', 'input']) {
        field[name] = handler => field.on(name, handler);
    }
    const context = { encodedPass: true, $: () => field };
    vm.runInNewContext(binding[0], context);
    const fire = name => handlers[name] && handlers[name]({});

    // Tab into and out of the field: no value change, so the browser sends no input event.
    ['focus', 'keyup', 'keydown', 'blur'].forEach(fire);
    assert.equal(context.encodedPass, true);

    // Typing, pasting or autofill sends one.
    fire('input');
    assert.equal(context.encodedPass, false);
});

test('the sign-in dialog takes precedence only on the login page, with or without Streamer scripts', () => {
    const main = fs.readFileSync(path.join(__dirname, '../view/js/main.js'), 'utf8');
    const init = main.slice(0, main.indexOf('var reloadIfIsNotEditingCategoryTimeout'));
    for (const streamer of [undefined, {}]) {
        for (const signingIn of [true, false]) {
            const calls = [];
            const dialog = { length: 1, modal(action) { calls.push(action || 'show'); } };
            function $(selector) {
                if (typeof selector === 'function') return selector();
                if (selector === '#pleaseWaitDialog') return signingIn ? dialog : { length: 0 };
                return { appendTo() { calls.push('create'); return dialog; } };
            }
            const context = { $, modal: streamer };
            vm.runInNewContext(init, context);
            if (!signingIn && streamer) {
                assert.equal(context.modal, streamer);
                assert.deepEqual(calls, []);
            } else {
                context.modal.showPleaseWait();
                context.modal.hidePleaseWait();
                assert.deepEqual(calls, signingIn ? ['show', 'hide'] : ['create', 'show', 'hide']);
            }
        }
    }
});

test('the waiting screen is visible before JavaScript runs and respects reduced motion', () => {
    const css = fs.readFileSync(path.join(__dirname, '../view/css/signIn.css'), 'utf8');
    assert.match(css, /\.modal\.encoder-sign-in\.in\s*\{[^}]*display:\s*block/);
    assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)\s*\{\s*\.encoder-sign-in \.progress-bar\s*\{[^}]*animation:\s*none/);
});

// Run the form's actual handler with a local stand-in for the AJAX request.
function submitSignIn(logo = null) {
    const page = fs.readFileSync(path.join(__dirname, '../view/index.php'), 'utf8');
    const handler = page.slice(page.indexOf("var logo = document.getElementById('signInLogo')"), page.indexOf("$('#inputPassword').on("))
        .replace(/<\?php echo __\('([^']+)'\); \?>/g, '$1')
        .replace(/<\?php echo intval\([^?]+\); \?>/g, '15')
        .replace(/<\?php.*?\?>/g, '');
    const theme = logo ? { disabled: false } : null;
    const document = {
        location: 'https://encoder.invalid/Encoder/',
        getElementById: id => ({ signInLogo: logo, signInTheme: theme })[id]
    };
    const state = { document, hidden: true, waiting: false, logo, theme };
    const values = { '#inputUser': 'bob', '#inputPassword': 'encoded-b', '#siteURL': 'https://encoder.invalid/' };
    const modal = {
        showPleaseWait() { state.waiting = true; },
        hidePleaseWait() { state.waiting = false; }
    };
    const $ = selector => ({
        val() { return values[selector]; },
        submit(fn) { state.submit = fn; },
        on(name, fn) { if (selector === '#siteURL' && name.includes('input')) state.changeSite = fn; },
        prop(key, value) { if (selector === '#loginForm') state[key] = value; },
        remove() { if (selector === '#signInLogo') state.logo = null; },
        text(message) { state.message = message; return this; },
        prependTo() {}
    });
    $.ajax = options => { state.request = options; };
    vm.runInNewContext(handler, { $, modal, document, URL, encodedPass: true });
    state.submit({ preventDefault() {} });
    assert.equal(state.request.url, 'login');
    assert.equal(state.request.data.encodedPass, true);
    assert.equal(state.waiting, true);
    return state;
}

test('only a loaded Streamer logo is visible and a manual retry clears the previous logo', () => {
    const cached = submitSignIn({ hidden: true, naturalWidth: 500 });
    assert.equal(cached.logo.hidden, false);
    const pending = submitSignIn({ hidden: true, naturalWidth: 0 });
    assert.equal(pending.logo.hidden, true);
    pending.logo.onload();
    assert.equal(pending.logo.hidden, false);
    pending.request.error();
    assert.equal(pending.logo, null);
});

test('a retry for a different site drops the theme without fetching a stylesheet from the typed address', () => {
    const state = submitSignIn({ hidden: true, naturalWidth: 0 });
    state.request.error();
    const defaultValue = 'https://encoder.invalid/studio/';
    state.changeSite.call({ defaultValue, value: 'https://other.invalid/' });
    assert.equal(state.theme.disabled, true);
    assert.equal(state.theme.href, undefined);
    state.changeSite.call({ defaultValue, value: 'https://encoder.invalid/studio' });
    assert.equal(state.theme.disabled, false);
});

test('successful automatic sign-in keeps the form hidden and opens the requested playlist', () => {
    const state = submitSignIn();
    state.request.success({ streamer: 'https://encoder.invalid/', isLogged: true });
    assert.equal(state.hidden, true);
    assert.equal(state.waiting, true);
    assert.equal(state.document.location.searchParams.get('justLogin'), '1');
    assert.equal(state.document.location.searchParams.get('playlists_id'), '15');
});

test('a refused or interrupted sign-in reveals the form for a manual retry', () => {
    for (const fail of [
        request => request.success({ error: 'Sign-in refused' }),
        request => request.success({ streamer: 'https://encoder.invalid/', isLogged: false }),
        request => request.success({ streamer: false }),
        request => request.success(null),
        request => request.error()
    ]) {
        const state = submitSignIn();
        fail(state.request);
        assert.equal(state.waiting, false);
        assert.equal(state.hidden, false);
        assert.ok(state.message);
        assert.equal(state.document.location, 'https://encoder.invalid/Encoder/');
    }
});
