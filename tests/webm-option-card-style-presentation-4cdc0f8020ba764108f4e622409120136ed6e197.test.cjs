const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("WebM label declares a padded card with a border, minimum height and pointer cursor", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/streamerResources/resolutions.php"), 'utf8');
    assert.ok(source.includes("label#webm {\n        display: block;\n        box-sizing: border-box;\n        min-height: 44px;\n        padding: 10px 12px;\n        border: 1px solid #ddd;\n        border-radius: 4px;\n        cursor: pointer;\n    }"));
});
