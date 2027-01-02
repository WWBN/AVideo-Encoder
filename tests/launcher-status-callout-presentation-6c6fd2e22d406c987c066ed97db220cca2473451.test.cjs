const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Local Encoder status paragraph includes Bootstrap information alert classes and retains the translated checking message", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/localEncoder.php"), 'utf8');
    assert.ok(source.includes("<p data-status role=\"status\" aria-live=\"polite\" class=\"alert alert-info\"><?php echo __('Checking whether Local Encoder is running on this computer...'); ?></p>"));
});
