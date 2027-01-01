const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const php = read('view/monitorDashboard.php');
const css = read('view/css/monitor.css');

function between(source, start, end) {
    const first = source.indexOf(start);
    assert.ok(first >= 0, `Missing ${start}`);
    const last = source.indexOf(end, first + start.length);
    assert.ok(last > first, `Missing ${end}`);
    return source.slice(first + start.length, last);
}

test('only verified monitor counts can produce an idle state', () => {
    const guard = between(php, '$queueStatsAvailable = ', ';');
    assert.ok(guard.includes("($report['tablesMissing'] ?? true) === false"));
    for (const name of ['waiting', 'processing']) {
        assert.ok(guard.includes(`&& is_int($stats['${name}'] ?? null) && $stats['${name}'] >= 0`));
        assert.ok(php.includes(`$queueStatsAvailable ? intval($stats['${name}']) : '&ndash;'`));
    }
    assert.ok(php.includes('if (!Login::isAdmin()) {\n    return;'));
    assert.ok(php.indexOf('catch (\\Throwable $th)') < php.indexOf('$queueStatsAvailable ='));
});

test('the waiting card retains its age and stall warning around a single read-only summary', () => {
    const card = between(php, 'monitor-kpi monitor-kpi-waiting">', '</section>');
    const area = between(card, "Oldest for %s", 'if ($stalled)');
    assert.equal(php.split('class="monitor-maintenance"').length, 2);
    assert.ok(area.includes('if ($queueStatsAvailable) { ?>\n                <div class="monitor-maintenance">'));
    assert.doesNotMatch(area, /tabindex|<button|<form|<script|<input|href=|execRun|Encoder::run/);
    assert.ok(card.includes("$tr('Queue stalled')"));
    assert.ok(css.includes('.monitor-kpi-waiting .monitor-maintenance {'));
    const rule = between(css, '.monitor-kpi-waiting .monitor-maintenance {', '}');
    assert.ok(rule.includes('overflow-wrap: anywhere'));
    assert.ok(rule.includes('white-space: normal'));
    assert.doesNotMatch(rule, /animation|position: absolute|overflow: hidden/);
});

test('processing takes precedence over waiting and only two zero counts reach idle', () => {
    const block = between(php, '<div class="monitor-maintenance">', '</div>');
    const processing = between(block, "if ($stats['processing'] > 0) {", "} elseif ($stats['waiting'] > 0) {");
    const waiting = between(block, "} elseif ($stats['waiting'] > 0) {", '} else {');
    const idle = between(block, '} else {', '<?php } ?>');
    assert.ok(processing.includes("$esc($tr('Processing in progress'))"));
    assert.ok(processing.includes("$esc(sprintf($tr('%d processing, %d waiting'), intval($stats['processing']), intval($stats['waiting'])))"));
    assert.ok(waiting.includes("$esc($tr('Jobs waiting to start'))"));
    assert.ok(waiting.includes("$esc(sprintf($tr('%d waiting. Jobs may start automatically.'), intval($stats['waiting'])))"));
    assert.ok(idle.includes("$esc($tr('Queue idle'))"));
    assert.ok(idle.includes("$esc($tr('New uploads can start jobs.'))"));
    assert.equal(block.split('<strong ').length, 4);
    assert.doesNotMatch(block, /\$monitor\[|\$filterCounts|\$stats\['errors'\]|\$summary/);
});
