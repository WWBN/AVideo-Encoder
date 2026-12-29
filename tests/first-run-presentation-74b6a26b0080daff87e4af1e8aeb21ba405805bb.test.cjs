const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Allow long upload status messages and recovery instructions to wrap inside the queue card.", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-stage-text {\n    flex: 1 1 auto;\n    min-width: 0;\n    white-space: normal;\n    overflow-wrap: anywhere;\n}"));
});
