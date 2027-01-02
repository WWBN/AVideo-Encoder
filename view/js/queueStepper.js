(function () {
    'use strict';

    var defaults = {
        progress: 'Video progress', download: 'Download', encode: 'Encode', transfer: 'Transfer',
        downloading: 'Downloading', encoding: 'Encoding', transferring: 'Transferring',
        done: 'Done', current: 'Current', pending: 'Pending', failed: 'Failed',
        renditions: 'Extra renditions may still appear.'
    };
    var labels = window.queueStepperLabels || {};
    var steps = ['download', 'encode', 'transfer'];
    var activeLabels = ['downloading', 'encoding', 'transferring'];

    function label(key) {
        return typeof labels[key] === 'string' && labels[key] ? labels[key] : defaults[key];
    }

    function createStepper(heading) {
        var list = document.createElement('ol');
        list.className = 'queue-stepper';
        // Safari can drop list semantics when CSS hides the list markers.
        list.setAttribute('role', 'list');
        list.setAttribute('aria-label', label('progress'));
        steps.forEach(function () {
            var step = document.createElement('li');
            var marker = document.createElement('span');
            marker.className = 'queue-step-marker';
            marker.setAttribute('aria-hidden', 'true');
            var name = document.createElement('span');
            name.className = 'queue-step-name';
            var state = document.createElement('span');
            state.className = 'sr-only';
            step.appendChild(marker);
            step.appendChild(name);
            step.appendChild(state);
            list.appendChild(step);
        });
        var note = document.createElement('small');
        note.className = 'queue-stepper-note text-muted';
        heading.insertAdjacentElement('afterend', list);
        list.insertAdjacentElement('afterend', note);
        return list;
    }

    function update(item) {
        var match = /(?:^|\s)queue-item-status-([a-z0-9_-]+)(?:\s|$)/i.exec(item.className);
        var status = match ? match[1].toLowerCase() : '';
        var list = item.querySelector('.queue-stepper');
        var current = 0;
        var failed = 0;
        var note = '';
        if (status === 'queue' || status === 'queued' || !status) {
            item.removeAttribute('data-last-step');
        } else if (status.indexOf('download') !== -1) {
            current = 1;
        } else if (status === 'encoding') {
            current = 2;
        } else if (status === 'transferring') {
            current = 3;
        } else if (/^(done|finished|complete|completed|success)$/.test(status)) {
            current = 4;
            note = label('renditions');
            item.removeAttribute('data-last-step');
        } else if (status === 'error' || status === 'failed') {
            var last = item.getAttribute('data-last-step');
            failed = /^[1-3]$/.test(last || '') ? Number(last) : 0;
            if (!failed) {
                note = label('failed');
            }
        } else if (list) {
            return;
        }
        if (current > 0 && current <= steps.length) {
            item.setAttribute('data-last-step', String(current));
        }
        if (!list) {
            var heading = item.querySelector('.queue-item-heading');
            if (!heading) {
                return;
            }
            list = createStepper(heading);
        }
        var key = current + '-' + failed + '-' + note;
        if (list.getAttribute('data-state') === key) {
            return;
        }
        list.setAttribute('data-state', key);
        steps.forEach(function (name, index) {
            var number = index + 1;
            var step = list.children[index];
            var state = 'pending';
            if (number === failed) {
                state = 'failed';
            } else if (number === current) {
                state = 'current';
            } else if (number < (failed || current)) {
                state = 'done';
            }
            step.className = 'is-' + state;
            if (state === 'current') {
                step.setAttribute('aria-current', 'step');
            } else {
                step.removeAttribute('aria-current');
            }
            step.children[0].textContent = state === 'done' ? '✓' : state === 'failed' ? '×' : String(number);
            step.children[1].textContent = label(state === 'current' ? activeLabels[index] : name);
            step.children[2].textContent = ' — ' + label(state);
        });
        list.nextElementSibling.textContent = note;
    }

    function start() {
        var root = document.getElementById('encoding') || document;
        var scheduled = false;
        function scan() {
            scheduled = false;
            root.querySelectorAll('.queue-item').forEach(update);
        }
        scan();
        var observer = new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                var item = change.target;
                if (change.type === 'attributes') {
                    // Background tabs can receive several polls before the next animation frame.
                    if (item.classList.contains('queue-item')) {
                        update(item);
                    }
                    return;
                }
                if (!scheduled) {
                    scheduled = true;
                    window.requestAnimationFrame(scan);
                }
            });
        });
        observer.observe(root, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
