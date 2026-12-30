const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Format tiles define an offset keyboard focus outline outside the conditional hiding block", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_formats.php"), 'utf8');
    assert.ok(source.includes("<style>\n    #automaticOptions .radio-button:focus-visible + .radio-tile {\n        outline: 3px solid #0072ce;\n        outline-offset: 3px;\n    }\n</style>\n<div class=\"radio-tile-group\" id=\"automaticOptions\">"));
});
