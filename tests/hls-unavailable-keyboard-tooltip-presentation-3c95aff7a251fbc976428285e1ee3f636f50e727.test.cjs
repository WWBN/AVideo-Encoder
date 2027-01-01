const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Disabled HLS help icon is keyboard focusable via tabindex 0", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_formats.php"), 'utf8');
    assert.ok(source.includes("<span class=\"hls-disabled-help\" tabindex=\"0\" data-toggle=\"tooltip\""));
});

test("Focused HLS help icon gets a visible outline rule", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_formats.php"), 'utf8');
    assert.ok(source.includes("#automaticOptions .hls-disabled-help:focus-visible {"));
});

test("HLS help focus outline rule lives in its own style block", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_formats.php"), 'utf8');
    assert.ok(source.includes("<style>\n            #automaticOptions .hls-disabled-help:focus-visible {\n                outline: 3px solid #0072ce;"));
});
