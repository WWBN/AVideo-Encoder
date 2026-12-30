const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Open Local Encoder uses Bootstrap's large button class inside the action group", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/localEncoder.php"), 'utf8');
    assert.ok(source.includes("<p class=\"local-encoder-actions\">\n                <a data-open class=\"btn btn-primary btn-lg\" href="));
});

test("Small-screen styles specify full-width block buttons, label wrapping and spacing between actions", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/localEncoder.php"), 'utf8');
    assert.ok(source.includes("@media (max-width: 767px) {\n            .local-encoder-actions > .btn {\n                display: block;\n                width: 100%;\n                white-space: normal;\n                overflow-wrap: anywhere;\n            }\n            .local-encoder-actions > .btn + .btn {\n                margin-top: 10px;\n            }\n        }"));
});

test("All three translated launcher actions are direct button-class children of the responsive group", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/localEncoder.php"), 'utf8');
    assert.ok(source.includes("<p class=\"local-encoder-actions\">\n                <a data-open class=\"btn btn-primary btn-lg\" href=\"<?php echo localEncoderEscape('avideo-local-encoder://open?site=' . rawurlencode($site)); ?>\"><?php echo __('Open Local Encoder'); ?></a>\n                <button data-check type=\"button\" class=\"btn btn-default\"><?php echo __('Check again'); ?></button>\n                <a class=\"btn btn-default\" href=\"<?php echo localEncoderEscape($guide . '#local-encoder-downloads'); ?>\"><?php echo __('Learn more and download'); ?></a>\n            </p>"));
});
