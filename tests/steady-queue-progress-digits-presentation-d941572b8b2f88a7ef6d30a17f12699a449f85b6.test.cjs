const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Progress percentage rule declares tabular numerals", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".progress-overlay .progress-completed {\n    flex: 0 0 auto;\n    margin-left: 10px;\n    font-weight: 700;\n    font-variant-numeric: tabular-nums;"));
});

test("Live queue statistic values declare tabular numerals", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-meta .meta-value {\n    font-weight: 600;\n    font-variant-numeric: tabular-nums;\n}"));
});
