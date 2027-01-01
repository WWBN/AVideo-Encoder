<style>
    #automaticOptions .radio-button:focus-visible + .radio-tile {
        outline: 3px solid #0072ce;
        outline-offset: 3px;
    }
</style>
<div class="radio-tile-group" id="automaticOptions">
    <?php
    $checked = "checked";
    $countEncodeOptions = 0;
    if (!empty($advancedCustom->doNotShowEncoderAutomaticHLS) && ($_COOKIE['format'] ?? '') === 'inputAutoHLS') {
        // HLS is not available (e.g. streamer without VideoHLS), do not keep a stale HLS selection
        unset($_COOKIE['format']);
    }
    if (empty($advancedCustom->doNotShowEncoderAutomaticHLS)) {
        $countEncodeOptions++;
        if (empty($_COOKIE['format'])) {
            $_COOKIE['format'] = 'inputAutoHLS';
        }
        ?>
        <div class="input-container <?php echo getCSSAnimationClassAndStyle('animate__flipInY', 'format', 0.2); ?>">
            <input type="radio" id="inputAutoHLS" name="format" class="radio-button" aria-describedby="formatHint"
                   <?php echo ($_COOKIE['format'] === 'inputAutoHLS') ? 'checked' : ''; ?>>
            <div class="radio-tile" title="HTTP Live Streaming (HLS, .m3u8)">
                <div class="icon fly-icon">
                    <i class="fas fa-stream" aria-hidden="true"></i>
                </div>
                <label for="inputAutoHLS" class="radio-tile-label" title="HTTP Live Streaming (HLS, .m3u8)">HLS</label>
            </div>
        </div>
        <?php
    } else {
        $countEncodeOptions++;
        $hlsDisabledReason = !empty($advancedCustom->encoderHLSDisabledReason) ? $advancedCustom->encoderHLSDisabledReason : __('HLS is currently unavailable.');
        ?>
        <style>
            #automaticOptions .hls-disabled-help:focus-visible {
                outline: 3px solid #0072ce;
                outline-offset: 2px;
            }
        </style>
        <div class="input-container <?php echo getCSSAnimationClassAndStyle('animate__flipInY', 'format', 0.2); ?>">
            <div class="radio-tile radio-tile-disabled">
                <div class="icon fly-icon">
                    <i class="fas fa-stream" aria-hidden="true"></i>
                </div>
                <label class="radio-tile-label">HLS</label>
                <span class="hls-disabled-help" tabindex="0" data-toggle="tooltip" data-placement="top" title="<?php echo htmlspecialchars($hlsDisabledReason, ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="fas fa-exclamation-circle"></i>
                </span>
            </div>
        </div>
        <?php
    }
    if (empty($advancedCustom->doNotShowEncoderAutomaticMP4)) {
        $countEncodeOptions++;
        if (empty($_COOKIE['format'])) {
            $_COOKIE['format'] = 'inputAutoMP4';
        }
        ?>
        <div class="input-container <?php echo getCSSAnimationClassAndStyle('animate__flipInY', 'format', 0.2); ?>">
            <input type="radio" id="inputAutoMP4" name="format" class="radio-button" aria-describedby="formatHint"
                   <?php echo ($_COOKIE['format'] === 'inputAutoMP4') ? 'checked' : ''; ?>>
            <div class="radio-tile">
                <div class="icon fly-icon">
                    <i class="fas fa-file-video" aria-hidden="true"></i>
                </div>
                <label for="inputAutoMP4" class="radio-tile-label">MP4</label>
            </div>
        </div>
        <?php
    }
    if (empty($global['disableWebM']) && empty($advancedCustom->doNotShowEncoderAutomaticWebm)) {
        $countEncodeOptions++;
        ?>
        <div class="input-container <?php echo getCSSAnimationClassAndStyle('animate__flipInY', 'format', 0.2); ?>">
            <input type="radio" id="inputAutoWebm" name="format" class="radio-button" aria-describedby="formatHint"
                   <?php echo ($_COOKIE['format'] === 'inputAutoWebm') ? 'checked' : ''; ?>>
            <div class="radio-tile" title="WebM (.webm)">
                <div class="icon fly-icon">
                    <i class="fas fa-film" aria-hidden="true"></i>
                </div>
                <label for="inputAutoWebm" class="radio-tile-label" title="WebM (.webm)">WEBM</label>
            </div>
        </div>
        <?php
    }
    if (empty($advancedCustom->doNotShowEncoderAutomaticAudio)) { // disabled for now
        $countEncodeOptions++;
        ?>
        <div class="input-container <?php echo getCSSAnimationClassAndStyle('animate__flipInY', 'format', 0.2); ?>">
            <input type="radio" id="inputAutoAudio" name="format" class="radio-button" aria-describedby="formatHint"
                   <?php echo ($_COOKIE['format'] === 'inputAutoAudio') ? 'checked' : ''; ?>>
            <div class="radio-tile">
                <div class="icon fly-icon">
                    <i class="fas fa-music" aria-hidden="true"></i>
                </div>
                <label for="inputAutoAudio" class="radio-tile-label">Audio</label>
            </div>
        </div>
        <?php
    }
    ?>
</div>
<?php
$formatHints = [
    'inputAutoHLS' => __('HLS adapts playback to the viewer’s connection.'),
    'inputAutoMP4' => __('MP4 is the most compatible format and plays almost everywhere.'),
    'inputAutoWebm' => __('Create a WebM video at the available resolutions.'),
    'inputAutoAudio' => __('Keep the audio without the video.'),
    'default' => __('Choose a format above.'),
];
?>
<p id="formatHint" class="format-hint text-muted" aria-live="polite"
   <?php foreach ($formatHints as $formatId => $formatText) { ?>
       data-hint-<?php echo htmlspecialchars($formatId, ENT_QUOTES, 'UTF-8'); ?>="<?php echo htmlspecialchars($formatText, ENT_QUOTES, 'UTF-8'); ?>"
   <?php } ?>
   data-warn-webm="<?php echo htmlspecialchars(__('The encode process will be slow'), ENT_QUOTES, 'UTF-8'); ?>"></p>
<?php
if ($countEncodeOptions <= 1) {
    ?>
    <style>#automaticOptions, #formatHint{display: none;}</style>
    <?php
}
?>
<script>
(function () {
    const tiles = document.getElementById('automaticOptions');
    const hint = document.getElementById('formatHint');
    if (!tiles || !hint) {
        return;
    }

    function update() {
        const selected = tiles.querySelector('input[name="format"]:checked');
        const text = selected && hint.getAttribute('data-hint-' + selected.id);
        hint.textContent = text || hint.getAttribute('data-hint-default') || '';
        if (selected && selected.id === 'inputAutoWebm') {
            const warning = document.createElement('strong');
            warning.className = 'format-hint-warn';
            warning.textContent = hint.getAttribute('data-warn-webm') || '';
            hint.appendChild(warning);
        }
    }

    tiles.addEventListener('change', update);
    document.addEventListener('change', function (event) {
        if (event.target.id === 'qualityPreset') {
            setTimeout(update, 0);
        }
    });
    update();
})();
</script>
