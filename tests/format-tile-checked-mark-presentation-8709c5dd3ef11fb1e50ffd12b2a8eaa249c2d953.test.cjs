const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Format tiles establish a relative positioning context for the check mark", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-tile {\n    position: relative;\n    display: flex;"));
});

test("Checked format tile CSS specifies a small white Font Awesome check in the top-right corner", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-button:checked + .radio-tile::after {\n    content: '\\f00c';\n    position: absolute;\n    top: 4px;\n    right: 5px;\n    color: #fff;\n    font-family: \"Font Awesome 6 Free\", \"Font Awesome 5 Free\", FontAwesome;\n    font-weight: 900;\n    font-size: 11px;\n    line-height: 1;\n    pointer-events: none;\n}"));
});
