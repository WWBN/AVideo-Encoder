const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Format tile hover rule declares a light blue background and soft shadow", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-button:hover + .radio-tile {\n    background-color: rgba(7, 154, 217, .12);\n    box-shadow: 0 3px 10px rgba(7, 154, 217, .2);\n}"));
});

test("Disabled format hover rules explicitly clear the background and shadow", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-button:disabled:hover + .radio-tile,\n.radio-tile-group .input-container .radio-button:hover + .radio-tile-disabled {\n    background-color: transparent;\n    box-shadow: none;\n}"));
});

test("Disabled format tiles declare a blocked cursor", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-tile-disabled {\n    position: relative;\n    cursor: not-allowed;"));
});

test("Disabled radio inputs declare a blocked cursor over the tile", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-button:disabled {\n    cursor: not-allowed;\n}"));
});

test("Radio inputs preceding disabled tiles declare a blocked cursor", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-button:has(+ .radio-tile-disabled) {\n    cursor: not-allowed;\n}"));
});

test("Checked disabled radios explicitly share the selected tile background and shadow", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".radio-tile-group .input-container .radio-button:disabled:checked + .radio-tile,\n.radio-tile-group .input-container .radio-button:checked + .radio-tile {\n    color: #fff;\n    background-color: #079ad9;\n    box-shadow: 0 4px 12px rgba(0, 0, 0, .14);\n    transform: translateY(-1px);\n}"));
});
