const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Jobs table body sets the Bootstrap background variable to transparent", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-jobs .monitor-table > tbody {\n    --bs-table-bg: transparent;\n}"));
});

test("Jobs table declares the bottom cover and shadow gradients in a separate rule", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-jobs .table-responsive {\n    background-image:\n        linear-gradient(to top, var(--bs-body-bg, Canvas) 50%, transparent),\n        linear-gradient(to top, var(--monitor-line), transparent);\n    background-position: center bottom;\n    background-size: 100% 28px, 100% 14px;\n    background-repeat: no-repeat;\n    background-attachment: local, scroll;\n}"));
});
