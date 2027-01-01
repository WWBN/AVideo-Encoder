const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("The translated Override status heading has the expected ID", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/status.php"), 'utf8');
    assert.ok(source.includes("<div class=\"panel-heading\" id=\"overrideStatusHeading\">\n            <i class=\"fa-solid fa-eye\"></i>\n            <?php echo __('Override status'); ?>"));
});

test("The override status dropdown references its heading through aria-labelledby", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/status.php"), 'utf8');
    assert.ok(source.includes("<select class=\"form-control\" id=\"override_status\" name=\"override_status\" aria-labelledby=\"overrideStatusHeading\">"));
});
