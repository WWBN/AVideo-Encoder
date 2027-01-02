<p id="sourceInfo" class="sourceInfo text-muted" role="status" aria-live="polite" aria-atomic="true"
   data-source="<?php echo htmlspecialchars(__('Source', true), ENT_QUOTES, 'UTF-8'); ?>"
   data-duration="<?php echo htmlspecialchars(__('Duration', true), ENT_QUOTES, 'UTF-8'); ?>"
   data-larger="<?php echo htmlspecialchars(__('Larger than the source', true), ENT_QUOTES, 'UTF-8'); ?>"
   data-error="<?php echo htmlspecialchars(__('Could not read this file', true), ENT_QUOTES, 'UTF-8'); ?>"></p>
<?php
if (!empty($advancedCustom->showOnlyEncoderAutomaticResolutions)) {
?>
    <div class="quality-preset" hidden>
        <label for="qualityPreset"><?php echo htmlspecialchars(__('Quality preset'), ENT_QUOTES, 'UTF-8'); ?></label>
        <select id="qualityPreset" class="form-control" aria-describedby="qualityPresetDesc" data-automatic="1">
            <option value="custom" data-description="<?php echo htmlspecialchars(__('Choose a format below.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Custom'), ENT_QUOTES, 'UTF-8'); ?></option>
            <option value="recommended" data-targets="inputAutoHLS" data-description="<?php echo htmlspecialchars(__('HLS adapts playback to the viewer’s connection.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Recommended'), ENT_QUOTES, 'UTF-8'); ?></option>
            <option value="mp4" data-targets="inputAutoMP4" data-description="<?php echo htmlspecialchars(__('MP4 uses the resolutions configured for this site.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('MP4 video'), ENT_QUOTES, 'UTF-8'); ?></option>
            <option value="webm" data-targets="inputAutoWebm" data-description="<?php echo htmlspecialchars(__('Create a WebM video at the available resolutions.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('WebM video'), ENT_QUOTES, 'UTF-8'); ?></option>
            <option value="audio" data-targets="inputAutoAudio" data-description="<?php echo htmlspecialchars(__('Keep the audio without the video.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Audio only'), ENT_QUOTES, 'UTF-8'); ?></option>
        </select>
        <p id="qualityPresetDesc" class="text-muted" aria-live="polite"></p>
    </div>
<?php
} else {
?>
    <div class="panel panel-default" id="resolutionPanel" data-audio-hint="<?php echo htmlspecialchars(__('Keep the audio without the video.', true), ENT_QUOTES, 'UTF-8'); ?>">
        <div class="panel-heading"><i class="fas fa-desktop"></i> <?php echo __('Resolutions'); ?></div>
        <div class="panel-body">
            <div class="quality-preset">
                <label for="qualityPreset"><?php echo htmlspecialchars(__('Quality preset'), ENT_QUOTES, 'UTF-8'); ?></label>
                <select id="qualityPreset" class="form-control" aria-describedby="qualityPresetDesc">
                    <option value="custom" data-description="<?php echo htmlspecialchars(__('Choose the format and resolutions below.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Custom'), ENT_QUOTES, 'UTF-8'); ?></option>
                    <option value="recommended" data-targets="inputHLS" data-description="<?php echo htmlspecialchars(__('HLS adapts playback to the viewer’s connection.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Recommended'), ENT_QUOTES, 'UTF-8'); ?></option>
                    <option value="smaller" data-targets="inputLow inputSD" data-description="<?php echo htmlspecialchars(__('MP4 at lower resolutions uses less storage.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Smaller files'), ENT_QUOTES, 'UTF-8'); ?></option>
                    <option value="best" data-targets="inputHD" data-description="<?php echo htmlspecialchars(__('MP4 in HD preserves more detail.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Best quality'), ENT_QUOTES, 'UTF-8'); ?></option>
                </select>
                <p id="qualityPresetDesc" class="text-muted" aria-live="polite"></p>
            </div>
            <div class="upload-preferences">
            <?php
            if (empty($advancedCustom->doNotShowEncoderHLS)) {
            ?>
                <label class="checkbox-inline">
                    <input type="checkbox" id="inputHLS" checked="checked" onclick="if ($(this).is(':checked')) {
                                                    $('.mp4Checkbox').prop('checked', false);
                                                }" /> <?php echo __('Multi Bitrate HLS'); ?>
                </label>
            <?php
            }
            if (empty($advancedCustom->doNotShowEncoderResolutionLow)) {
            ?>
                <label class="checkbox-inline">
                    <input type="checkbox" id="inputLow" data-source-height="360" <?php if (!empty($advancedCustom->doNotShowEncoderHLS)) echo 'checked="checked"'; ?> class="mp4Checkbox" onclick="if ($(this).is(':checked')) {
                                                    $('#inputHLS').prop('checked', false);
                                                }" /> <?php echo __('Low'); ?>
                </label>
            <?php
            }
            if (empty($advancedCustom->doNotShowEncoderResolutionSD)) {
            ?>
                <label class="checkbox-inline">
                    <input type="checkbox" id="inputSD" data-source-height="480" <?php if (!empty($advancedCustom->doNotShowEncoderHLS)) echo 'checked="checked"'; ?> class="mp4Checkbox" onclick="if ($(this).is(':checked')) {
                                                    $('#inputHLS').prop('checked', false);
                                                }" /> <?php echo __('SD'); ?>
                </label>
            <?php
            }
            if (empty($advancedCustom->doNotShowEncoderResolutionHD)) {
            ?>
                <label class="checkbox-inline">
                    <input type="checkbox" id="inputHD" data-source-height="720" <?php if (!empty($advancedCustom->doNotShowEncoderHLS)) echo 'checked="checked"'; ?> class="mp4Checkbox" onclick="if ($(this).is(':checked')) {
                                                    $('#inputHLS').prop('checked', false);
                                                }" /> <?php echo __('HD'); ?>
                </label>
            <?php
            }
            ?>
            </div>
        </div>
    </div>
    <div class="panel panel-default">
        <div class="panel-heading"><i class="fas fa-cogs"></i> <?php echo __('Advanced'); ?></div>
        <div class="panel-body">
            <?php if (empty($advancedCustom->doNotShowExtractAudio)) { ?>
                <label class="upload-preference">
                    <input type="checkbox" id="inputAudioOnly" />
                    <span class="glyphicon glyphicon-headphones"></span> <?php echo __('Extract Audio'); ?>
                </label>
            <?php } ?>
            <?php if (empty($advancedCustom->doNotShowCreateVideoSpectrum)) { ?>
                <label class="upload-preference" style="display: none;" id="spectrum">
                    <input type="checkbox" id="inputAudioSpectrum" />
                    <span class="glyphicon glyphicon-equalizer"></span> <?php echo __('Create Video Spectrum'); ?>
                </label>
            <?php } ?>
            <?php
            if (empty($global['disableWebM'])) {
                if (empty($global['defaultWebM']))
                    $checked = '';
                else
                    $checked = 'checked="checked"';
            ?>
                <label id="webm">
                    <input type="checkbox" id="inputWebM" <?php echo $checked; ?> />
                    <i class="fab fa-chrome" aria-hidden="true"></i> <?php echo __('Extract WebM Video'); ?> <small class="text-muted">(<?php echo __('The encode process will be slow'); ?>)</small>
                    <br><small class="label label-warning">
                        <?php echo __('For Chrome Browsers'); ?>
                    </small>
                </label>
            <?php
            }
            ?>
        </div>
    </div>
<?php
}
// Use the same completed-job history and visibility as view/status.php in both layouts.
$uploadAverageSeconds = 0;
if (Login::canUpload() && isset($global['mysqli'])) {
    $uploadStreamerId = (int) Login::getStreamerId();
    $uploadAllStreamers = Login::isAdmin();
    if ($uploadAllStreamers || $uploadStreamerId > 0) {
        $uploadScope = $uploadAllStreamers ? '' : ' AND streamers_id = ' . $uploadStreamerId;
        try {
            require_once __DIR__ . '/../../objects/Encoder.php';
            $uploadHistory = $global['mysqli']->query(
                'SELECT AVG(seconds) AS average_seconds FROM ('
                . 'SELECT TIMESTAMPDIFF(SECOND, created, modified) AS seconds FROM ' . Encoder::getTableName()
                . " WHERE status = 'done'" . $uploadScope
                . ' AND TIMESTAMPDIFF(SECOND, created, modified) BETWEEN 1 AND 604800'
                . ' ORDER BY modified DESC, id DESC LIMIT 10) AS recent_jobs'
            );
            if ($uploadHistory) {
                $uploadAverageSeconds = (int) round((float) ($uploadHistory->fetch_assoc()['average_seconds'] ?? 0));
                $uploadHistory->free();
            }
        } catch (Throwable $error) {
            // Uploading remains available without timing history.
        }
    }
}
if ($uploadAverageSeconds > 0) {
?>
    <p id="uploadTimingReference" class="help-block small" aria-live="polite" aria-atomic="true" hidden
       style="white-space: normal; overflow-wrap: anywhere;"
       data-average="<?php echo json_encode($uploadAverageSeconds); ?>"
       data-message="<?php echo htmlspecialchars(__('Your video: %1$s. Recent jobs across all qualities took about %2$s on average, including queue time. This is not a prediction for your video.', true), ENT_QUOTES, 'UTF-8'); ?>"
       data-seconds="<?php echo htmlspecialchars(__('%s sec', true), ENT_QUOTES, 'UTF-8'); ?>"
       data-minutes="<?php echo htmlspecialchars(__('%s min', true), ENT_QUOTES, 'UTF-8'); ?>"
       data-hours="<?php echo htmlspecialchars(__('%s hr', true), ENT_QUOTES, 'UTF-8'); ?>"></p>
<?php } ?>
<style>
    label#webm {
        display: block;
        box-sizing: border-box;
        min-height: 44px;
        padding: 10px 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        cursor: pointer;
    }
</style>
<script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/qualityPresets.js?<?php echo (int) filectime(__DIR__ . '/../js/qualityPresets.js'); ?>"></script>
<script>
// Restore before the quality preset reads the initial checkbox selection.
document.addEventListener('DOMContentLoaded', function () {
    const key = 'encoderResolutionChoice';
    const boxes = {
        hls: document.getElementById('inputHLS'),
        low: document.getElementById('inputLow'),
        sd: document.getElementById('inputSD'),
        hd: document.getElementById('inputHD'),
        audioOnly: document.getElementById('inputAudioOnly')
    };
    const names = Object.keys(boxes).filter(name => boxes[name]);
    if (!names.length) {
        return;
    }

    let restoreEvent;
    function save(event) {
        if (event && event === restoreEvent) {
            return;
        }
        const choice = {};
        names.forEach(name => { choice[name] = boxes[name].checked; });
        try {
            localStorage.setItem(key, JSON.stringify(choice));
        } catch (error) {
            // Storage may be disabled or full.
        }
    }

    names.forEach(function (name) {
        boxes[name].addEventListener('change', save);
        boxes[name].addEventListener('click', function () {
            setTimeout(save, 0);
        });
    });

    let saved;
    try {
        saved = JSON.parse(localStorage.getItem(key));
    } catch (error) {
        return;
    }
    if (!saved || typeof saved !== 'object' || Array.isArray(saved) ||
        names.some(name => Object.prototype.hasOwnProperty.call(saved, name) && typeof saved[name] !== 'boolean')) {
        return;
    }

    const mp4 = ['low', 'sd', 'hd'].filter(name => boxes[name]);
    const hls = boxes.hls && saved.hls === true;
    if (hls || mp4.some(name => saved[name] === true)) {
        if (boxes.hls) {
            boxes.hls.checked = hls;
        }
        mp4.forEach(name => { boxes[name].checked = !hls && saved[name] === true; });
    }

    const audio = boxes.audioOnly;
    if (audio && typeof saved.audioOnly === 'boolean' && audio.checked !== saved.audioOnly) {
        audio.checked = saved.audioOnly;
        $(function () {
            // Notify the uploader without saving this site's fallback resolutions.
            restoreEvent = new Event('change', { bubbles: true });
            audio.dispatchEvent(restoreEvent);
        });
    }
}, true);
</script>
<script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/audioResolutionLock.js?<?php echo (int) filectime(__DIR__ . '/../js/audioResolutionLock.js'); ?>"></script>
<script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/sourceInfo.js?<?php echo (int) filectime(__DIR__ . '/../js/sourceInfo.js'); ?>"></script>
<?php if (!empty($uploadAverageSeconds)) { ?>
<script>
(function initUploadTiming() {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initUploadTiming, { once: true });
        return;
    }
    const reference = document.getElementById('uploadTimingReference');
    const upload = document.getElementById('upload');
    if (!reference || !upload || !window.URL || !URL.createObjectURL || !URL.revokeObjectURL) {
        return;
    }
    const labels = reference.dataset;
    const average = Number(labels.average);
    if (!Number.isFinite(average) || average <= 0) {
        return;
    }
    const panel = document.querySelector('#resolutionPanel .panel-body');
    const formats = document.getElementById('automaticOptions');
    if (panel) {
        panel.appendChild(reference);
    } else if (formats) {
        (document.getElementById('formatHint') || formats).after(reference);
    } else {
        return;
    }
    const audio = document.getElementById('inputAudioOnly');
    const autoAudio = document.getElementById('inputAutoAudio');
    let pending = null;
    let duration = 0;

    function formatTime(seconds) {
        const rounded = Math.max(1, Math.round(seconds));
        if (rounded < 60) {
            return labels.seconds.replace('%s', rounded);
        }
        const minutes = Math.round(rounded / 60);
        if (minutes < 60) {
            return labels.minutes.replace('%s', minutes);
        }
        const hours = labels.hours.replace('%s', Math.floor(minutes / 60));
        return minutes % 60 ? hours + ' ' + labels.minutes.replace('%s', minutes % 60) : hours;
    }

    function render() {
        reference.hidden = !duration || !upload.classList.contains('active') ||
            !!(audio && audio.checked) || !!(autoAudio && autoAudio.checked);
        reference.textContent = reference.hidden ? '' : labels.message
            .replace('%1$s', () => formatTime(duration))
            .replace('%2$s', () => formatTime(average));
    }

    function release() {
        if (pending) {
            pending.video.onloadedmetadata = pending.video.onerror = null;
            pending.video.removeAttribute('src');
            URL.revokeObjectURL(pending.url);
            pending = null;
        }
    }

    function clear() {
        release();
        duration = 0;
        render();
    }

    function select(files) {
        clear();
        if (!files || files.length !== 1) {
            return;
        }
        const file = files[0];
        if (!file || !file.size || (file.type && !file.type.startsWith('video/'))) {
            return;
        }
        const video = document.createElement('video');
        video.preload = 'metadata';
        try {
            pending = { video, url: URL.createObjectURL(file) };
            video.onloadedmetadata = function () {
                if (!pending || pending.video !== video) {
                    return;
                }
                if (video.videoWidth > 0 && video.videoHeight > 0 && Number.isFinite(video.duration) && video.duration > 0) {
                    duration = video.duration;
                }
                release();
                render();
            };
            video.onerror = function () {
                if (pending && pending.video === video) {
                    clear();
                }
            };
            video.src = pending.url;
        } catch (error) {
            clear();
        }
    }

    // The file uploader replaces its input after selection and can split a batch into individual adds.
    upload.addEventListener('change', function (event) {
        if (event.target.matches('input[type="file"]')) {
            select(event.target.files);
        }
    }, true);
    upload.addEventListener('cancel', clear, true);
    upload.addEventListener('reset', clear, true);
    upload.addEventListener('click', function (event) {
        if (event.target.closest('.cancel, .delete, [type="reset"]')) {
            clear();
        }
    }, true);
    if (window.jQuery) {
        // The automatic format header is shared with the import and bulk tabs.
        window.jQuery('a[data-toggle="tab"][href="#upload"]').on('shown.bs.tab.uploadTiming hidden.bs.tab.uploadTiming', render);
        window.jQuery(upload).on('fileuploaddrop.uploadTiming', function (event, data) {
            select(data && data.files);
        }).on('fileuploadfail.uploadTiming fileuploaddone.uploadTiming fileuploaddestroyed.uploadTiming', clear);
    } else {
        upload.addEventListener('drop', function (event) {
            select(event.dataTransfer && event.dataTransfer.files);
        });
    }
    if (audio) {
        audio.addEventListener('change', render);
    }
    if (formats) {
        formats.addEventListener('change', render);
        const preset = document.getElementById('qualityPreset');
        if (preset) {
            preset.addEventListener('change', function () {
                setTimeout(render, 0);
            });
        }
    }
    window.addEventListener('pagehide', clear);
})();
</script>
<?php } ?>