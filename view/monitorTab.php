<?php
// Admin "Monitor" tab pane. Its content (view/monitorDashboard.php) loads when the tab is opened
// and refreshes every 30 seconds while visible. Direct link: <Encoder URL>index.php#monitor
if (!Login::isAdmin()) {
    return;
}
?>
<div id="monitor" class="tab-pane fade" tabindex="-1">
    <div id="monitorRetryStatus" role="status" aria-live="polite"></div>
    <div id="encoderMonitorDashboard" class="monitor-loading text-muted">
        <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i> <?php echo __('Loading the monitor status...'); ?>
    </div>
</div>
<script>
$(function () {
    var url = <?php echo json_encode($global['webSiteRootURL'] . 'view/monitorDashboard.refresh.php?' . getPHPSessionIDURL(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var copiedText = <?php echo json_encode(__('Copied', true)); ?>;
    var failedText = <?php echo json_encode(__('Could not refresh the monitor status.', true)); ?>;
    var tab = $('#mainTabs a[href="#monitor"]');
    var loading = false;
    var dismissURL = <?php echo json_encode($global['webSiteRootURL'] . 'view/monitorDismiss.json.php?' . getPHPSessionIDURL(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var dismissToken = <?php echo json_encode(getEncoderAdminCSRFToken()); ?>;
    var dismissFailed = <?php echo json_encode(__('Could not dismiss the notice. Refresh the page and try again.', true)); ?>;
    var retryURL = <?php echo json_encode($global['webSiteRootURL'] . 'view/monitorRetryFailed.json.php?' . getPHPSessionIDURL(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var retryConfirm = <?php echo json_encode(__('Retry all currently failed jobs? The last refresh showed %d. Newly failed jobs will also be included.', true), JSON_HEX_TAG); ?>;
    var retrySuccess = <?php echo json_encode(__('%d job(s) requeued', true), JSON_HEX_TAG); ?>;
    var retryFailed = <?php echo json_encode(__('Could not retry failed jobs. Refresh the page and try again.', true), JSON_HEX_TAG); ?>;
    var retrying = false;
    var monitorFilter = 'all';
    var monitorReason = 'all';

    function applyMonitorFilter() {
        var jobs = document.querySelector('#monitor .monitor-jobs');
        if (!jobs) { return; }
        var visible = 0;
        jobs.querySelectorAll('[data-monitor-group]').forEach(function (row) {
            var matches = monitorFilter === 'all' || row.dataset.monitorGroup === monitorFilter;
            if (monitorFilter === 'failed' && monitorReason !== 'all') {
                matches = matches && row.dataset.monitorReason === monitorReason;
            }
            row.classList.toggle('monitor-row-hidden', !matches);
            if (matches) { visible++; }
        });
        jobs.querySelectorAll('[data-monitor-filter]').forEach(function (chip) {
            chip.setAttribute('aria-pressed', String(chip.dataset.monitorFilter === monitorFilter));
        });
        jobs.querySelector('.monitor-reason-filter').hidden = monitorFilter !== 'failed';
        jobs.querySelector('[data-monitor-reason-filter]').value = monitorReason;
        var empty = jobs.querySelector('.monitor-empty');
        if (empty) { empty.hidden = monitorFilter !== 'all'; }
        jobs.querySelector('.monitor-filter-empty').hidden = visible > 0 || (empty && monitorFilter === 'all');
    }

    $(document).on('click', '#monitor .monitor-jobs [data-monitor-filter]', function () {
        monitorFilter = this.dataset.monitorFilter;
        monitorReason = 'all';
        applyMonitorFilter();
    });
    $(document).on('change', '#monitor .monitor-jobs [data-monitor-reason-filter]', function () {
        monitorReason = this.value;
        applyMonitorFilter();
    });

    function isOpen() {
        return $('#monitor').hasClass('active');
    }
    function updateDot() {
        var tone = $('#encoderMonitorDashboard').attr('data-health-tone') || 'muted';
        tab.find('.monitor-tab-dot').attr('class', 'monitor-tab-dot text-' + tone);
    }
    function refresh(manual) {
        if (loading || retrying) { return; }
        loading = true;
        var retryFocused = document.activeElement === document.getElementById('monitorRetryAll');
        $('#monitorRetryAll').prop('disabled', true);
        $('#encoderMonitorRefresh').prop('disabled', true).find('i').addClass('fa-spin');
        return $.ajax({url: url, dataType: 'html', cache: false, timeout: 30000}).done(function (html) {
            var focused = document.activeElement;
            var focusedFilter = $(focused).closest('#monitor .monitor-jobs [data-monitor-filter]').attr('data-monitor-filter');
            var reasonFocused = $(focused).is('#monitor .monitor-jobs [data-monitor-reason-filter]');
            $('#encoderMonitorDashboard').replaceWith(html);
            applyMonitorFilter();
            var filterTarget;
            if (isOpen() && focusedFilter) {
                filterTarget = $('#monitor .monitor-jobs [data-monitor-filter]').filter(function () {
                    return this.dataset.monitorFilter === focusedFilter;
                })[0];
            } else if (isOpen() && reasonFocused) {
                filterTarget = document.querySelector('#monitor .monitor-jobs [data-monitor-reason-filter]');
            }
            if (filterTarget) {
                filterTarget.focus({preventScroll: true});
            }
            updateDot();
        }).fail(function () {
            if (manual) { window.avideoToastError?.(failedText); }
        }).always(function () {
            loading = false;
            $('#monitorRetryAll').prop('disabled', false).removeAttr('aria-busy');
            $('#encoderMonitorRefresh').prop('disabled', false).find('i').removeClass('fa-spin');
            if (retryFocused && isOpen() && document.activeElement === document.body) {
                (document.getElementById('monitorRetryAll') || document.getElementById('monitorJobsHeading') || document.getElementById('monitor')).focus();
            }
        });
    }
    function setHash(open) {
        if (!window.history || !history.replaceState) { return; }
        if (open) {
            history.replaceState(null, '', '#monitor');
        } else if (location.hash === '#monitor') {
            history.replaceState(null, '', location.pathname + location.search);
        }
    }

    tab.on('shown.bs.tab', function () { setHash(true); refresh(false); });
    $('#mainTabs a[data-toggle="tab"]').not(tab).on('shown.bs.tab', function () { setHash(false); });
    // Links elsewhere on the page (for example the monitor warning) open the tab.
    $(document).on('click', 'a[data-monitor-open]', function (event) {
        event.preventDefault();
        tab.tab('show');
        $('html, body').animate({scrollTop: $('#mainTabs').offset().top - 70}, 200);
    });
    $(document).on('click', '#encoderMonitorRefresh', function () { refresh(true); });
    function retryNotice(message, error) {
        var status = $('#monitorRetryStatus');
        status.toggleClass('sr-only', typeof $.toast === 'function').text(message);
        if (typeof $.toast === 'function') {
            $.toast({
                text: $('<span>').text(message).html(),
                icon: error ? 'error' : 'success',
                showHideTransition: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'plain' : 'fade'
            });
        }
    }
    $(document).on('click', '#monitorRetryAll', function () {
        var button = $(this);
        var count = Number(button.attr('data-count'));
        if (loading || retrying || !Number.isSafeInteger(count) || count < 1) { return; }
        if (!window.confirm(retryConfirm.replace('%d', count))) { return; }
        retrying = true;
        var retryButton = this;
        var hadFocus = document.activeElement === retryButton;
        function restoreRetryFocus() {
            if (hadFocus && isOpen() && document.activeElement === document.body) {
                retryButton.focus();
            }
        }
        button.prop('disabled', true).attr('aria-busy', 'true');
        $('#encoderMonitorRefresh').prop('disabled', true);
        $('#monitorRetryStatus').text('');
        function failed() {
            retrying = false;
            button.prop('disabled', false).removeAttr('aria-busy');
            $('#encoderMonitorRefresh').prop('disabled', false);
            restoreRetryFocus();
            retryNotice(retryFailed, true);
        }
        $.ajax({url: retryURL, type: 'POST', dataType: 'json', timeout: 15000,
            data: {csrfToken: dismissToken}
        }).done(function (response) {
            if (!response || response.error !== false || !Number.isSafeInteger(response.requeued) || response.requeued < 0) {
                failed();
                return;
            }
            retrying = false;
            var message = retrySuccess.replace('%d', response.requeued);
            refresh(false).done(function () {
                if (isOpen() && document.activeElement === document.body) {
                    (document.getElementById('monitorJobsHeading') || document.getElementById('monitor')).focus();
                }
                retryNotice(message, false);
            }).fail(function () {
                restoreRetryFocus();
                retryNotice(message + '. ' + failedText, true);
            });
        }).fail(failed);
    });
    $(document).on('click', '[data-monitor-dismiss]', function () {
        var button = $(this);
        var id = button.attr('data-streamer-id');
        var version = button.attr('data-issue-version');
        button.prop('disabled', true);
        $.ajax({url: dismissURL, type: 'POST', dataType: 'json', timeout: 15000,
            data: {streamers_id: id, version: version, csrfToken: dismissToken}
        }).done(function (response) {
            if (response.error) { window.avideoToastError?.(response.msg || dismissFailed); return; }
            $('[data-monitor-issue]').filter(function () {
                return $(this).attr('data-monitor-issue') === id + ':' + version;
            }).remove();
            $('.encoder-monitor-delivery-notice').each(function () {
                if (!$(this).find('[data-monitor-issue]').length) { $(this).remove(); }
            });
            window.avideoToastSuccess?.(response.msg);
            refresh(false);
        }).fail(function (xhr) {
            window.avideoToastError?.(xhr.responseJSON && xhr.responseJSON.msg || dismissFailed);
        }).always(function () { button.prop('disabled', false); });
    });
    $(document).on('click', '[data-monitor-copy]', function () {
        var text = $(this).attr('data-monitor-copy');
        var done = function () { window.avideoToastSuccess?.(copiedText); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else if (typeof copyToClipboard === 'function') {
            copyToClipboard(text);
        }
    });
    setInterval(function () {
        if (isOpen() && !document.hidden) { refresh(false); }
    }, 30000);
    if (location.hash === '#monitor') { tab.tab('show'); }
});
</script>
