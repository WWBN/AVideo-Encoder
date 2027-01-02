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
    var requeueURL = <?php echo json_encode($global['webSiteRootURL'] . 'view/monitorRequeue.json.php?' . getPHPSessionIDURL(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var requeueDone = <?php echo json_encode(__('Job requeued', true), JSON_HEX_TAG); ?>;
    var requeueFailed = <?php echo json_encode(__('Could not requeue the job. Refresh the page and try again.', true), JSON_HEX_TAG); ?>;
    var monitorFilter = 'all';
    var monitorReason = 'all';
    var monitorSearch = '';

    function applyMonitorFilter() {
        var jobs = document.querySelector('#monitor .monitor-jobs');
        if (!jobs) { return; }
        var rows = jobs.querySelectorAll('[data-monitor-group]');
        var query = monitorSearch.trim().toLowerCase();
        var input = jobs.querySelector('input[data-monitor-search]');
        if (input && input.value !== monitorSearch) { input.value = monitorSearch; }
        var visible = 0;
        rows.forEach(function (row) {
            var matches = monitorFilter === 'all' || row.dataset.monitorGroup === monitorFilter;
            if (matches && monitorFilter === 'failed' && monitorReason !== 'all') {
                matches = row.dataset.monitorReason === monitorReason;
            }
            if (matches && query) {
                matches = (row.dataset.monitorSearch || '').toLowerCase().includes(query);
            }
            row.classList.toggle('monitor-row-hidden', !matches);
            if (matches) { visible++; }
        });
        jobs.querySelectorAll('[data-monitor-filter]').forEach(function (chip) {
            chip.setAttribute('aria-pressed', String(chip.dataset.monitorFilter === monitorFilter));
        });
        var reasonBox = jobs.querySelector('.monitor-reason-filter');
        if (reasonBox) { reasonBox.hidden = monitorFilter !== 'failed'; }
        var select = jobs.querySelector('[data-monitor-reason-filter]');
        if (select) { select.value = monitorReason; }
        var empty = jobs.querySelector('.monitor-filter-empty');
        if (empty) { empty.hidden = !!query || rows.length === 0 || visible > 0; }
        var searchEmpty = jobs.querySelector('[data-monitor-search-empty]');
        if (searchEmpty) { searchEmpty.hidden = !query || visible > 0; }
        var noJobs = jobs.querySelector('.monitor-empty');
        if (noJobs) { noJobs.hidden = !!query; }
        var clear = jobs.querySelector('[data-monitor-search-clear]');
        if (clear) { clear.hidden = !query; }
    }
    function clearMonitorSearch() {
        monitorSearch = '';
        applyMonitorFilter();
        document.querySelector('#monitor input[data-monitor-search]')?.focus();
    }
    $(document).on('input', '#monitor input[data-monitor-search]', function () {
        monitorSearch = this.value;
        applyMonitorFilter();
    });
    $(document).on('click', '#monitor [data-monitor-search-clear]', clearMonitorSearch);
    $(document).on('keydown', '#monitor input[data-monitor-search]', function (event) {
        if (event.key === 'Escape' && !event.originalEvent?.isComposing) {
            event.preventDefault();
            clearMonitorSearch();
        }
    });
    $(document).on('click', '#monitor [data-monitor-filter]', function () {
        monitorFilter = this.dataset.monitorFilter;
        monitorReason = 'all';
        applyMonitorFilter();
    });
    $(document).on('change', '#monitor [data-monitor-reason-filter]', function () {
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
    $(document).on('click', '#monitor [data-monitor-reason-jump]', function () {
        var select = document.querySelector('#monitor [data-monitor-reason-filter]');
        var value = this.dataset.reasonValue;
        if (!select || !value || value === 'all' || !Array.from(select.options).some(function (option) {
            return option.value === value;
        })) { return; }
        monitorFilter = 'failed';
        monitorReason = value;
        monitorSearch = '';
        applyMonitorFilter();
        select.focus({preventScroll: true});
        select.scrollIntoView({block: 'center', behavior: 'instant'});
    });
    var openJobs = new Set();
    function showDetails(button, open) {
        var panel = document.getElementById(button.getAttribute('aria-controls'));
        if (!panel) { return; }
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        button.textContent = open ? button.dataset.hide : button.dataset.details;
        if (open) {
            openJobs.add(button.dataset.job);
        } else {
            openJobs.delete(button.dataset.job);
        }
    }
    function restoreDetails(focusId) {
        openJobs.forEach(function (id) {
            var button = document.getElementById('monitor-toggle-' + id);
            if (button) {
                showDetails(button, true);
            } else {
                openJobs.delete(id);
            }
        });
        if (focusId && isOpen()) {
            document.getElementById(focusId)?.focus({preventScroll: true});
        }
    }
    $(document).on('click', '.monitor-details-toggle', function () {
        showDetails(this, this.getAttribute('aria-expanded') !== 'true');
    });
    $(document).on('click', '[data-monitor-download]', function () {
        var blob = new Blob([this.dataset.monitorDownload], {type: 'text/plain;charset=utf-8'});
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = this.dataset.filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
    });
    function refresh(manual) {
        if (loading || retrying) { return; }
        loading = true;
        var retryFocused = document.activeElement === document.getElementById('monitorRetryAll');
        var requeueFocus = document.activeElement.matches('#monitor .monitor-requeue') ? document.activeElement.id : '';
        $('#monitorRetryAll, #monitor .monitor-requeue').prop('disabled', true);
        $('#encoderMonitorRefresh').prop('disabled', true).find('i').addClass('fa-spin');
        return $.ajax({url: url, dataType: 'html', cache: false, timeout: 30000}).done(function (html) {
            var focused = document.activeElement;
            var focusId = focused.matches('.monitor-details-toggle, .monitor-details button, .monitor-details-text, #monitorHistorySummary, #monitor [data-monitor-reason-jump]') ? focused.id : '';
            if (focused.matches('#monitorActivitySummary')) { focusId = focused.id; }
            var tableScroll = $('.monitor-jobs .table-responsive').scrollTop();
            var logScroll = new Map();
            $('.monitor-details:not([hidden]) .monitor-details-text').each(function () {
                if (this.scrollTop) { logScroll.set(this.id, this.scrollTop); }
            });
            var chipFocus = focused.matches('[data-monitor-filter]') ? focused.dataset.monitorFilter : '';
            var reasonFocus = focused.matches('[data-monitor-reason-filter]');
            var searchSelection = focused.matches('input[data-monitor-search]')
                ? [focused.selectionStart, focused.selectionEnd, focused.selectionDirection] : null;
            var clearFocus = focused.matches('[data-monitor-search-clear]');
            var activityOpen = document.querySelector('#monitor details.monitor-activity')?.open;
            var historyOpen = document.querySelector('#monitor details.monitor-history')?.open;
            $('#encoderMonitorDashboard').replaceWith(html);
            if (historyOpen) {
                var historyPanel = document.querySelector('#monitor details.monitor-history');
                if (historyPanel) { historyPanel.open = true; }
            }
            applyMonitorFilter();
            if (activityOpen) {
                var activityPanel = document.querySelector('#monitor details.monitor-activity');
                if (activityPanel) { activityPanel.open = true; }
            }
            if (isOpen() && searchSelection) {
                var search = document.querySelector('#monitor input[data-monitor-search]');
                if (search) {
                    search.focus({preventScroll: true});
                    search.setSelectionRange(...searchSelection);
                }
            } else if (isOpen() && clearFocus) {
                document.querySelector('#monitor [data-monitor-search-clear]')?.focus({preventScroll: true});
            }
            if (isOpen() && (chipFocus || reasonFocus)) {
                var target = reasonFocus ? document.querySelector('#monitor [data-monitor-reason-filter]')
                    : $('#monitor [data-monitor-filter]').filter(function () { return this.dataset.monitorFilter === chipFocus; })[0];
                if (target) { target.focus({preventScroll: true}); }
            }
            restoreDetails(focusId);
            logScroll.forEach(function (top, id) {
                var log = document.getElementById(id);
                if (log) { log.scrollTop = top; }
            });
            if (tableScroll) { $('.monitor-jobs .table-responsive').scrollTop(tableScroll); }
            updateDot();
        }).fail(function () {
            if (manual) { window.avideoToastError?.(failedText); }
        }).always(function () {
            loading = false;
            $('#monitorRetryAll, #monitor .monitor-requeue').prop('disabled', false).removeAttr('aria-busy');
            $('#encoderMonitorRefresh').prop('disabled', false).find('i').removeClass('fa-spin');
            if (requeueFocus && isOpen() && document.activeElement === document.body) {
                (document.getElementById(requeueFocus) || document.getElementById('monitorJobsHeading') || document.getElementById('monitor')).focus({preventScroll: true});
            }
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
    $(document).on('click', '#monitor .monitor-requeue', function () {
        var button = this;
        var id = Number(button.dataset.id);
        if (loading || retrying || button.disabled || !Number.isSafeInteger(id) || id < 1) { return; }
        var hadFocus = document.activeElement === button;
        var controls = $('#encoderMonitorRefresh, #monitorRetryAll, #monitor .monitor-requeue');
        retrying = true;
        controls.prop('disabled', true);
        $('#monitorRetryStatus').text('');
        function restoreFocus(target) {
            if (hadFocus && isOpen() && document.activeElement === document.body) {
                (target || document.getElementById('monitor')).focus();
            }
        }
        function failed(xhr) {
            retrying = false;
            controls.prop('disabled', false);
            restoreFocus(button);
            retryNotice(xhr?.responseJSON?.msg || requeueFailed, true);
        }
        $.ajax({url: requeueURL, type: 'POST', dataType: 'json', timeout: 15000,
            data: {id: id, csrfToken: dismissToken}
        }).done(function (response) {
            if (!response || response.error !== false) {
                failed();
                return;
            }
            retrying = false;
            refresh(false).done(function () {
                restoreFocus(document.getElementById('monitorJobsHeading'));
                retryNotice(requeueDone, false);
            }).fail(function () {
                restoreFocus(button);
                retryNotice(requeueDone + '. ' + failedText, true);
            });
        }).fail(failed);
    });
    setInterval(function () {
        if (isOpen() && !document.hidden) { refresh(false); }
    }, 30000);
    if (location.hash === '#monitor') { tab.tab('show'); }
});
</script>
