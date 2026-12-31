const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..', 'view', 'mini-upload-form');
const script = fs.readFileSync(path.join(root, 'assets', 'js', 'script.js'), 'utf8');
const BUSY = 'The server is busy or out of memory right now. Wait a minute and press Retry.';

function load(win) {
  const $ = function () { return { length: 0 }; };
  $.trim = (s) => String(s).trim();
  const ctx = { $, window: win, acceptFileTypes: /(\.|\/)(mp4|mov)$/i };
  vm.createContext(ctx);
  vm.runInContext(script, ctx);
  return ctx;
}

test('explainUpload gives plain defaults without page text', () => {
  const c = load({});
  const f = { name: 'clip.mp4', size: 10 };
  assert.equal(typeof c.explainUpload, 'function');
  assert.equal(c.explainUpload({ status: 503, responseText: '' }, 'error', null, f), BUSY);
  assert.match(c.explainUpload({ status: 0 }, 'error', null, f), /connection was lost/);
  assert.match(c.explainUpload({ status: 413 }, 'error', null, f), /too large/);
  assert.match(c.explainUpload({ status: 409 }, 'error', null, f), /already being processed/);
  assert.match(c.explainUpload(null, 'error', null, { name: 'a.xyz', size: 1 }), /mp4, mov/);
  assert.match(c.explainUpload({ status: 500 }, 'error', null, f), /upload failed/);
});

test('oversize file gets the too large message with the limit', () => {
  const c = load({ streamerMaxFileSize: 5 * 1048576 });
  const msg = c.explainUpload(null, 'error', null, { name: 'a.mp4', size: 6 * 1048576 });
  assert.match(msg, /too large/);
  assert.match(msg, /5 MB/);
});

test('translated page text overrides defaults', () => {
  const c = load({ uploadErrorText: { busy: 'Custom busy.' } });
  assert.equal(c.explainUpload({ status: 503 }, 'error', null, { name: 'a.mp4', size: 1 }), 'Custom busy.');
});

test('add callback refuses oversize files before sending', () => {
  const i = script.indexOf('var maxSize');
  assert.ok(i > -1);
  const j = script.indexOf('data.submit();', i);
  const block = script.slice(i, j);
  assert.ok(block.indexOf('showUploadError(data') > -1 && block.indexOf('return;') > -1);
});

test('markup and styles carry the retry feature', () => {
  const css = fs.readFileSync(path.join(root, 'assets', 'css', 'style.css'), 'utf8');
  for (const s of ['upload-error-msg', 'upload-retry', 'role="alert"', BUSY]) {
    assert.ok(script.indexOf(s) > -1, s);
  }
  assert.ok(css.indexOf('.upload-retry') > -1 && css.indexOf('focus-visible') > -1);
  const php = fs.readFileSync(path.join(root, 'form.php'), 'utf8');
  assert.ok(php.indexOf('window.uploadErrorText') > -1);
});
