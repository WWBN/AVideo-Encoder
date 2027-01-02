const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', file), 'utf8');

test('public health response uses only the dashboard aggregates', () => {
    const php = read('health.json.php');
    assert.ok(php.includes('EncoderMonitor::getDashboardData(1)'));
    assert.ok(!php.includes('Login::isAdmin'));
    assert.ok(!php.includes('EncoderMonitor::run('));
    assert.ok(!php.includes("['jobs']"));
    assert.ok(php.includes("['config']['heartbeatStaleMinutes']"));
    assert.ok(php.includes("!$report['tablesMissing'] && $age >= 0 && $age < $staleMinutes"));
    for (const condition of ["!empty($monitor['systemChecks'])", "!empty($report['lastError'])", "$stats['errors'] > 0", "!empty($report['streamerIssues'])"]) {
        assert.ok(php.includes(condition), condition);
    }
    const start = php.lastIndexOf('$healthResponse = [');
    const end = php.indexOf('];', start);
    assert.ok(start >= 0 && end > start);
    const fields = php.slice(start, end).split('\n').slice(1).map(line => line.trim()).filter(Boolean);
    assert.deepEqual(fields, [
        "'status' => $status,",
        "'minutesSinceLastRun' => $age < 0 ? null : intval($age),",
        "'waiting' => intval($stats['waiting']),",
        "'processing' => intval($stats['processing']),"
    ]);
    assert.ok(php.includes("$status === 'stopped' ? 503 : 200"));
    assert.ok(php.includes("$healthMethod !== 'HEAD'"));
    assert.ok(php.includes('echo json_encode($healthResponse)'));
    for (const header of ['Content-Type: application/json', 'Cache-Control: no-store', 'X-Robots-Tag: noindex', 'Allow: GET, HEAD']) {
        assert.ok(php.includes(header));
    }
});

test('the refreshed dashboard supplies the same escaped address to the input and delegated copy handler', async () => {
    const dashboard = read('monitorDashboard.php');
    const start = dashboard.indexOf('<div class="monitor-health-link">');
    const end = dashboard.indexOf('</div>', start);
    assert.ok(start > dashboard.indexOf('if (!Login::isAdmin())') && end > start);
    const block = dashboard.slice(start, end);
    assert.ok(dashboard.includes("$monitorHealthURL = $global['webSiteRootURL'] . 'view/health.json.php'"));
    assert.ok(block.includes('for="monitorHealthURL"'));
    assert.ok(block.includes('id="monitorHealthURL"'));
    assert.ok(block.includes('readonly value="<?php echo $esc($monitorHealthURL); ?>"'));
    assert.ok(block.includes('data-monitor-copy="<?php echo $esc($monitorHealthURL); ?>"'));
    assert.ok(block.includes('type="button"'));
    const tab = read('monitorTab.php');
    const handlerStart = tab.indexOf("$(document).on('click', '[data-monitor-copy]'");
    const handlerEnd = tab.indexOf('\n    });', handlerStart);
    assert.ok(handlerStart >= 0 && handlerEnd > handlerStart);
    const handler = tab.slice(handlerStart, handlerEnd + '\n    });'.length);
    const address = 'https://example.test/encoder/view/health.json.php';
    const button = {attr: key => key === 'data-monitor-copy' ? address : undefined};
    const document = {};
    let click;
    let copied;
    let notice;
    const context = {
        document,
        $: target => target === document ? {on(event, selector, fn) {
            assert.equal(event, 'click');
            assert.equal(selector, '[data-monitor-copy]');
            click = fn;
        }} : target,
        navigator: {clipboard: {writeText: async value => { copied = value; }}},
        window: {isSecureContext: true, avideoToastSuccess: value => { notice = value; }},
        copiedText: 'Copied',
        copyToClipboard: value => { copied = value; }
    };
    vm.runInNewContext(handler, context);
    click.call(button);
    await Promise.resolve();
    assert.equal(copied, address);
    assert.equal(notice, 'Copied');
    copied = undefined;
    context.window.isSecureContext = false;
    click.call(button);
    assert.equal(copied, address);
});
