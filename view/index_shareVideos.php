
<div class="panel panel-default encoder-upload-panel">
    <div class="panel-heading">
        <?php
        if (!empty($advancedCustom->showOnlyEncoderAutomaticResolutions)) {
            include './index_formats.php';
        }
        ?>
    </div>
    <div class="panel-body <?php echo getCSSAnimationClassAndStyle('animate__bounceInLeft'); ?>">
        <p class="text-right">
            <a class="encoder-help-link text-muted" href="view/help.php" target="_blank" rel="noopener" id="encoderUploadHelp"
               data-help="<?php echo htmlspecialchars(__('Help', true), ENT_QUOTES, 'UTF-8'); ?>"
               data-queue-help="<?php echo htmlspecialchars(__('Help about queue statuses', true), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Help: queue statuses and timing', true), ENT_QUOTES, 'UTF-8'); ?></a>
        </p>
        <script>
            (function () {
                var labels = document.getElementById('encoderUploadHelp').dataset;
                function translateHelp(root) {
                    root.querySelectorAll('.queue-item-heading .encoder-help-link').forEach(function (link) {
                        link.setAttribute('aria-label', labels.queueHelp);
                        link.querySelector('.encoder-help-text').textContent = labels.help;
                    });
                }
                function watchQueue() {
                    var queue = document.getElementById('encoding');
                    if (!queue) return;
                    translateHelp(queue);
                    new MutationObserver(function (changes) {
                        changes.forEach(function (change) {
                            change.addedNodes.forEach(function (node) {
                                if (node.nodeType === 1) translateHelp(node);
                            });
                        });
                    }).observe(queue, {childList: true, subtree: true});
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', watchQueue);
                } else {
                    watchQueue();
                }
            }());
        </script>
        <?php if (!empty($localEncoderURL)) { ?>
            <div class="alert alert-info" role="note">
                <p><strong><?php echo __('Prepare videos on your computer with Local Encoder'); ?></strong></p>
                <p><?php echo __('Use your own processor or graphics card and download supported video links through your connection. The Web Encoder remains required for the media services of your site.'); ?></p>
                <a class="btn btn-primary" href="<?php echo htmlspecialchars($localEncoderLaunchURL . '#open=1', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo __('Open Local Encoder'); ?></a>
                <a class="btn btn-default" href="<?php echo htmlspecialchars($localEncoderURL . '#local-encoder-downloads', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo __('Learn more and download'); ?></a>
            </div>
        <?php } ?>
        <ul class="nav nav-tabs nav-tabs-icons" role="tablist">
            <li class="active" role="presentation">
                <a data-toggle="tab" href="#upload" role="tab" aria-controls="upload">
                    <i class="fas fa-file-upload" aria-hidden="true"></i>
                    <span class="encoder-tab-label"><?php echo __('From File'); ?></span>
                </a>
            </li>
            <?php
            // Import confirmations and results use the Streamer's dialogs.
            $showImportVideo = empty($global['disableImportVideo']) && $streamerURL !== '';
            if ($showImportVideo) {
                ?>
                <li role="presentation">
                    <a data-toggle="tab" href="#download" role="tab" aria-controls="download">
                        <i class="fas fa-cloud-download-alt" aria-hidden="true"></i>
                        <span class="encoder-tab-label" id="importVideoLabel"><?php echo __('Import Video'); ?></span>
                    </a>
                </li>
                <?php
            }
            if (Login::canBulkEncode()) {
                ?>
                <li role="presentation">
                    <a data-toggle="tab" href="#bulk" role="tab" aria-controls="bulk">
                        <i class="fas fa-layer-group" aria-hidden="true"></i>
                        <span class="encoder-tab-label"><?php echo __('Bulk Encode'); ?></span>
                    </a>
                </li>
            <?php } ?>
        </ul>
        <div class="tab-content" style="padding: 10px 0;">
            <div id="upload" class="tab-pane fade in active">
                <?php
                include '../view/jquery-file-upload/form.php';
                ?>
            </div>

            <?php
            if ($showImportVideo) {
                ?>
                <div id="download" class="tab-pane fade">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle" aria-hidden="true"></i> <?php echo __('Share videos from YouTube and a few'); ?> <a href="https://rg3.github.io/youtube-dl/supportedsites.html" target="_blank"><?php echo __('more sites'); ?></a>.
                    </div>
                    <?php if (!empty($localEncoderURL)) { ?>
                        <div id="localEncoderImportError" class="alert alert-warning hidden" role="alert">
                            <p><?php echo __('This provider could not be imported here. Try the individual video link in Local Encoder on your computer. Provider restrictions may still apply.'); ?></p>
                            <a data-local-encoder-retry class="btn btn-primary" href="<?php echo htmlspecialchars($localEncoderLaunchURL . '#open=1', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo __('Open Local Encoder'); ?></a>
                            <a class="btn btn-default" href="<?php echo htmlspecialchars($localEncoderURL . '#local-encoder-downloads', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo __('Learn more and download'); ?></a>
                        </div>
                    <?php } ?>
                    <form id="downloadForm" onsubmit="">
                        <div class="form-group">
                            <div class="input-group">
                                <input type="url" class="form-control" id="inputVideoURL" inputmode="url" autocapitalize="off" autocorrect="off" spellcheck="false" autocomplete="off" aria-labelledby="importVideoLabel" placeholder="http://..." />
                                <span class="input-group-btn">
                                    <button class="btn btn-primary" type="submit">
                                        <i class="fas fa-check" aria-hidden="true"></i> <?php echo __('Share'); ?>
                                    </button>
                                </span>
                            </div>
                        </div>
                        <?php
                        $releaseDateId = 'download_releaseDate';
                        include $global['systemRootPath'] . 'view/releaseDate.php';
                        ?>
                        <div class="clearfix"></div>
                        <?php
                        if (!empty($_SESSION['login']->categories)) {
                            ?>
                            <div class="form-group">
                                <div style="display: flex;">
                                    <?php
                                    echo getCategoriesSelect('download_categories_id');
                                    ?>
                                </div>
                            </div>
                            <?php
                        }
                        ?>
                    </form>
                </div>

                <?php
            }
            if (Login::canBulkEncode()) {
                ?>

                <div id="bulk" class="tab-pane fade">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle" aria-hidden="true"></i> <?php echo __('Bulk add your server local files on queue.'); ?>
                    </div>

                    <div class="form-group">
                        <div class="input-group">
                            <input type="text" id="path"  class="form-control" placeholder="<?php echo __('Local Path of videos i.e. /media/videos'); ?>" />
                            <span class="input-group-btn">
                                <button class="btn btn-primary" id="pathBtn">
                                    <i class="fas fa-list" aria-hidden="true"></i> <?php echo __('List Files'); ?>
                                </button>
                            </span>
                            <span class="input-group-btn">
                                <button class="btn btn-primary" id="checkBtn">
                                    <i class="fas fa-check-square" aria-hidden="true"></i>
                                </button>
                            </span>
                            <span class="input-group-btn">
                                <button class="btn btn-primary" id="uncheckBtn">
                                    <i class="far fa-square" aria-hidden="true"></i>
                                </button>
                            </span>
                        </div>
                    </div>
                    <?php
                    $releaseDateId = 'bulk_releaseDate';
                    include $global['systemRootPath'] . 'view/releaseDate.php';
                    ?>
                    <div class="clearfix"></div>
                    <?php
                    if (!empty($_SESSION['login']->categories)) {
                        ?>
                        <div class="form-group">
                            <div style="display: flex;">
                                <?php
                                echo getCategoriesSelect('bulk_categories_id');
                                ?>
                            </div>
                        </div>
                        <?php
                    }
                    ?>
                    <ul class="list-group" id="files">
                    </ul>
                    <button class="btn btn-block btn-primary" id="addQueueBtn"><?php echo __('Add on Queue'); ?></button>
                </div>
            <?php } ?>
        </div>
    </div>
    <div class="panel-footer">
        <div class="available-resolutions">
            <div class="available-resolutions-title">
                <i class="fas fa-tv" aria-hidden="true"></i>
                <span><?php echo __('Resolutions'); ?></span>
            </div>
            <div class="availableResolutionsLabels">
                <?php
                // Show resolutions that will actually be encoded for this user
                $resolutionsInfo = Format::getAvailableResolutionsInfoForUser(Login::getStreamerId());

                $estimateBitrates = [];
                $estimateTierRates = [];
                $estimateMP4Limit = max(0, (int) ($advancedCustom->singleResolution->value ?? 0));
                if (defined('Format::ENCODING_SETTINGS')) {
                    foreach (Format::ENCODING_SETTINGS as $tier => $settings) {
                        $maxrate = (int) ($settings['maxrate'] ?? 0);
                        if ((int) $tier > 0 && $maxrate > 0) {
                            $estimateTierRates[(int) $tier] = $maxrate;
                        }
                    }
                }
                if (!empty($resolutionsInfo)) {
                    foreach ($resolutionsInfo as $value) {
                        if (empty($value['resolutionChecked'])) {
                            continue;
                        }
                        $height = (int) ($value['resolution'] ?? 0);
                        if (isset($estimateTierRates[$height])) {
                            $estimateBitrates[$height] = $estimateTierRates[$height];
                            echo '<label class="estimate-resolution"><input type="checkbox" hidden disabled checked aria-describedby="estimateResolutionHelp" value="' . $height . '"> ' . $value['label'] . '</label>';
                        } else {
                            echo $value['label'];
                        }
                    }
                } else {
                    echo '<small class="text-warning">' . __('No resolutions available for encoding') . '</small>';
                }
                ?>
            </div>
            <p id="outputEstimate" class="outputEstimate text-muted" role="status" aria-live="polite" aria-atomic="true" hidden
               data-bitrates="<?php echo htmlspecialchars(json_encode((object) $estimateBitrates), ENT_QUOTES, 'UTF-8'); ?>"
               data-tier-rates="<?php echo htmlspecialchars(json_encode((object) $estimateTierRates), ENT_QUOTES, 'UTF-8'); ?>"
               data-mp4-limit="<?php echo $estimateMP4Limit; ?>"
               data-save-original="<?php echo empty($advancedCustom->saveOriginalVideoResolution) ? '0' : '1'; ?>"
               data-shared-audio="<?php echo empty($global['disableHLSAudioMultitrack']) ? '1' : '0'; ?>"
               data-hls-mp4="<?php echo empty($advancedCustom->autoConvertToMp4) ? '0' : '1'; ?>"
               data-auto-mp3="<?php echo empty($advancedCustom->autoConvertVideosToMP3) ? '0' : '1'; ?>"
               data-formats="<?php echo htmlspecialchars(json_encode([
                   'inputAutoHLS' => __('HLS'),
                   'inputAutoMP4' => __('MP4'),
                   'inputAutoWebm' => __('WebM'),
                   'inputAutoAudio' => __('Audio'),
                   'inputLow' => __('Low'),
                   'inputSD' => __('SD'),
                   'inputHD' => __('HD'),
                   'inputWebM' => __('WebM'),
               ]), ENT_QUOTES, 'UTF-8'); ?>"
               data-label="<?php echo htmlspecialchars(__('Estimated output size'), ENT_QUOTES, 'UTF-8'); ?>"
               data-about="<?php echo htmlspecialchars(__('about'), ENT_QUOTES, 'UTF-8'); ?>"
               data-total="<?php echo htmlspecialchars(__('in total'), ENT_QUOTES, 'UTF-8'); ?>"
               data-note="<?php echo htmlspecialchars(__('approximate, actual size varies'), ENT_QUOTES, 'UTF-8'); ?>"
               data-empty="<?php echo htmlspecialchars(__('Select at least one format and resolution'), ENT_QUOTES, 'UTF-8'); ?>"
               data-unavailable="<?php echo htmlspecialchars(__('Output size estimate unavailable'), ENT_QUOTES, 'UTF-8'); ?>"
               data-loading="<?php echo htmlspecialchars(__('Reading video information…'), ENT_QUOTES, 'UTF-8'); ?>"></p>
            <small id="estimateResolutionHelp" class="text-muted" hidden><?php echo htmlspecialchars(__('Resolution checkboxes change the estimate only. Encoding uses the configured resolutions.'), ENT_QUOTES, 'UTF-8'); ?></small>
        </div>
        <script src="view/js/outputEstimate.js"></script>
        <?php
        if (!empty($_REQUEST['callback'])) {
            $json = json_decode($_REQUEST['callback']);
            if (!empty($json)) {
                foreach ($json as $key => $value) {
                    // Request value on a page that holds the session's user and password: show it as text.
                    $text = is_scalar($value) ? (string) $value : json_encode($value);
                    echo '<strong>' . htmlentities($key) . '</strong>: ' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '<br>';
                }
                echo '<input type="hidden" class="callback" name="callback" id="callback" value="' . base64_encode(json_encode($json)) . '">';
            }
        }
        ?>
    </div>
</div>
