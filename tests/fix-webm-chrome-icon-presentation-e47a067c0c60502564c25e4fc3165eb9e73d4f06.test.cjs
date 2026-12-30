const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("WebM checkbox label uses the Chrome brand icon with aria-hidden preserved", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label id=\"webm\">\n                    <input type=\"checkbox\" id=\"inputWebM\" <?php echo $checked; ?> />\n                    <i class=\"fab fa-chrome\" aria-hidden=\"true\"></i> <?php echo __('Extract WebM Video'); ?>"));
});
