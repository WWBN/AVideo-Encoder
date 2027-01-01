(function ($) {
    'use strict';

    var labels = window.encoderStalledLabels;
    if (!$ || !labels || typeof labels.stalled !== 'string' || typeof labels.elapsed !== 'string') {
        return;
    }

    function percentage(progress) {
        if (progress.classList.contains('stage-pending')) {
            return null;
        }
        var badge = progress.querySelector('.progress-completed .badge');
        var bar = progress.querySelector('.progress-bar');
        var value = badge ? badge.textContent : bar && bar.getAttribute('aria-valuenow');
        var match = /^([0-9]+(?:\.[0-9]+)?)\s*%?$/.exec((value || '').trim());
        return match && Number(match[1]) <= 100 ? Number(match[1]) : null;
    }

    function clearWarning(item) {
        item.classList.remove('queue-item-stalled');
        $(item).find('.encoder-stalled-badge, .encoder-stalled-line').remove();
    }

    function showWarning(item, progress, minutes) {
        if (!item.classList.contains('queue-item-stalled')) {
            item.classList.add('queue-item-stalled');
        }
        var badge = $(item).find('.encoder-stalled-badge');
        if (!badge.length) {
            badge = $('<span class="label label-warning encoder-stalled-badge">')
                .text(labels.stalled).insertAfter(progress);
        }
        var line = $(item).find('.encoder-stalled-line');
        if (!line.length) {
            line = $('<small class="encoder-stalled-line text-warning" role="status" aria-live="polite">')
                .insertAfter(badge);
        }
        var message = labels.elapsed.replace('%d', String(minutes));
        if (line.text() !== message) {
            line.text(message);
        }
    }

    $(function () {
        var root = document.getElementById('encoding');
        if (!root) {
            return;
        }
        var tracked = new Map();

        function scan() {
            var now = Date.now();
            var seconds = window.encoderStalledConfig && window.encoderStalledConfig.seconds;
            var threshold = Number.isFinite(seconds) && seconds > 0 ? seconds * 1000 : 300000;
            var active = new Map();
            root.querySelectorAll('.queue-item').forEach(function (item) {
                var progress = item.querySelector('[id^="encodingProgress"]');
                var match = progress && /^encodingProgress([1-9][0-9]*)$/.exec(progress.id);
                var inactive = Array.from(item.classList).some(function (name) {
                    return name.indexOf('queue-item-status-') === 0 && name !== 'queue-item-status-encoding';
                });
                var percent = match && !inactive ? percentage(progress) : null;
                var elapsed = 0;
                if (percent !== null) {
                    var id = match[1];
                    var previous = tracked.get(id);
                    if (!previous || previous.percent !== percent || now < previous.changedAt) {
                        previous = {percent: percent, changedAt: now};
                    }
                    active.set(id, previous);
                    elapsed = now - previous.changedAt;
                }
                if (elapsed >= threshold) {
                    showWarning(item, progress, Math.floor(elapsed / 60000));
                } else if (item.classList.contains('queue-item-stalled') || item.querySelector('.encoder-stalled-badge, .encoder-stalled-line')) {
                    clearWarning(item);
                }
            });
            tracked = active;
        }

        scan();
        var observer = new MutationObserver(scan);
        observer.observe(root, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['class', 'id', 'aria-valuenow']
        });
        window.setInterval(scan, 30000);
    });
})(window.jQuery);
