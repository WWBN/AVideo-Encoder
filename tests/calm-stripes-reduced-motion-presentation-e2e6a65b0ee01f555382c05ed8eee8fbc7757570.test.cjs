const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Reduced-motion CSS sets animation to none for both active progress selectors", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes("@media (prefers-reduced-motion: reduce) {\n    .monitor-pulse .version-status-ring { animation: none; }\n    .progress.progress-striped.active,\n    .progress.active .progress-bar { animation: none; }\n}"));
});
