const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view/js/queueStepper.js'), 'utf8');

class Element {
    constructor(tag) {
        this.tag = tag;
        this.className = '';
        this.children = [];
        this.attributes = new Map();
        this.textContent = '';
        this.classList = {contains: name => this.className.split(' ').includes(name)};
    }
    appendChild(child) {
        child.parent = this;
        this.children.push(child);
    }
    insertAdjacentElement(position, child) {
        assert.equal(position, 'afterend');
        child.parent = this.parent;
        const siblings = this.parent.children;
        siblings.splice(siblings.indexOf(this) + 1, 0, child);
    }
    get nextElementSibling() {
        return this.parent.children[this.parent.children.indexOf(this) + 1];
    }
    setAttribute(key, value) { this.attributes.set(key, String(value)); }
    getAttribute(key) { return this.attributes.get(key) ?? null; }
    removeAttribute(key) { this.attributes.delete(key); }
    querySelector(selector) {
        return this.children.find(child => child.classList.contains(selector.slice(1))) || null;
    }
}

function card(status) {
    const item = new Element('div');
    item.className = 'panel queue-item queue-item-status-' + status + ' other';
    const heading = new Element('div');
    heading.className = 'queue-item-heading';
    item.appendChild(heading);
    item.appendChild(new Element('div'));
    return item;
}

function mount(items, labels) {
    let notify;
    const frames = [];
    const root = {querySelectorAll(selector) {
        assert.equal(selector, '.queue-item');
        return items;
    }};
    const document = {
        readyState: 'complete',
        getElementById: id => id === 'encoding' ? root : null,
        createElement: tag => new Element(tag)
    };
    class MutationObserver {
        constructor(callback) { notify = callback; }
        observe(target, options) {
            assert.equal(target, root);
            assert.ok(options.childList && options.subtree && options.attributes);
            assert.ok(options.attributeFilter.includes('class'));
        }
    }
    const window = {queueStepperLabels: labels, requestAnimationFrame: fn => frames.push(fn)};
    vm.runInNewContext(source, {document, window, MutationObserver});
    function statusChange(item, status) {
        item.className = 'queue-item queue-item-status-' + status;
        notify([{type: 'attributes', target: item}]);
    }
    function refresh(item, status, beforeFrame) {
        notify([{type: 'childList', target: item}]);
        if (status !== undefined) statusChange(item, status);
        else notify([{type: 'childList', target: item}]);
        assert.equal(frames.length, 1);
        if (beforeFrame) beforeFrame();
        frames.shift()();
    }
    refresh.statusChange = statusChange;
    return refresh;
}

function verify(item, expected) {
    const list = item.children[1];
    assert.equal(list.tag, 'ol');
    assert.equal(list.className, 'queue-stepper');
    assert.equal(item.children.length, 4);
    assert.equal(list.children.length, 3);
    assert.deepEqual(list.children.map(step => step.className), expected.map(state => 'is-' + state));
    list.children.forEach((step, index) => {
        assert.equal(step.getAttribute('aria-current'), expected[index] === 'current' ? 'step' : null);
        assert.equal(step.children[0].getAttribute('aria-hidden'), 'true');
        assert.equal(step.children[2].className, 'sr-only');
        assert.ok(step.children[2].textContent.toLowerCase().endsWith(expected[index]));
    });
    return list.nextElementSibling.textContent;
}

const waiting = ['pending', 'pending', 'pending'];

test('separate polls without a paint retain the latest stage when a job fails', () => {
    const item = card('encoding');
    const refresh = mount([item]);
    verify(item, ['done', 'current', 'pending']);
    refresh.statusChange(item, 'transferring');
    refresh.statusChange(item, 'error');
    refresh(item);
    assert.equal(verify(item, ['done', 'done', 'failed']), '');
    assert.equal(item.getAttribute('data-last-step'), '3');
    refresh.statusChange(item, 'queue');
    refresh.statusChange(item, 'downloading');
    refresh.statusChange(item, 'error');
    refresh(item);
    assert.equal(verify(item, ['failed', 'pending', 'pending']), '');
});

test('retry clears a general failure note before an already scheduled frame', () => {
    const item = card('error');
    const refresh = mount([item]);
    assert.equal(verify(item, waiting), 'Failed');
    refresh(item, 'queue', () => {
        assert.equal(verify(item, waiting), '');
        assert.equal(item.getAttribute('data-last-step'), null);
    });
    assert.equal(verify(item, waiting), '');
});

test('observed stages advance, retain unknown states and clear failure history on retry', () => {
    const item = card('queue');
    const refresh = mount([item]);
    assert.equal(verify(item, waiting), '');
    for (const status of ['downloading', 'downloaded', 'pre-download']) {
        refresh(item, status);
        verify(item, ['current', 'pending', 'pending']);
    }
    refresh(item, 'encoding');
    verify(item, ['done', 'current', 'pending']);
    refresh(item, 'packing');
    verify(item, ['done', 'current', 'pending']);
    refresh(item, 'transferring');
    verify(item, ['done', 'done', 'current']);
    assert.equal(item.getAttribute('data-last-step'), '3');
    refresh(item, 'error');
    verify(item, ['done', 'done', 'failed']);
    assert.equal(item.children[1].children[2].children[0].textContent, '×');
    refresh(item, 'queue', () => {
        assert.equal(item.getAttribute('data-last-step'), null);
        assert.equal(verify(item, waiting), '');
    });
    refresh(item, 'error');
    assert.equal(verify(item, waiting), 'Failed');
});

test('initial failures avoid guessing and completion aliases show the rendition note', () => {
    const failed = card('error');
    const complete = card('done');
    const items = [failed, complete];
    const refresh = mount(items);
    assert.equal(verify(failed, waiting), 'Failed');
    for (const status of ['done', 'complete', 'finished']) {
        refresh(complete, status);
        assert.equal(verify(complete, ['done', 'done', 'done']), 'Extra renditions may still appear.');
    }
    const added = card('encoding');
    items.push(added);
    refresh(added);
    refresh(added, 'error');
    verify(added, ['done', 'failed', 'pending']);
    assert.equal(verify(failed, waiting), 'Failed');
    refresh(added, 'downloading');
    refresh(added, 'error');
    verify(added, ['failed', 'pending', 'pending']);
});

test('labels are plain text and incomplete translations fall back to English', () => {
    const item = card('queue');
    const refresh = mount([item], {download: '<b>Baixar</b>', progress: 'Progresso', encode: 42, renditions: 'Mais versões podem aparecer.'});
    const list = item.children[1];
    assert.equal(list.getAttribute('aria-label'), 'Progresso');
    assert.equal(list.children[0].children[1].textContent, '<b>Baixar</b>');
    assert.equal(list.children[1].children[1].textContent, 'Encode');
    refresh(item, 'done');
    assert.equal(list.nextElementSibling.textContent, 'Mais versões podem aparecer.');
});
