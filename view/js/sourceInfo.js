(function initSourceInfo() {
    'use strict';

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSourceInfo, {once: true});
        return;
    }
    const info = document.getElementById('sourceInfo');
    const upload = document.getElementById('upload');
    if (!info || !upload) return;

    // The include may sit in a hidden container; keep the line in the visible upload pane.
    if (info.parentNode !== upload && typeof upload.insertBefore === 'function') {
        upload.insertBefore(info, upload.firstChild);
    }
    const labels = info.dataset;
    const panel = document.getElementById('resolutionPanel');
    const estimates = document.querySelector('.availableResolutionsLabels');
    let height = 0;
    let current = null;
    let pending = null;
    let token = 0;
    let hintNumber = 0;

    function updateFlags() {
        const boxes = [];
        if (panel) boxes.push(...panel.querySelectorAll('input[type="checkbox"][data-source-height]'));
        if (estimates) boxes.push(...estimates.querySelectorAll('.estimate-resolution input[type="checkbox"]'));
        boxes.forEach(function (box) {
            const label = box.closest('label');
            if (!label) return;
            const target = Number(box.dataset.sourceHeight || box.value);
            const larger = !box.hidden && height > 0 && Number.isInteger(target) && target > height;
            let hint = label.querySelector('.source-hint');
            if (larger && !hint) {
                hint = document.createElement('span');
                hint.className = 'label source-hint';
                hint.id = 'sourceHint' + (++hintNumber);
                hint.textContent = labels.larger;
                // The explicit description supplies the warning without repeating it in the name.
                hint.setAttribute('aria-hidden', 'true');
                label.classList.add('source-smaller');
                label.title = labels.larger;
                label.appendChild(hint);
                const previous = box.getAttribute('aria-describedby') || '';
                box.setAttribute('aria-describedby', (previous + ' ' + hint.id).trim());
            } else if (!larger && hint) {
                label.classList.remove('source-smaller');
                if (label.title === labels.larger) label.removeAttribute('title');
                const ids = (box.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== hint.id);
                if (ids.length) box.setAttribute('aria-describedby', ids.join(' '));
                else box.removeAttribute('aria-describedby');
                hint.remove();
            }
        });
    }

    function formatDuration(seconds) {
        const total = Math.floor(seconds);
        const hours = Math.floor(total / 3600);
        const minutes = Math.floor(total / 60) % 60;
        const pad = value => String(value).padStart(2, '0');
        return (hours ? hours + ':' + pad(minutes) : minutes) + ':' + pad(total % 60);
    }

    function release() {
        if (!pending) return;
        const {video, url, timer} = pending;
        pending = null;
        clearTimeout(timer);
        video.onloadedmetadata = video.onerror = null;
        video.removeAttribute('src');
        URL.revokeObjectURL(url);
    }

    function clear() {
        token++;
        release();
        current = null;
        height = 0;
        info.textContent = '';
        updateFlags();
    }

    function select(files) {
        const file = files && files[0];
        if (file && file === current) return;
        clear();
        if (!file || !/^(video|audio)\//i.test(file.type || '')) return;
        current = file;
        const selection = token;
        const video = document.createElement('video');
        video.hidden = true;
        video.preload = 'metadata';
        video.muted = true;

        function finish(valid) {
            if (selection !== token || !pending) return;
            const parts = [];
            if (valid && video.videoWidth > 0 && video.videoHeight > 0) {
                height = video.videoHeight;
                parts.push(labels.source + ': ' + video.videoWidth + 'x' + height);
            }
            if (valid && Number.isFinite(video.duration) && video.duration >= 0) {
                parts.push(labels.duration + ' ' + formatDuration(video.duration));
            }
            release();
            info.textContent = parts.join(' · ') || labels.error;
            updateFlags();
        }

        try {
            if (!window.URL || !URL.createObjectURL || !URL.revokeObjectURL) return;
            const url = URL.createObjectURL(file);
            pending = {video, url, timer: setTimeout(() => finish(false), 10000)};
            video.onloadedmetadata = () => finish(true);
            video.onerror = () => finish(false);
            video.src = url;
        } catch (error) {
            release();
            info.textContent = labels.error;
        }
    }

    // Capture the selection before the upload widget replaces the native input.
    upload.addEventListener('change', function (event) {
        if (event.target.matches('input[type="file"]')) select(event.target.files);
    }, true);
    upload.addEventListener('reset', clear, true);
    upload.addEventListener('click', function (event) {
        if (event.target.closest('.fileupload-buttonbar .cancel, [type="reset"]')) clear();
    }, true);
    if (window.jQuery) {
        const $ = window.jQuery;
        $(document).on('fileuploadadd', '#upload', function (event, data) {
            select(data && data.files);
        });
        $(document).on('fileuploadfail fileuploaddone fileuploaddestroyed', '#upload', function (event, data) {
            if (!data || !data.files || !data.files.length || Array.from(data.files).includes(current)) clear();
        });
    }
    if (window.MutationObserver) {
        const observer = new MutationObserver(updateFlags);
        for (const group of [panel, estimates]) {
            if (group) observer.observe(group, {
                childList: true, subtree: true, attributeFilter: ['data-source-height', 'value', 'hidden']
            });
        }
    }
    window.addEventListener('pagehide', clear);
}());
