(function ($) {
    'use strict';

    var labels = window.encoderRetryLabels;
    if (!$ || !labels || !window.encoderRetryURL) {
        return;
    }

    // Queue cards are inserted from a static HTML template during polling.
    function labelButtons(root) {
        $(root).find('.queue-retry').addBack('.queue-retry').each(function () {
            $(this).attr('aria-label', labels.retry).find('.queue-retry-label').text(labels.retry);
        });
    }

    $(function () {
        labelButtons(document);
        var observer = new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                change.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) {
                        labelButtons(node);
                    }
                });
            });
        });
        observer.observe(document.getElementById('encoding') || document.body, {childList: true, subtree: true});
    });

    $(document).on('click', '.queue-retry', function () {
        var button = $(this);
        var item = button.closest('.queue-item');
        var match = /^encodeProgress([1-9][0-9]*)$/.exec(item.attr('id') || '');
        if (!match || button.prop('disabled') || !item.hasClass('queue-item-status-error')) {
            return;
        }
        var id = match[1];
        button.prop('disabled', true);

        function failed(response) {
            button.prop('disabled', false);
            var message = response && typeof response.msg === 'string' && response.msg ? response.msg : labels.error;
            if (typeof window.swal === 'function') {
                window.swal({text: message, icon: 'error'});
            } else {
                window.alert(message);
            }
        }

        $.ajax({
            url: window.encoderRetryURL,
            type: 'POST',
            dataType: 'json',
            data: {id: id}
        }).done(function (response) {
            if (!response || response.error !== false || String(response.id) !== id || response.status !== 'queue') {
                failed(response);
                return;
            }
            button.prop('disabled', false);
            if (!item.hasClass('queue-item-status-error')) {
                return;
            }
            item.removeClass('queue-item-status-error').addClass('queue-item-status-queue');
            item.find('#queueItemStatus' + id).removeClass('label-status-error label-danger')
                .addClass('label-status-queue').text(labels.waiting);
            var stage = item.find('.queue-item-stage').attr('aria-live', 'polite').show();
            stage.find('.queue-item-stage-icon').attr('class', 'queue-item-stage-icon fas fa-clock');
            stage.find('.queue-item-stage-text').text(labels.confirmation);
        }).fail(function (xhr) {
            failed(xhr.responseJSON);
        });
    });
})(window.jQuery);
