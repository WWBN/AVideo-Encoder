const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Owner alerts column header includes the hidden-xs class", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<th scope=\"col\" class=\"hidden-xs\"><?php echo $esc($tr('Owner alerts')); ?></th>"));
});

test("Owner alerts job cell includes the hidden-xs class", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorDashboard.php"), 'utf8');
    assert.ok(source.includes("<td class=\"hidden-xs\">\n                                    <?php if (empty($job['alerts_sent']) && $result === '') { ?>"));
});
