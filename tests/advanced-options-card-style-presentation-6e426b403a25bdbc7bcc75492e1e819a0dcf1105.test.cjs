const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Extract Audio checkbox uses the upload preference card class", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"upload-preference\">\n                    <input type=\"checkbox\" id=\"inputAudioOnly\" />"));
});

test("Extract Audio label ends without a redundant line break", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<?php echo __('Extract Audio'); ?>\n                </label>\n            <?php } ?>"));
});

test("Spectrum checkbox label uses the card class and retains its hidden inline style", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"upload-preference\" style=\"display: none;\" id=\"spectrum\">\n                    <input type=\"checkbox\" id=\"inputAudioSpectrum\" />"));
});

test("Hidden Spectrum card precedes the original WebM label and default selection logic", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<label class=\"upload-preference\" style=\"display: none;\" id=\"spectrum\">\n                    <input type=\"checkbox\" id=\"inputAudioSpectrum\" />\n                    <span class=\"glyphicon glyphicon-equalizer\"></span> <?php echo __('Create Video Spectrum'); ?>\n                </label>\n            <?php } ?>\n            <?php\n            if (empty($global['disableWebM'])) {\n                if (empty($global['defaultWebM']))\n                    $checked = '';\n                else\n                    $checked = 'checked=\"checked\"';\n            ?>\n                <label id=\"webm\">"));
});
