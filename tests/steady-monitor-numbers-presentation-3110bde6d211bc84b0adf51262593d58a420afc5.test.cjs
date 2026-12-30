const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Monitor strip values declare tabular numerals", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-strip-value {\n    margin-top: 6px !important;\n    font-size: 18px;\n    font-weight: 600;\n    font-variant-numeric: tabular-nums;"));
});

test("Monitor KPI values declare tabular numerals", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-kpi-value {\n    margin: 10px 0 4px !important;\n    font-size: 40px;\n    font-weight: 700;\n    font-variant-numeric: tabular-nums;"));
});
