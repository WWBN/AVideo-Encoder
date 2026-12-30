const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Monitor jobs wrapper declares a 480px height limit and automatic vertical scrolling", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-jobs .table-responsive {\n    max-height: 480px;\n    overflow-y: auto;\n}"));
});

test("Monitor header cells declare sticky positioning at the top with a raised stacking order", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-table > thead > tr > th {\n    position: sticky;\n    top: 0;\n    z-index: 1;"));
});

test("Monitor header declares paired theme colors with system fallbacks and removes whole-cell opacity", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-table > thead > tr > th {\n    position: sticky;\n    top: 0;\n    z-index: 1;\n    background-color: var(--bs-body-bg, Canvas);\n    color: var(--bs-body-color, CanvasText);\n    border-bottom-width: 1px;\n    font-size: 11px;\n    font-weight: 700;\n    letter-spacing: .08em;\n    text-transform: uppercase;\n}"));
});
