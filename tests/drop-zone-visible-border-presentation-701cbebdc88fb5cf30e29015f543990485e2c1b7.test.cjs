const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Drop area declares a dashed border after the existing border image", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/mini-upload-form/assets/css/style.css"), 'utf8');
    assert.ok(source.includes("#drop{\n    background-color: #2E3134;\n    padding: 40px 50px;\n    margin-bottom: 30px;\n    border-radius: 3px;\n    border-image: url('../img/border-image.png') 25 repeat;\n    border: 2px dashed #929ba3;"));
});

test("Drop area hover rule specifies lighter border, background and instruction text colors", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/mini-upload-form/assets/css/style.css"), 'utf8');
    assert.ok(source.includes("#drop:hover{\n    border-color: #c5d3dc;\n    background-color: #383d42;\n    color: #b4bbc1;\n}"));
});
