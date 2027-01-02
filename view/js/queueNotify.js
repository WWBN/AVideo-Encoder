(function () {
    'use strict';

    var Notification = window.Notification;
    var labels = window.QUEUE_NOTIFY_LABELS;
    if (!Notification || !labels || !['on', 'off', 'done', 'failed', 'blocked'].every(function (key) {
        return typeof labels[key] === 'string';
    })) {
        return;
    }

    function init() {
        if (document.getElementById('queueNotifyToggle')) {
            return;
        }
        var pane = document.getElementById('encoding');
        var root = pane || document.body;
        var statuses = new Map();
        var enabled = false;
        var pending = false;
        var frame = null;
        var button = document.createElement('button');
        button.type = 'button';
        button.id = 'queueNotifyToggle';
        button.className = 'btn btn-default btn-sm';
        var icon = document.createElement('i');
        icon.className = 'fas fa-bell';
        icon.setAttribute('aria-hidden', 'true');
        var text = document.createElement('span');
        button.appendChild(icon);
        button.appendChild(text);

        function render(permission) {
            button.disabled = permission === 'denied';
            button.title = button.disabled ? labels.blocked : '';
            button.setAttribute('aria-pressed', String(enabled));
            text.textContent = ' ' + (enabled ? labels.off : labels.on);
        }

        button.addEventListener('click', function () {
            if (pending) {
                return;
            }
            if (Notification.permission !== 'default') {
                enabled = Notification.permission === 'granted' && !enabled;
                render(Notification.permission);
                return;
            }
            pending = true;
            function finish(permission) {
                if (!pending) {
                    return;
                }
                pending = false;
                enabled = permission === 'granted';
                render(permission);
            }
            try {
                var request = Notification.requestPermission(finish);
                if (request && typeof request.then === 'function') {
                    request.then(finish, function () { finish(Notification.permission); });
                }
            } catch (error) {
                finish(Notification.permission);
            }
        });

        function notify(item, id, status) {
            var site = item.querySelector('.queue-item-site');
            var name = site ? site.textContent.trim() : '';
            var result = status === 'done' ? labels.done : labels.failed;
            var notification;
            try {
                notification = new Notification(result, {
                    body: name ? name + ' — ' + result : result,
                    tag: 'encoder-queue-' + id
                });
            } catch (error) {
                // Some mobile browsers expose the API but reject the constructor.
                return;
            }
            notification.onclick = function () {
                window.focus();
                var tab = document.querySelector('a[href="#encoding"]');
                if (tab) {
                    tab.click();
                }
                var current = document.getElementById('encodeProgress' + id);
                if (current) {
                    current.scrollIntoView({block: 'center'});
                }
                notification.close();
            };
        }

        function terminal(status) {
            return status === 'done' || status === 'error';
        }

        function scan() {
            frame = null;
            var items = root.querySelectorAll('.queue-item');
            if (!button.parentNode) {
                if (pane) {
                    pane.insertBefore(button, pane.firstChild);
                } else if (items.length) {
                    var parent = items[0].parentNode;
                    if (parent === root) {
                        root.insertBefore(button, items[0]);
                    } else {
                        parent.parentNode.insertBefore(button, parent);
                    }
                }
            }
            items.forEach(function (item) {
                var match = /^encodeProgress(\d+)$/.exec(item.id);
                var state = /(?:^|\s)queue-item-status-([a-z0-9_-]+)(?=\s|$)/.exec(item.className);
                if (!match || !state) {
                    return;
                }
                var id = match[1];
                var status = state[1];
                var previous = statuses.get(id);
                if (previous && !terminal(previous) && terminal(status) && enabled &&
                    Notification.permission === 'granted' && document.hidden) {
                    notify(item, id, status);
                }
                statuses.set(id, status);
            });
        }

        function schedule() {
            // Hidden tabs can suspend animation frames indefinitely.
            if (document.hidden) {
                if (frame !== null) {
                    window.cancelAnimationFrame(frame);
                }
                scan();
            } else if (frame === null) {
                frame = window.requestAnimationFrame(scan);
            }
        }

        render(Notification.permission);
        scan();
        var observer = new MutationObserver(schedule);
        observer.observe(root, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
        document.addEventListener('visibilitychange', schedule);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
