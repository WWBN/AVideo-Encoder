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
                    <input type="checkbox" id="inputLow" <?php if (!empty($advancedCustom->doNotShowEncoderHLS)) echo 'checked="checked"'; ?> class="mp4Checkbox" onclick="if ($(this).is(':checked')) {
                                                    $('#inputHLS').prop('checked', false);
                                                }" /> <?php echo __('Low'); ?>
                </label>
            <?php
            }
            if (empty($advancedCustom->doNotShowEncoderResolutionSD)) {
            ?>
                <label class="checkbox-inline">
                    <input type="checkbox" id="inputSD" <?php if (!empty($advancedCustom->doNotShowEncoderHLS)) echo 'checked="checked"'; ?> class="mp4Checkbox" onclick="if ($(this).is(':checked')) {
                                                    $('#inputHLS').prop('checked', false);
                                                }" /> <?php echo __('SD'); ?>
                </label>
            <?php
            }
            if (empty($advancedCustom->doNotShowEncoderResolutionHD)) {
            ?>
                <label class="checkbox-inline">
                    <input type="checkbox" id="inputHD" <?php if (!empty($advancedCustom->doNotShowEncoderHLS)) echo 'checked="checked"'; ?> class="mp4Checkbox" onclick="if ($(this).is(':checked')) {
                                                    $('#inputHLS').prop('checked', false);
                                                }" /> <?php echo __('HD'); ?>
                </label>
            <?php
            }
            ?>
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
?>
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