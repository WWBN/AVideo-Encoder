const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Warning and failed Environment rows define a positioned container with space for the left edge", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes("li.monitor-env-warning,\nli.monitor-env-failed {\n    position: relative;\n    isolation: isolate;\n    padding-left: 12px;\n}"));
});

test("Warning and failed status selectors declare a full-row border and soft tint using the status color", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes("li.monitor-env-warning > .monitor-env-status::before,\nli.monitor-env-failed > .monitor-env-status::before {\n    content: \"\";\n    position: absolute;\n    inset: 0;\n    z-index: -1;\n    border-left: 3px solid currentColor;\n    background-color: color-mix(in srgb, currentColor 8%, transparent);\n    pointer-events: none;\n}"));
});
