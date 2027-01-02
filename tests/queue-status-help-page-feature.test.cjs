const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');

test('upload and queue links retain independent navigation and queue placeholders', () => {
    const upload = read('index_shareVideos.php');
    const template = read('encodeProgressTemplate.html');
    assert.ok(upload.includes('href="view/help.php" target="_blank" rel="noopener"'));
    assert.ok(template.includes('href="view/help.php#statuses" target="_blank" rel="noopener"'));
    assert.ok(template.includes('aria-label="Help about queue statuses"'));
    assert.ok(template.includes('fa-question-circle" aria-hidden="true"'));
    for (const id of ['encodeProgress{id}', 'queueItemStatus{id}', 'queueItemStage{id}']) {
        assert.ok(template.includes('id="' + id + '"'));
    }
});

test('translated labels are applied to existing and subsequently inserted queue cards as text', () => {
    const source = read('index_shareVideos.php');
    const marker = source.indexOf('id="encoderUploadHelp"');
    assert.ok(marker >= 0);
    const start = source.indexOf('<script>', marker);
    const end = source.indexOf('</script>', start);
    assert.ok(start > marker && end > start);
    const script = source.slice(start + '<script>'.length, end);
    const labels = {help: 'Ajuda <b>', queueHelp: 'Ajuda sobre a fila'};
    function card() {
        const span = {};
        const link = {
            setAttribute(name, value) { this[name] = value; },
            querySelector(selector) { assert.equal(selector, '.encoder-help-text'); return span; }
        };
        return {
            nodeType: 1, span, link,
            querySelectorAll(selector) {
                assert.equal(selector, '.queue-item-heading .encoder-help-link');
                return [link];
            }
        };
    }
    const queue = card();
    let callback;
    const document = {
        readyState: 'complete',
        getElementById(id) { return id === 'encoderUploadHelp' ? {dataset: labels} : queue; }
    };
    class MutationObserver {
        constructor(fn) { callback = fn; }
        observe(root, options) {
            assert.equal(root, queue);
            assert.ok(options.childList && options.subtree);
        }
    }
    vm.runInNewContext(script, {document, MutationObserver});
    const added = card();
    callback([{addedNodes: [{nodeType: 3}, added]}]);
    for (const item of [queue, added]) {
        assert.equal(item.link['aria-label'], labels.queueHelp);
        assert.equal(item.span.textContent, labels.help);
        assert.equal(item.span.innerHTML, undefined);
    }
});

test('help is session gated and uses bounded, streamer-specific finished history', () => {
    const page = read('help.php');
    const redirect = page.indexOf("header('Location: ../index.php')");
    assert.ok(redirect > 0 && redirect < page.indexOf('SELECT '));
    assert.ok(page.includes('q.streamers_id = ? AND q.status = ?'));
    assert.ok(page.includes("bind_param('is', $streamerId, $done)"));
    assert.ok(page.includes('ORDER BY q.modified DESC, q.id DESC LIMIT 20'));
    assert.ok(page.includes('count($rates) >= 3'));
    assert.ok(page.includes('$elapsed / $seconds'));
    assert.ok(page.includes("EncoderMonitor::getConfig()['queueStalledMinutes']"));
    assert.ok(page.includes('Not enough finished videos yet to estimate.'));
    assert.doesNotMatch(page, /\b(?:INSERT INTO|UPDATE SET|DELETE FROM|execRun)\b/i);
    const statuses = page.slice(page.indexOf('$statuses = ['), page.indexOf('];', page.indexOf('$statuses = [')));
    assert.deepEqual(Array.from(statuses.matchAll(/'([a-z]+)' => \[\$tr\('([A-Za-z]+)'\)/g), m => [m[1], m[2]]),
        ['Waiting', 'Downloading', 'Encoding', 'Transferring', 'Done', 'Failed'].map(name => [name.toLowerCase(), name]));
    assert.ok(page.includes("$esc($tr('What to do'))"));
});
