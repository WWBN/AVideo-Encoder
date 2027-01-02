const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("PHP installation command declares wrapping and horizontal overflow styles", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<pre style=\"margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;\"><?php echo htmlspecialchars($phpProblem['installCommand'], ENT_QUOTES, 'UTF-8'); ?></pre>"));
});

test("Extension enable command declares wrapping and horizontal overflow styles", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<pre style=\"margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;\"><?php echo htmlspecialchars($phpProblem['enableCommand'], ENT_QUOTES, 'UTF-8'); ?></pre>"));
});

test("Apache restart command declares wrapping and horizontal overflow styles", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<pre style=\"margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;\">sudo systemctl restart apache2</pre>"));
});

test("Monitor error message declares a width-limited inline block with wrapping and horizontal overflow", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<code style=\"display: inline-block; box-sizing: border-box; white-space: normal; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;\"><?php echo htmlspecialchars($monitorReport['lastError']['message'], ENT_QUOTES, 'UTF-8'); ?></code>"));
});

test("Monitor cron installation command declares wrapping and horizontal overflow styles", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/monitorStatus.php"), 'utf8');
    assert.ok(source.includes("<pre style=\"margin: 5px 0; white-space: pre-wrap; overflow-wrap: anywhere; max-width: 100%; overflow-x: auto;\"><?php echo htmlspecialchars($monitorInstall, ENT_QUOTES, 'UTF-8'); ?></pre>"));
});
