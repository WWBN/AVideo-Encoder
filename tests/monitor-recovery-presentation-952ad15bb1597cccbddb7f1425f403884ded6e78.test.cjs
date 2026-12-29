const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("The conditional queue stall badge includes a decorative warning triangle", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<?php if ($stalled) { ?><span class=\"version-pill text-danger monitor-stall\"><i class=\"fas fa-exclamation-triangle\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Queue stalled')); ?></span>"));
});

test("The automatic retry indicator pairs a retry icon with the translated attempt count", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<small class=\"text-info monitor-retry\"><i class=\"fas fa-redo-alt\" aria-hidden=\"true\"></i> <?php echo $esc(sprintf($tr('Retrying automatically (%d/%d)'), $job['retry_count'], Encoder::MAX_AUTO_RETRIES)); ?></small>"));
});

test("The missing worker indicator includes a decorative warning triangle", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<small class=\"text-danger monitor-stall\"><i class=\"fas fa-exclamation-triangle\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Worker process not found')); ?></small>"));
});

test("The retried errors summary pairs its retry icon with the existing count", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<dt><i class=\"fas fa-redo-alt fa-fw\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Errors retried')); ?></dt><dd><?php echo intval($summary['requeuedTransient']); ?></dd>"));
});

test("The requeued workers summary pairs its recovery icon with the existing count", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<dt><i class=\"fas fa-sync-alt fa-fw\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Dead workers requeued')); ?></dt><dd><?php echo intval($summary['workersRequeued']); ?></dd>"));
});

test("The failed workers summary uses a distinct failure icon", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<dt><i class=\"fas fa-times-circle fa-fw\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Dead workers failed')); ?></dt>"));
});

test("The queue start summary retains its translated yes or no value beside the play icon", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<dt><i class=\"fas fa-play-circle fa-fw\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Queue started')); ?></dt><dd><?php echo $esc(!empty($summary['queueStarted']) ? $tr('Yes') : $tr('No')); ?></dd>"));
});

test("The queue stall badge declares a theme-colored outline and width limit", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-kpi .monitor-stall {\n    max-width: 100%;\n    border: 1px solid currentColor;\n}"));
});

test("Job indicators declare a solid stall border and a dashed retry border", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-table .monitor-stall,\n.monitor-table .monitor-retry {\n    margin-top: 4px;\n    padding-inline-start: 6px;\n    border-inline-start: 3px solid currentColor;\n}\n\n.monitor-table .monitor-retry {\n    border-inline-start-style: dashed;\n}"));
});

test("Stall and retry indicators declare bold text and allow long labels to wrap", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-dashboard .monitor-stall,\n.monitor-dashboard .monitor-retry {\n    font-weight: 700;\n    white-space: normal;\n    overflow-wrap: anywhere;\n}"));
});
