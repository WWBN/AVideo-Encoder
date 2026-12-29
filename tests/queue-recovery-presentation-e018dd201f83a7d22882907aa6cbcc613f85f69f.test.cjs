const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Queue site links reference the job status and stage descriptions", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/encodeProgressTemplate.html"), 'utf8');
    assert.ok(source.includes("<a class=\"queue-item-site\" aria-describedby=\"queueItemStatus{id} queueItemStage{id}\" target=\"_blank\"></a>"));
});

test("The existing status text has a job-specific description ID", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/encodeProgressTemplate.html"), 'utf8');
    assert.ok(source.includes("<span class=\"label {statusLabelClass}\" id=\"queueItemStatus{id}\">{statusText}</span>"));
});

test("The queue stage declares an atomic status region and retains its initial hidden state", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/encodeProgressTemplate.html"), 'utf8');
    assert.ok(source.includes("<div class=\"queue-item-stage\" id=\"queueItemStage{id}\" role=\"status\" aria-atomic=\"true\" style=\"display: none;\">"));
});

test("Queue site links and recovery buttons have explicit keyboard focus outlines", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-site:focus-visible,\n.log-actions .btn:focus-visible {\n    outline: 2px solid currentColor;\n    outline-offset: 3px;\n}"));
});

test("Queue encoding tracks declare automatic height with a minimum size", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item .encodingProgress {\n        height: auto;\n        min-height: 26px;\n    }"));
});

test("The queue progress overlay uses normal flow and permits wrapping", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item .progress-overlay {\n        position: relative;\n        min-height: 26px;\n        flex-wrap: wrap;"));
});

test("Queue progress text and completion badges declare wrapping rules", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item .progress-overlay .progress-type,\n    .queue-item .progress-overlay .progress-completed,\n    .queue-item .progress-completed .badge {\n        max-width: 100%;\n        white-space: normal;\n        overflow-wrap: anywhere;"));
});

test("Queue metadata and log action buttons permit long text to wrap", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-meta .meta-chip,\n    .log-actions .btn {\n        min-width: 0;\n        max-width: 100%;\n        white-space: normal;\n        overflow-wrap: anywhere;"));
});

test("Queue site links declare wrapping and reserve space for the heading icon", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-heading .queue-item-site {\n        min-width: 0;\n        max-width: calc(100% - 34px);\n        white-space: normal;\n        overflow-wrap: anywhere;\n    }"));
});

test("Queue heading labels declare wrapping within the available width", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item-heading .label {\n        max-width: calc(100% - 8px);\n        white-space: normal;\n        overflow-wrap: anywhere;\n        line-height: 1.4;\n    }"));
});

test("Queue encoding fills declare absolute positioning against both vertical track edges", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".queue-item .encodingProgress > .progress-bar {\n        position: absolute;\n        top: 0;\n        bottom: 0;\n        left: 0;\n        height: auto;\n    }"));
});
