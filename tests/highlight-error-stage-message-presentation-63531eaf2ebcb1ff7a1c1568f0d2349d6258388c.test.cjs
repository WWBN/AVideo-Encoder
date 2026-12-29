const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Failed queue stage CSS declares a red border, tinted background and semibold text", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-status-error .queue-item-stage {\n    border-left: 4px solid #d9534f;\n    background-color: rgba(217, 83, 79, .12);\n    font-weight: 600;\n}"));
});

test("Failed queue stage icon CSS uses the existing error red", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-status-error .queue-item-stage .queue-item-stage-icon {\n    color: #d9534f;\n}"));
});
