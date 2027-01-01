const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Job title hover and focus styles allow multiline wrapping and visible overflow", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-jobs .monitor-title:hover,\n.monitor-jobs .monitor-title:focus-within {\n    white-space: normal;\n    overflow: visible;\n    overflow-wrap: anywhere;\n}"));
});
