const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');

test('the stalled classification controls both the worker warning and action', () => {
  const source = read('view/monitorDashboard.php');
  const start = source.indexOf("if ($jobGroup($job) === 'stalled')");
  assert.ok(start >= 0);
  const block = source.slice(start, source.indexOf('<?php } ?>', start));
  assert.ok(block.includes('Worker process not found'));
  assert.ok(block.includes('monitor-requeue'));
  assert.ok(block.includes('data-id="<?php echo $jobId; ?>"'));
  assert.ok(block.includes("$esc(sprintf($tr('Requeue job %d'), $jobId))"));
});

test('endpoint checks the locked job before saving', () => {
  const source = read('view/monitorRequeue.json.php');
  let previous = -1;
  for (const part of ['!Login::isAdmin()', "!== 'POST'", '!isEncoderAdminCSRFTokenValid()', 'FILTER_VALIDATE_INT', 'FOR UPDATE', 'new Encoder($id)', '!== EncoderMonitor::GROUP_PROCESSING', 'EncoderMonitor::isWorkerGone($job) !== true', 'setStatus(Encoder::STATUS_QUEUE, false)', '$encoder->save()', '$db->commit()']) {
    const index = source.indexOf(part);
    assert.ok(index > previous, part);
    previous = index;
  }
});

function harness() {
  const source = read('view/monitorTab.php');
  const start = source.indexOf("$(document).on('click', '#monitor .monitor-requeue'");
  assert.ok(start >= 0, 'Missing delegated Requeue handler');
  const closing = '\n    });';
  const end = source.indexOf(closing, start);
  assert.ok(end > start, 'Missing end of Requeue handler');
  const document = {body: {}, getElementById: () => heading};
  const heading = {focus() { document.activeElement = this; }};
  const button = {dataset: {id: '17'}, disabled: false, focus() { document.activeElement = this; }};
  button.focus();
  const notices = [];
  let click;
  let request;
  let refreshes = 0;
  function deferred() {
    return {
      done(fn) { this.resolve = fn; return this; },
      fail(fn) { this.reject = fn; return this; }
    };
  }
  const post = deferred();
  const reload = deferred();
  function $() {
    return {
      on(event, selector, fn) {
        assert.equal(event, 'click');
        assert.equal(selector, '#monitor .monitor-requeue');
        click = fn;
      },
      text() {},
      prop(name, value) {
        assert.equal(name, 'disabled');
        button.disabled = value;
        if (value) document.activeElement = document.body;
      }
    };
  }
  $.ajax = options => { request = options; return post; };
  const context = {
    $, document, loading: false, retrying: false, isOpen: () => true,
    dismissToken: 'fixture', requeueURL: '/requeue', requeueDone: 'Job requeued',
    requeueFailed: 'Refused', failedText: 'Refresh failed',
    retryNotice: (message, error) => notices.push([message, error]),
    refresh(manual) {
      assert.equal(manual, false);
      assert.equal(context.retrying, false);
      refreshes++;
      return reload;
    }
  };
  vm.runInNewContext(source.slice(start, end + closing.length), context);
  assert.equal(typeof click, 'function');
  return {context, button, heading, document, notices, post, reload,
    click: () => click.call(button), request: () => request, refreshes: () => refreshes};
}

test('requeue waits for the refresh and returns focus to the jobs heading', () => {
  const h = harness();
  h.context.loading = true;
  h.click();
  assert.equal(h.request(), undefined);
  h.context.loading = false;
  h.click();
  assert.equal(h.request().url, '/requeue');
  assert.equal(h.request().type, 'POST');
  assert.equal(h.request().data.id, 17);
  assert.equal(h.request().data.csrfToken, 'fixture');
  assert.equal(h.button.disabled, true);
  assert.equal(h.context.retrying, true);
  h.post.resolve({error: false, id: 17, status: 'queue'});
  assert.equal(h.refreshes(), 1);
  assert.deepEqual(h.notices, []);
  h.reload.resolve();
  assert.deepEqual(h.notices, [['Job requeued', false]]);
  assert.equal(h.document.activeElement, h.heading);
});

test('a refused request restores the button and focus without refreshing', () => {
  const h = harness();
  h.click();
  h.post.reject({responseJSON: {msg: 'Worker still running'}});
  assert.equal(h.button.disabled, false);
  assert.equal(h.context.retrying, false);
  assert.equal(h.document.activeElement, h.button);
  assert.equal(h.refreshes(), 0);
  assert.deepEqual(h.notices, [['Worker still running', true]]);
});

test('a failed refresh is distinguished from a failed write', () => {
  const h = harness();
  h.click();
  h.post.resolve({error: false, id: 17, status: 'queue'});
  h.reload.reject();
  assert.deepEqual(h.notices, [['Job requeued. Refresh failed', true]]);
});
