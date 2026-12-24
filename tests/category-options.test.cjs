'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('category reload decodes once and appends text options with integer IDs', () => {
    const rows = [
        { id: '5suffix', hierarchyAndName: 'Rock &amp; Roll' },
        { id: 6, hierarchyAndName: 'Rock & Roll' },
        { id: 7, hierarchyAndName: 'Arts & Crafts/&lt;Jazz&gt;' },
    ];
    const options = [];
    const select = { empty() { options.length = 0; }, append(option) { options.push([option.id, option.label]); } };
    function $(selector) {
        if (typeof selector === 'function') return;
        if (selector === '.categories_id') return select;
        assert.equal(selector, '<option></option>');
        return {
            val(id) { this.id = id; return this; },
            text(label) { this.label = label.trim(); return this; },
        };
    }
    $.ajax = request => {
        assert.equal(request.url, 'https://site.invalid/objects/categories.json.php');
        request.success({ rows });
    };
    const document = {
        createElement(tag) {
            assert.equal(tag, 'textarea');
            // Model the native textarea decoder for the entities in these fixtures.
            return { set innerHTML(html) {
                this.value = html.replace(/&(amp|lt|gt);/g, (_, name) => ({ amp: '&', lt: '<', gt: '>' })[name]);
            } };
        },
    };
    const context = { $, document, modal: { showPleaseWait() {}, hidePleaseWait() {} } };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../view/js/main.js'), 'utf8'), context);
    context.loadCategories('https://site.invalid/');
    assert.deepEqual(options, [[5, 'Rock & Roll'], [6, 'Rock & Roll'], [7, 'Arts & Crafts/<Jazz>']]);
});
