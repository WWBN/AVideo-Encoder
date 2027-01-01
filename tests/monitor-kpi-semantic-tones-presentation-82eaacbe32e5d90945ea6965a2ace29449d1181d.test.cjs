const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Waiting card declares a decorative warning edge", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<section class=\"panel panel-default monitor-kpi monitor-kpi-waiting\">\n            <span class=\"monitor-kpi-edge text-warning\" aria-hidden=\"true\"></span>\n            <p class=\"version-eyebrow text-muted\"><i class=\"fas fa-hourglass-half\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Waiting')); ?></p>"));
});

test("Processing card declares a decorative information edge", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<section class=\"panel panel-default monitor-kpi monitor-kpi-processing\">\n            <span class=\"monitor-kpi-edge text-info\" aria-hidden=\"true\"></span>\n            <p class=\"version-eyebrow text-muted\"><i class=\"fas fa-cog\" aria-hidden=\"true\"></i> <?php echo $esc($tr('Processing')); ?></p>"));
});

test("KPI edges and danger value pseudo-elements use a three-pixel currentColor top border", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-kpi-edge,\n.monitor-kpi > .monitor-kpi-value.text-danger::before {\n    position: absolute;\n    inset: -1px;\n    border-top: 3px solid currentColor;\n    border-radius: var(--version-radius, 22px);\n    pointer-events: none;\n}"));
});

test("Danger KPI values declare a generated edge", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-kpi > .monitor-kpi-value.text-danger::before {\n    content: \"\";\n}"));
});

test("Waiting card CSS suppresses the warning edge for a danger value", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-kpi-waiting:has(> .monitor-kpi-value.text-danger) > .monitor-kpi-edge {\n    display: none;\n}"));
});

test("KPI cards establish the positioning context for their edges", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/css/monitor.css"), 'utf8');
    assert.ok(source.includes(".monitor-kpi {\n    position: relative;\n    display: flex;"));
});
