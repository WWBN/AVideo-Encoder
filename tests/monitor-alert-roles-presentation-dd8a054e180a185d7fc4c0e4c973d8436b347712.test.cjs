const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Missing PHP extensions notice has the alert role", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<div class=\"alert alert-danger encoderPHPRequirements\" role=\"alert\">"));
});

test("Database update warning has the status role", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<div class=\"alert alert-warning\" id=\"encoderMonitorStatus\" role=\"status\">"));
});

test("Stopped or failed cron notice has the alert role", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<div class=\"alert alert-danger\" id=\"encoderMonitorStatus\" role=\"alert\">"));
});

test("Alert delivery warning has the status role", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<div class=\"alert alert-warning encoder-monitor-delivery-notice\" role=\"status\">"));
});
