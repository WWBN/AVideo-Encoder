const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Resolution preference group closes outside the HD visibility condition", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<?php echo __('HD'); ?>\n                </label>\n            <?php\n            }\n            ?>\n            </div>\n        </div>\n    </div>"));
});

test("The resolution card group starts before the conditional Bootstrap HLS label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("<div class=\"upload-preferences\">\n            <?php\n            if (empty($advancedCustom->doNotShowEncoderHLS)) {\n            ?>\n                <label class=\"checkbox-inline\">\n                    <input type=\"checkbox\" id=\"inputHLS\""));
});

test("Resolution inline labels share the Advanced card dimensions, margins and border", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".upload-preference,\n#resolutionPanel .upload-preferences > .checkbox-inline {\n    display: flex;\n    flex: 1 1 0;\n    align-items: center;\n    gap: 8px;\n    min-width: 0;\n    min-height: 46px;\n    margin: 0 0 5px;\n    padding: 8px 9px;\n    border: 1px solid rgba(127, 127, 127, .28);"));
});

test("Resolution card CSS specifies content-based sizing and allows translated text to wrap", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes("#resolutionPanel .upload-preferences > .checkbox-inline {\n    position: relative;\n    flex-basis: auto;\n    overflow-wrap: anywhere;\n    white-space: normal;\n}"));
});

test("Resolution checkbox CSS overrides Bootstrap absolute positioning and negative margins", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes("#resolutionPanel .upload-preferences > .checkbox-inline input[type=\"checkbox\"] {\n    position: static;\n    flex: 0 0 auto;\n    margin: 0;\n}"));
});

test("Resolution labels share the compact Advanced card spacing and font size", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes(".upload-preference,\n    #resolutionPanel .upload-preferences > .checkbox-inline {\n        gap: 6px;\n        padding: 7px;\n        font-size: 12px;\n    }"));
});

test("Resolution card labels specify a half-width flex basis and 46px minimum height", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes("#resolutionPanel .upload-preferences > label.checkbox-inline {\n        flex: 1 1 calc(50% - 8px);\n        min-height: 46px;\n    }"));
});

test("The resolution preference group declares flex wrapping", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes("#resolutionPanel .upload-preferences {\n        flex-wrap: wrap;\n    }"));
});

test("The 575px media query contains both resolution card wrapping and half-width sizing rules", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/style.css"), 'utf8');
    assert.ok(source.includes("@media (max-width: 575px) {\n    .quality-preset select.form-control {\n        max-width: none;\n        font-size: 16px;\n    }\n\n    .quality-preset:not([hidden]) ~ .checkbox-inline {\n        display: block;\n        margin-left: 0;\n        min-height: 44px;\n        padding-top: 10px;\n    }\n\n    #resolutionPanel .upload-preferences {\n        flex-wrap: wrap;\n    }\n\n    #resolutionPanel .upload-preferences > label.checkbox-inline {\n        flex: 1 1 calc(50% - 8px);\n        min-height: 46px;\n    }\n}"));
});
