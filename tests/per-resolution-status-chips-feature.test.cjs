const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = (p) => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');

function slice() {
    const src = read('view/index.php');
    const start = src.indexOf('var renditionDefs');
    const end = src.indexOf('var checkProgressTimeout');
    assert.ok(start > -1 && end > start, 'rendition chip logic is missing');
    return src.slice(start, end);
}

function load() {
    const ctx = {};
    vm.createContext(ctx);
    vm.runInContext(slice(), ctx);
    return (text, status, step) => JSON.parse(JSON.stringify(ctx.renditionChipStates(text, status, step))).map((c) => c.key + ':' + c.state);
}

test('queued jobs wait on every chip', () => {
    const f = load();
    assert.deepEqual(f('Low SD HD', 'queue', ''), ['low:waiting', 'sd:waiting', 'hd:waiting']);
});

test('encoding marks earlier chips ready, current converting, later waiting', () => {
    const f = load();
    assert.deepEqual(f('SD HD', 'encoding', 'Converting SD'), ['sd:converting', 'hd:waiting']);
    assert.deepEqual(f('SD HD', 'encoding', 'Converting HD'), ['sd:ready', 'hd:converting']);
    assert.deepEqual(f('SD HD', 'encoding', ''), ['sd:converting', 'hd:converting']);
});

test('done, error, packing and transferring states', () => {
    const f = load();
    assert.deepEqual(f('SD HD', 'done', ''), ['sd:ready', 'hd:ready']);
    assert.deepEqual(f('SD HD', 'error', 'HD failed'), ['sd:ready', 'hd:failed']);
    assert.deepEqual(f('Auto', 'queue', ''), ['other:waiting']);
    assert.deepEqual(f('SD HD', 'packing', ''), ['sd:ready', 'hd:ready']);
    assert.deepEqual(f('SD HD', 'transferring', ''), ['sd:ready', 'hd:ready']);
});

test('chips are rendered from the progress refresh, not from the card update', () => {
    const src = read('view/index.php');
    const a = src.indexOf('function updateQueueItemVisual');
    const b = src.indexOf('function setEncodingProgress');
    assert.ok(a > -1 && b > a);
    assert.ok(!src.slice(a, b).includes('renderRenditionChips'), 'card update must not depend on chips');
    const c = src.indexOf('function checkProgress()');
    const d = src.indexOf('var checkProgressRemoveTimeout');
    assert.ok(c > -1 && d > c);
    assert.ok(src.slice(c, d).includes('renderRenditionChips(item'), 'refresh must render chips');
    assert.ok(!slice().includes('ajax.reload'), 'no table reload from chips');
    assert.ok(!src.includes('renditionReloading'));
});

test('template and styles', () => {
    const tpl = read('view/encodeProgressTemplate.html');
    assert.ok(tpl.includes('rendition-chips'));
    assert.ok(!tpl.includes('aria-label="Renditions"'));
    assert.ok(read('view/index.php').includes("'renditions' => __('Renditions')"));
    const css = read('view/css/style.css');
    assert.ok(css.includes('.rendition-chip--ready') && css.includes('.rendition-chip--failed'));
});

test('renderRenditionChips builds one chip per resolution', () => {
    class W {
        constructor() { this.classes = []; this.kids = []; this._text = ''; this.length = 1; this.store = {}; }
        addClass(c) { this.classes.push(...String(c).split(' ')); return this; }
        append(k) { this.kids.push(k); return this; }
        appendTo(p) { p.kids.push(this); return this; }
        text(t) { this._text = t; return this; }
        attr() { return this; }
        empty() { this.kids = []; return this; }
        data(k, v) { if (v === undefined) { return this.store[k]; } this.store[k] = v; return this; }
    }
    const box = new W();
    const card = { find: () => box };
    const $ = (sel) => (typeof sel === 'string' && sel.indexOf('#encodeProgress') === 0 ? card : new W());
    const ctx = { $, JSON, String };
    vm.createContext(ctx);
    vm.runInContext('var renditionLabels = {low:"Low",sd:"SD",hd:"HD",waiting:"Waiting",converting:"Converting",ready:"Ready",failed:"Failed",renditions:"Renditions"}; var renditionFormatById = {}; var renditionIcons = {waiting:"a",converting:"b",ready:"c",failed:"d"};', ctx);
    vm.runInContext(slice(), ctx);
    ctx.renderRenditionChips({ id: 7, status: 'encoding', format: 'SD HD' }, 'Converting HD');
    assert.equal(box.kids.length, 2);
    assert.ok(box.kids[0].classes.includes('rendition-chip--ready'));
    assert.ok(box.kids[1].classes.includes('rendition-chip--converting'));
    assert.equal(box.kids[0].kids[1]._text, ' SD: Ready');
    assert.equal(box.kids[1].kids[1]._text, ' HD: Converting');
    ctx.renderRenditionChips({ id: 7, status: 'encoding', format: 'SD HD' }, 'Converting HD');
    assert.equal(box.kids.length, 2, 'same state must not redraw or duplicate');
    const empty = new W();
    card.find = () => empty;
    ctx.renderRenditionChips({ id: 8, status: 'queue' }, '');
    assert.equal(empty.kids.length, 0, 'unknown format draws nothing');
});
