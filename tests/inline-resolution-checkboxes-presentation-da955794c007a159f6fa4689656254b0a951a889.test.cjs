const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("HLS checkbox uses a Bootstrap inline label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"checkbox-inline\">\n                    <input type=\"checkbox\" id=\"inputHLS\""));
});

test("HLS label ends without a forced line break", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<?php echo __('Multi Bitrate HLS'); ?>\n                </label>\n            <?php"));
});

test("Low resolution checkbox uses a Bootstrap inline label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"checkbox-inline\">\n                    <input type=\"checkbox\" id=\"inputLow\""));
});

test("SD resolution checkbox uses a Bootstrap inline label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"checkbox-inline\">\n                    <input type=\"checkbox\" id=\"inputSD\""));
});

test("HD resolution checkbox uses a Bootstrap inline label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"checkbox-inline\">\n                    <input type=\"checkbox\" id=\"inputHD\""));
});
