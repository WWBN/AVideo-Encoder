(function ($) {
    'use strict';

    var labels = window.encoderCancelLabels;
    if (!$ || !labels || !window.encoderCancelURL) {
        return;
    }

    var pending = Object.create(null);

    function waitingId(item) {
        var match = /^encodeProgress([1-9][0-9]*)$/.exec(item.attr('id') || '');
        return match && item.hasClass('queue-item-status-queue') ? match[1] : null;
    }

    function updateButton() {
        var item = $(this);
        var id = waitingId(item);
        var heading = item.find('.queue-item-heading');
        var button = heading.find('.queue-cancel-btn');
        if (!id) {
            button.remove();
            return;
        }
        if (!button.length) {
            button = $('<button type="button" class="btn btn-xs btn-default queue-cancel-btn">')
                .attr('aria-label', labels.cancel)
                .attr('aria-describedby', 'queueItemStage' + id)
                .append('<i class="fas fa-times" aria-hidden="true"></i> ')
                .append(document.createTextNode(labels.cancel))
                .appendTo(heading);
        }
        button.prop('disabled', !!pending[id]);
    }

    $(function () {
        var root = document.getElementById('encoding') || document.body;
        function syncButtons() {
            $(root).find('.queue-item').each(updateButton);
        }
        syncButtons();
        var observer = new MutationObserver(syncButtons);
        observer.observe(root, {childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'id']});
    });

    $(document).on('click', '.queue-cancel-btn', function () {
        var button = $(this);
        var item = button.closest('.queue-item');
        var id = waitingId(item);
        if (!id || pending[id] || button.prop('disabled') || !window.confirm(labels.confirm)) {
            return;
        }
        pending[id] = true;
        button.prop('disabled', true);

        function failed(response) {
            delete pending[id];
            $('#encodeProgress' + id).find('.queue-cancel-btn').prop('disabled', false);
            var message = response && typeof response.msg === 'string' && response.msg ? response.msg : labels.error;
            if (typeof window.swal === 'function') {
                window.swal({text: message, icon: 'error'});
            } else {
                window.alert(message);
            }
        }

        $.ajax({
            url: window.encoderCancelURL,
            type: 'POST',
            dataType: 'json',
            data: {id: id}
        }).done(function (response) {
            if (!response || response.error !== false || String(response.id) !== id) {
                failed(response);
                return;
            }
            var current = $('#encodeProgress' + id);
            var timer;
            function finish(event) {
                if (event && event.target !== current[0]) {
                    return;
                }
                window.clearTimeout(timer);
                delete pending[id];
                $('#encodeProgress' + id).remove();
                // Normal queue polling also redraws positions on pages without a refresh hook.
                if (typeof window.refreshQueue === 'function') {
                    window.refreshQueue();
                }
            }
            if (!current.length || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
                finish();
                return;
            }
            current.removeClass('animate__fadeInUp').css('animation-duration', '400ms')
                .on('animationend.queueCancel', finish).addClass('animate__animated animate__fadeOut');
            timer = window.setTimeout(finish, 600);
        }).fail(function (xhr) {
            failed(xhr.responseJSON);
        });
    });
})(window.jQuery);
