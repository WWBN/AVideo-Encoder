(function ($) {
    'use strict';

    var labels = window.encoderMoveFrontLabels;
    if (!$ || !labels || !window.encoderMoveFrontURL || !window.encoderMoveFrontToken) {
        return;
    }

    var pending = Object.create(null);
    var jobs = Object.create(null);
    var focusedId = null;
    var root;
    var phone = window.matchMedia && window.matchMedia('(max-width: 767px), (pointer: coarse)');

    function waitingId(item) {
        var match = /^encodeProgress([1-9][0-9]*)$/.exec(item.id);
        return match && item.classList.contains('queue-item-status-queue') ? match[1] : null;
    }

    function position(item, id) {
        var badge = item.querySelector('.queue-position');
        if (!id || !badge || badge.style.display === 'none') {
            return 0;
        }
        var job = jobs[id];
        if (job) {
            return Number(job.queue_position) || 0;
        }
        var numbers = badge.textContent.match(/\d+/g);
        return numbers && numbers.length >= 2 ? Number(numbers[0]) : 0;
    }

    function showPriority(item, value) {
        var label = item.querySelector('.label-priority');
        var number = value == null ? 0 : Number(value);
        if (!label || !Number.isSafeInteger(number) || number < 0 || label.textContent.trim() === String(number)) {
            return;
        }
        $(label).empty().append('<i class="fas fa-flag" aria-hidden="true"></i> ')
            .append(document.createTextNode(String(number)));
    }

    function syncButtons() {
        if (!root) {
            return;
        }
        var waiting = [];
        root.querySelectorAll('.queue-item').forEach(function (item) {
            var id = waitingId(item);
            var rank = position(item, id);
            var heading = item.querySelector('.queue-item-heading');
            if (!heading) {
                return;
            }
            var button = heading.querySelector('.queue-move-front-btn');
            var job = jobs[id];
            if (rank > 0) {
                waiting.push({item: item, rank: rank});
                // Existing cards can retain the priority from their first render.
                if (job) {
                    showPriority(item, job.priority != null ? job.priority : job.streamer_priority);
                }
            }
            if (rank <= 1) {
                if (button) {
                    button.remove();
                }
                if (id && focusedId === id && rank === 1) {
                    focusedId = null;
                }
                return;
            }
            if (!button) {
                button = $('<button type="button" class="btn btn-default btn-xs queue-move-front-btn">')
                    .attr('aria-describedby', 'queueItemStage' + id)
                    .append('<i class="fas fa-angle-double-up" aria-hidden="true"></i> ')
                    .append(document.createTextNode(labels.move)).appendTo(heading)[0];
            }
            var site = heading.querySelector('.queue-item-site');
            var title = (job && job.title) || (site && site.textContent.trim()) || id;
            button.setAttribute('aria-label', labels.move + ' — ' + title);
            button.classList.toggle('btn-xs', !(phone && phone.matches));
            button.disabled = !!pending[id];
        });

        // status.php ranks waiting jobs without changing the response order.
        // Keep all other cards in their original slots.
        var sorted = waiting.slice().sort(function (a, b) { return a.rank - b.rank; });
        var active = document.activeElement;
        var slots = waiting.map(function (entry, index) {
            if (entry === sorted[index]) {
                return null;
            }
            var slot = document.createComment('queue');
            entry.item.parentNode.replaceChild(slot, entry.item);
            return slot;
        });
        slots.forEach(function (slot, index) {
            if (slot) {
                slot.parentNode.replaceChild(sorted[index].item, slot);
            }
        });
        // Detaching a card also blurs its links and other queue buttons.
        if (active && active !== document.body && document.activeElement === document.body) {
            active.focus({preventScroll: true});
        }
        if (focusedId && document.activeElement === document.body) {
            var replacement = root.querySelector('#encodeProgress' + focusedId + ' .queue-move-front-btn');
            if (replacement && !replacement.disabled) {
                replacement.focus({preventScroll: true});
            }
        }
    }

    function applyStatus(data) {
        if (typeof data === 'string') {
            try {
                data = JSON.parse(data);
            } catch (error) {
                return;
            }
        }
        if (!data || !data.queue_list || typeof data.queue_list !== 'object') {
            return;
        }
        jobs = Object.create(null);
        Object.keys(data.queue_list).forEach(function (key) {
            var job = data.queue_list[key];
            if (job && /^[1-9]\d*$/.test(String(job.id))) {
                jobs[job.id] = job;
            }
        });
        syncButtons();
    }

    $(document).on('ajaxSuccess', function (event, xhr, settings, data) {
        if (/(^|\/)status\.php(?:\?|$)/.test(settings.url)) {
            applyStatus(data);
        }
    });

    $(function () {
        root = document.getElementById('encoding');
        if (!root) {
            return;
        }
        syncButtons();
        new MutationObserver(syncButtons).observe(root, {
            childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['class', 'id']
        });
        if (phone && phone.addEventListener) {
            phone.addEventListener('change', syncButtons);
        }
    });

    $(document).on('focusin', function (event) {
        var item = $(event.target).closest('.queue-item')[0];
        focusedId = item && $(event.target).hasClass('queue-move-front-btn') ? waitingId(item) : null;
    });

    $(document).on('pointerdown', function (event) {
        if (focusedId && !$(event.target).closest('.queue-move-front-btn').length) {
            focusedId = null;
        }
    });

    function notify(message, error) {
        if (!error && typeof $.toast === 'function') {
            $.toast({text: $('<span>').text(message).html(), icon: 'success', showHideTransition: 'plain'});
        } else if (typeof window.swal === 'function') {
            window.swal({text: message, icon: error ? 'error' : 'success'});
        } else {
            window.alert(message);
        }
    }

    $(document).on('click', '.queue-move-front-btn', function () {
        var item = $(this).closest('.queue-item')[0];
        var id = item && waitingId(item);
        if (!id || position(item, id) <= 1 || pending[id] || this.disabled) {
            return;
        }
        pending[id] = true;
        this.disabled = true;

        function failed(response) {
            delete pending[id];
            syncButtons();
            notify(response && typeof response.msg === 'string' && response.msg ? response.msg : labels.error, true);
        }

        $.ajax({
            url: window.encoderMoveFrontURL,
            type: 'POST',
            dataType: 'json',
            data: {id: id, csrfToken: window.encoderMoveFrontToken}
        }).done(function (response) {
            if (!response || response.error !== false || String(response.id) !== id) {
                failed(response);
                return;
            }
            delete pending[id];
            if (response.priority != null) {
                if (jobs[id]) {
                    jobs[id].priority = response.priority;
                }
                showPriority(item, response.priority);
            }
            if (typeof window.refreshQueue === 'function') {
                window.refreshQueue();
            }
            if (response.already) {
                syncButtons();
            }
            notify(response.already ? labels.already : labels.moved, false);
        }).fail(function (xhr) {
            failed(xhr.responseJSON);
        });
    });
})(window.jQuery);
