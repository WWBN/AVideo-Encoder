const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const src = fs.readFileSync(path.join(__dirname, '..', 'view', 'index.php'), 'utf8');
const start = src.indexOf('var originalTitle');
const end = src.indexOf('function updateQueueSummary(queueList)');

function makeContext(title) {
  const ctx = { document: { title: title }, queueSummaryLabels: { done: 'Done' } };
  vm.createContext(ctx);
  vm.runInContext(src.slice(start, end), ctx);
  return ctx;
}

test('tab title follows the queue', () => {
  assert.ok(start > -1 && end > start);
  const ctx = makeContext('Encoder');
  ctx.updateTabTitle([{ id: 1, status: 'queue' }, { id: 2, status: 'encoding', progress: 50 }, { id: 3, status: 'error' }]);
  assert.equal(ctx.document.title, '25% \u00b7 Encoder');
  ctx.updateTabTitle([{ id: 2, status: 'done' }]);
  assert.equal(ctx.document.title, '\u2714 Done \u00b7 Encoder');
  ctx.updateTabTitle([]);
  assert.equal(ctx.document.title, 'Encoder');
  ctx.updateTabTitle([{ id: 4, status: 'done' }]);
  assert.equal(ctx.document.title, 'Encoder');
});

test('progress is clamped and failed items are ignored', () => {
  const ctx = makeContext('Encoder');
  ctx.updateTabTitle([{ id: 1, status: 'encoding', progress: 250 }, { id: 2, status: 'error', progress: 0 }]);
  assert.equal(ctx.document.title, '100% \u00b7 Encoder');
  ctx.updateTabTitle(null);
  assert.equal(ctx.document.title, 'Encoder');
});

test('script loads without a document', () => {
  const ctx = { queueSummaryLabels: { done: 'Done' } };
  vm.createContext(ctx);
  assert.doesNotThrow(() => vm.runInContext(src.slice(start, end), ctx));
});
