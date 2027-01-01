const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("The escaped site address has a dedicated wrapping class", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/localEncoder.php"), 'utf8');
    assert.ok(source.includes("<p class=\"local-encoder-site\"><strong><?php echo localEncoderEscape($site); ?></strong></p>"));
});

test("The site address CSS declares both long URL wrapping properties", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/localEncoder.php"), 'utf8');
    assert.ok(source.includes(".local-encoder-site {\n            overflow-wrap: anywhere;\n            word-break: break-word;\n        }"));
});
