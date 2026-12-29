const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("CSS disables striped progress animations for done and error queue items", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-status-done .progress.progress-striped.active .progress-bar,\n.queue-item-status-error .progress.progress-striped.active .progress-bar {\n    animation: none;\n}"));
});

test("CSS disables pending badge animations for done and error queue items", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-status-done .encodingProgress.stage-pending .progress-completed .badge,\n.queue-item-status-error .encodingProgress.stage-pending .progress-completed .badge {\n    animation: none;\n}"));
});
