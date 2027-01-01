const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Import URL input declares mobile keyboard preferences and references its accessible label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_shareVideos.php"), 'utf8');
    assert.ok(source.includes("<input type=\"url\" class=\"form-control\" id=\"inputVideoURL\" inputmode=\"url\" autocapitalize=\"off\" autocorrect=\"off\" spellcheck=\"false\" autocomplete=\"off\" aria-labelledby=\"importVideoLabel\" placeholder=\"http://...\" />"));
});

test("Import Video tab supplies the translated label referenced by the URL input", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_shareVideos.php"), 'utf8');
    assert.ok(source.includes("<span class=\"encoder-tab-label\" id=\"importVideoLabel\"><?php echo __('Import Video'); ?></span>"));
});
