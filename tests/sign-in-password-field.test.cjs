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
