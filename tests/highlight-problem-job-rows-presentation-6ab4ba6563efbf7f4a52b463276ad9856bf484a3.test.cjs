const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Monitor CSS defines an inset left edge and theme-aware tint for rows with stall or failure markers", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-table > tbody > tr:has(.monitor-stall),\n.monitor-table > tbody > tr:has(.monitor-reason) {\n    --bs-table-bg: transparent;\n    box-shadow: inset 3px 0 0 currentColor;\n    background-color: color-mix(in srgb, currentColor 7%, transparent);\n}"));
});
