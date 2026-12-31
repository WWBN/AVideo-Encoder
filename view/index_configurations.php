<?php
if (Login::isAdmin()) {

    $ffmpegArray = array(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 29, 30, 31, 32);
    if (empty($global['disableConfigurations'])) {
        ?>
        <div id="config" class="tab-pane fade encoder-admin">
            <div class="admin-heading">
                <h2><?php echo __('Configurations'); ?></h2>
                <div class="admin-save">
                    <span id="configFeedback" role="status" aria-live="polite"></span>
                    <button type="button" class="btn btn-success" id="saveConfig"><i class="fas fa-check" aria-hidden="true"></i> <?php echo __('Save'); ?></button>
                </div>
            </div>
            <div class="settings-grid">
                <section class="settings-section">
                    <h3><i class="fas fa-shield-alt" aria-hidden="true"></i> <?php echo __('Access and queue'); ?></h3>
                    <div class="form-group">
                        <label for="allowedStreamers"><?php echo __('Allowed sites'); ?></label>
                        <textarea class="form-control" rows="3" id="allowedStreamers" aria-describedby="allowedSitesHint" placeholder="https://example.com/"><?php echo htmlspecialchars((string) $config->getAllowedStreamersURL(), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <small id="allowedSitesHint"><?php echo __('One address per line. Leave blank to allow any site.'); ?></small>
                    </div>
                    <div class="settings-priority">
                        <div>
                            <label for="defaultPriority"><?php echo __('Default Priority'); ?></label>
                            <small id="priorityHint"><?php echo __('Lower numbers are processed first.'); ?></small>
                        </div>
                        <select class="form-control" id="defaultPriority" aria-describedby="priorityHint">
                            <?php
                            $priority = $config->getDefaultPriority();
                            for ($index = 1; $index <= 10; $index++) {
                                echo '<option value="' . $index . '" ' . ($priority == $index ? "selected" : "") . '>' . $index . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <label class="settings-check" for="autodelete">
                        <input type="checkbox" id="autodelete" value="1" <?php if (!empty($ad)) { ?>checked<?php } ?> />
                        <span><?php echo __('Auto remove'); ?>
                            <small><?php echo __('Remove the queue entry and its files after encoding.'); ?></small>
                        </span>
                    </label>
                </section>

                <section class="settings-section">
                    <h3><i class="fas fa-tv" aria-hidden="true"></i> <?php echo __('Resolutions'); ?></h3>
                    <p id="resolutionHint"><?php echo __('Choose at least one output resolution.'); ?></p>
                    <?php
                    $resolutionDisabled = $config->currentVersionLowerThen("3.7");
                    if ($resolutionDisabled) { ?>
                        <div class="alert alert-info"><?php echo __('Please upgrade to enable this feature'); ?></div>
                    <?php } ?>
                    <div id="resolutions" class="settings-resolutions" role="group" aria-labelledby="resolutionHint">
                        <?php foreach (Format::getAvailableResolutionsInfo() as $value) {
                            $resolution = (int) $value['resolution']; ?>
                            <label for="resolution-<?php echo $resolution; ?>">
                                <input type="checkbox" name="resolutions" id="resolution-<?php echo $resolution; ?>" value="<?php echo $resolution; ?>"
                                    <?php echo $value['resolutionChecked']; ?> <?php if ($resolutionDisabled) { ?>disabled<?php } ?> />
                                <?php echo $value['label']; ?>
                            </label>
                        <?php } ?>
                    </div>
                    <?php if (!$resolutionDisabled) { ?>
                        <script>
                            $(function () {
                                var resolutions = $('#resolutions input');
                                function updateStatus() {
                                    var checked = resolutions.filter(':checked');
                                    checked.prop('disabled', checked.length === 1);
                                }
                                resolutions.on('change', updateStatus);
                                updateStatus();
                            });
                        </script>
                    <?php } ?>
                </section>
            </div>

            <div class="settings-advanced">
                <h3><?php echo __('Advanced'); ?></h3>
                <details class="settings-details">
                    <summary><i class="fas fa-microchip" aria-hidden="true"></i> <?php echo __('GPU Encoding'); ?></summary>
                    <div class="settings-body">
                        <?php
                        $gpuEncoderDisabled = $config->currentVersionLowerThen("8.4");
                        if ($gpuEncoderDisabled) { ?>
                            <div class="alert alert-info"><?php echo __('Please upgrade to enable this feature'); ?></div>
                        <?php } ?>
                        <label class="settings-check" for="gpuEncoder">
                            <input type="checkbox" id="gpuEncoder" value="1" <?php if ($gpuEncoderDisabled) { ?>disabled<?php } ?> <?php if ($config->getGpuEncoder()) { ?>checked<?php } ?> />
                            <span><?php echo __('Use the NVIDIA GPU (NVENC) for HLS videos'); ?>
                                <small><?php echo __('Requires an NVIDIA card, its driver and an FFmpeg build with h264_nvenc. If the GPU fails, the video is encoded again with the CPU.'); ?></small>
                            </span>
                        </label>
                    </div>
                </details>
                <details class="settings-details">
                    <summary><i class="fas fa-terminal" aria-hidden="true"></i> <?php echo __('Encoding Formats'); ?> <span class="log-chip">FFmpeg</span></summary>
                    <div class="settings-body">
                        <p><?php echo __('These commands apply to all sites using this encoder.'); ?></p>
                        <?php
                        if (empty($_POST['sort']) && $config->currentVersionGreaterThen("1.0")) {
                            $_POST['sort']['`order`'] = 'asc';
                        }
                        foreach (Format::getAll() as $value) {
                            if (!in_array($value['id'], $ffmpegArray)) {
                                continue;
                            }
                            $formatId = (int) $value['id'];
                            ?>
                            <div class="form-group">
                                <label for="format_<?php echo $formatId; ?>"><span class="log-chip">#<?php echo $formatId; ?></span> <?php echo htmlspecialchars((string) $value['name'], ENT_QUOTES, 'UTF-8'); ?></label>
                                <input type="text" class="form-control formats" spellcheck="false" id="format_<?php echo $formatId; ?>" value="<?php echo htmlspecialchars((string) $value['code'], ENT_QUOTES, 'UTF-8'); ?>" />
                            </div>
                        <?php } ?>
                    </div>
                </details>
            </div>
        </div>
        <div id="update" class="tab-pane fade <?php if (!empty($_POST['updateFile'])) { ?>in active<?php } ?>">
            <?php
            include '../update/update.php';
            ?>
        </div>
        <?php
    }
}
?>
