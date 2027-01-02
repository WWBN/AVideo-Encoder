(function () {
    'use strict';

    var labels = window.encoderDelayLabels;
    if (!window.fetch || !labels || !['busy', 'delayed', 'close'].every(function (key) {
        return typeof labels[key] === 'string';
    })) {
        return;
    }

    function init() {
        var upload = document.querySelector('#fileupload, .encoder-upload-panel, .fileupload-buttonbar');
        if (!upload || document.getElementById('queueDelayBanner')) {
            return;
        }
        var target = upload.closest('.tab-content') || upload.closest('form') || upload;
        var banner = document.createElement('div');
        var message = document.createElement('span');
        var close = document.createElement('button');
        var dismissed = false;
        var pending = false;
        banner.id = 'queueDelayBanner';
        banner.hidden = true;
        banner.setAttribute('role', 'status');
        banner.setAttribute('aria-live', 'polite');
        close.type = 'button';
        close.setAttribute('aria-label', labels.close);
        close.textContent = '×';
        close.addEventListener('click', function () {
            dismissed = true;
            banner.hidden = true;
        });
        banner.appendChild(message);
        banner.appendChild(close);
        target.parentNode.insertBefore(banner, target);

        function render(data) {
            if (!data || !['normal', 'busy', 'delayed'].includes(data.state) ||
                !Number.isSafeInteger(data.ahead) || data.ahead < 0) {
                return;
            }
            if (banner.getAttribute('data-state') !== data.state) {
                dismissed = false;
                banner.setAttribute('data-state', data.state);
            }
            if (data.state === 'normal' || dismissed) {
                banner.hidden = true;
                return;
            }
            var text = labels[data.state].replace('%d', String(data.ahead));
            if (message.textContent !== text) {
                message.textContent = text;
            }
            banner.hidden = false;
        }

        async function refresh() {
            if (document.hidden || pending) {
                return;
            }
            pending = true;
            try {
                var response = await window.fetch('view/queueDelayNotice.json.php', {credentials: 'same-origin'});
                if (response.ok) {
                    render(await response.json());
                }
            } catch (error) {
                // Keep the last notice until a successful refresh.
            } finally {
                pending = false;
            }
        }

        document.addEventListener('visibilitychange', refresh);
        window.setInterval(refresh, 30000);
        refresh();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
