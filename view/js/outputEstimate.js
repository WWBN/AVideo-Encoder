(function () {
    'use strict';

    const output = document.getElementById('outputEstimate');
    if (!output) return;

    const labels = output.dataset;
    const help = document.getElementById('estimateResolutionHelp');
    const upload = document.getElementById('upload');
    const resolutionSelector = '.availableResolutionsLabels .estimate-resolution input[type="checkbox"]';
    const tileSelector = '#automaticOptions input[name="format"]';
    const optionSelector = tileSelector + ', #inputHLS, #inputWebM, #inputAudioOnly, #inputLow, #inputSD, #inputHD, .quality-preset select, ' + resolutionSelector;
    const boxes = Array.from(document.querySelectorAll(resolutionSelector));
    const files = new Map();

    function readMap(value) {
        try {
            const map = JSON.parse(value || '{}');
            return map && typeof map === 'object' ? map : {};
        } catch (error) {
            return {};
        }
    }

    const rates = readMap(labels.bitrates);
    const tierRates = readMap(labels.tierRates);
    const formatNames = readMap(labels.formats);
    const mp4Limit = Number(labels.mp4Limit) || 0;
    const tiers = Object.keys(tierRates).map(Number).filter(height =>
        Number.isInteger(height) && height > 0 && Number.isFinite(tierRates[height]) && tierRates[height] > 0
    ).sort((a, b) => a - b);
    const legacyHeights = {inputLow: 360, inputSD: 480, inputHD: 720};

    function selectedFormats() {
        const tiles = document.querySelectorAll(tileSelector);
        if (tiles.length) {
            return Array.from(tiles).filter(input => input.checked && !input.disabled).map(input => input.id);
        }
        const checked = id => {
            const input = document.getElementById(id);
            return input && input.checked && !input.disabled;
        };
        if (checked('inputAudioOnly')) return ['inputAutoAudio'];
        const formats = [];
        if (checked('inputHLS')) formats.push('inputAutoHLS');
        const qualities = Object.keys(legacyHeights).filter(checked);
        formats.push(...qualities);
        if (checked('inputWebM')) {
            if (qualities.length) formats.push(...qualities);
            else formats.push('inputAutoWebm');
        }
        return formats;
    }

    function formatDescription(formats) {
        const ids = new Set(formats);
        // Legacy WebM creates a second copy of each selected quality.
        if (ids.size < formats.length) ids.add('inputWebM');
        const names = Array.from(ids).map(id => formatNames[id])
            .filter(name => typeof name === 'string' && name.length);
        return names.length ? ' (' + names.join(', ') + ')' : '';
    }

    function usesResolutions(format) {
        return format !== 'inputAutoAudio' && !legacyHeights[format] &&
            !(format === 'inputAutoMP4' && mp4Limit > 0);
    }

    function singleMP4Rate(maximum) {
        const allowed = tiers.filter(height => height <= maximum);
        const target = allowed[allowed.length - 1] || tiers[0];
        return 0.7 * tierRates[target] + 128;
    }

    // Approximate video at 70% of maxrate and audio at 128 kbps.
    function estimateKB(media, heights, formats) {
        if (formats.every(format => format === 'inputAutoAudio')) return media.duration * 128 / 8;
        if (!media.height || !tiers.length) return NaN;
        // Widescreen sources use the equivalent 16:9 tier by width.
        const tierHeight = Math.max(media.height, Math.round(media.width * 9 / 16));
        const eligible = heights.filter(height => height <= tierHeight);
        const sourceTier = tiers.reduce((best, tier) =>
            Math.abs(tier - tierHeight) < Math.abs(best - tierHeight) ? tier : best, tiers[0]);
        const autoMP3 = labels.autoMp3 === '1' && formats.some(format =>
            format !== 'inputAutoAudio' && (format !== 'inputAutoHLS' || labels.sharedAudio === '1'));
        let kbps = autoMP3 ? 128 : 0;
        for (const format of formats) {
            if (format === 'inputAutoAudio') {
                kbps += 128;
            } else if (legacyHeights[format]) {
                kbps += 0.7 * tierRates[legacyHeights[format]] + 128;
            } else if (format === 'inputAutoMP4' && mp4Limit > 0) {
                kbps += singleMP4Rate(Math.min(tierHeight, mp4Limit));
            } else if (format === 'inputAutoHLS' && labels.sharedAudio === '1') {
                // Multitrack HLS shares audio and falls back to the lowest rendition.
                const renditions = eligible.length ? eligible : [heights[0]];
                kbps += renditions.reduce((sum, height) => sum + 0.7 * rates[height], 128);
                if (labels.hlsMp4 === '1') kbps += singleMP4Rate(tierHeight);
            } else if (format === 'inputAutoHLS') {
                // Muxed HLS adds the source once after the lower renditions.
                for (const height of eligible) {
                    if (height < media.height) kbps += 0.7 * rates[height] + 128;
                }
                kbps += 0.7 * (tierRates[media.height] || 1500) + 128;
            } else {
                for (const height of eligible) kbps += 0.7 * rates[height] + 128;
                // Dynamic MP4 and WebM can also retain a distinct source tier.
                const last = eligible[eligible.length - 1];
                if (!eligible.length || (labels.saveOriginal === '1' && last < tierHeight && sourceTier !== last)) {
                    kbps += 0.7 * tierRates[sourceTier] + 128;
                }
            }
        }
        return media.duration * kbps / 8;
    }

    function formatSize(kb) {
        const unit = kb >= 1000000 ? 'GB' : kb >= 1000 ? 'MB' : 'KB';
        const amount = kb / (unit === 'GB' ? 1000000 : unit === 'MB' ? 1000 : 1);
        return amount.toLocaleString(undefined, {maximumSignificantDigits: 3}) + ' ' + unit;
    }

    function render() {
        const visible = files.size > 0 && (!upload || upload.classList.contains('active'));
        output.hidden = !visible;
        const formats = visible ? selectedFormats() : [];
        const compare = formats.some(usesResolutions);
        if (help) help.hidden = !compare || !boxes.length;
        for (const box of boxes) {
            box.hidden = !compare;
            box.disabled = !compare;
            if (!files.size) box.checked = true;
        }
        if (!visible) {
            output.textContent = '';
            return;
        }
        const heights = boxes.filter(box => box.checked).map(box => Number(box.value))
            .filter(height => Number.isInteger(height) && height > 0 && Number.isFinite(rates[height]) && rates[height] > 0)
            .sort((a, b) => a - b);
        let message = labels.unavailable;
        if (!formats.length || (compare && boxes.length && !heights.length)) {
            message = labels.empty;
        } else if (!compare || heights.length) {
            const media = Array.from(files.values());
            if (media.some(item => item.pending)) {
                message = labels.loading;
            } else if (media.every(item => item.duration > 0)) {
                const total = media.reduce((sum, item) => sum + estimateKB(item, heights, formats), 0);
                if (Number.isFinite(total) && total > 0) {
                    message = labels.label + formatDescription(formats) + ': ' + labels.about + ' ' + formatSize(total) + ' ' + labels.total + ' (' + labels.note + ')';
                }
            }
        }
        if (output.textContent !== message) output.textContent = message;
    }

    function add(file) {
        if (!file || files.has(file)) return;
        const item = {pending: false, duration: 0, height: 0, width: 0};
        files.set(file, item);
        if (!(file instanceof Blob) || !Number.isFinite(file.size) || file.size <= 0 || !window.URL || !URL.createObjectURL) return;
        const video = document.createElement('video');
        let objectURL;
        let timer;
        function finish(valid) {
            if (!item.pending) return;
            item.pending = false;
            clearTimeout(timer);
            video.onloadedmetadata = video.onerror = null;
            if (valid && Number.isFinite(video.duration) && video.duration > 0) {
                item.duration = video.duration;
                item.height = video.videoHeight || 0;
                item.width = video.videoWidth || 0;
            }
            if (objectURL) URL.revokeObjectURL(objectURL);
            video.removeAttribute('src');
            item.cancel = null;
            if (files.get(file) === item) render();
        }
        item.pending = true;
        item.cancel = () => finish(false);
        video.preload = 'metadata';
        video.onloadedmetadata = () => finish(true);
        video.onerror = item.cancel;
        timer = setTimeout(item.cancel, 10000);
        try {
            // Only a browser-created local media URL can reach the detached player.
            objectURL = URL.createObjectURL(file);
            const local = new URL(objectURL);
            if (local.protocol !== 'blob:') {
                finish(false);
                return;
            }
            video.setAttribute('src', local.href);
        } catch (error) {
            finish(false);
        }
    }

    function remove(file) {
        const item = files.get(file);
        files.delete(file);
        if (item && item.cancel) item.cancel();
    }

    // Capture the FileList before the upload widget replaces its input.
    document.addEventListener('change', function (event) {
        if (event.target.matches('#upload input[type="file"]')) {
            const selected = Array.from(event.target.files || []);
            if (!selected.length || !window.jQuery || !window.jQuery.fn.fileupload) {
                Array.from(files.keys()).forEach(remove);
            }
            selected.forEach(add);
            render();
        } else if (event.target.matches(optionSelector)) {
            render();
        }
    }, true);

    document.addEventListener('click', function (event) {
        if (event.target.closest('#automaticOptions, .estimate-resolution, .quality-preset')) {
            Promise.resolve().then(render);
        }
    });

    function bindUploader() {
        if (!window.jQuery) return;
        const $ = window.jQuery;
        $(document).on('shown.bs.tab', '.encoder-upload-panel .nav-tabs-icons a[data-toggle="tab"]', render);
        $(document).on('fileuploadadd', '#upload', function (event, data) {
            if (!data || !data.files) return;
            Array.from(data.files).forEach(add);
            render();
        });
        $(document).on('fileuploadfail fileuploaddone', '#upload', function (event, data) {
            if (!data || !data.files || (event.type === 'fileuploadfail' && data.textStatus !== 'abort')) return;
            Array.from(data.files).forEach(remove);
            render();
        });
        $(document).on('change', optionSelector, render);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindUploader);
    } else {
        bindUploader();
    }
}());
