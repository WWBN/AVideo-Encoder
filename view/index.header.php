    <?php
    $streamerURL = Login::getAssetsStreamerURL();
    $safeStreamerURL = htmlspecialchars((string) $streamerURL, ENT_QUOTES, 'UTF-8');
    ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="">
    <meta name="author" content="">

    <title>Encoder</title>
    <?php if ($streamerURL !== '') { ?>
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo $safeStreamerURL; ?>videos/favicon.png" />
    <link rel="icon" type="image/png" href="<?php echo $safeStreamerURL; ?>videos/favicon.png" />
    <link rel="shortcut icon" href="<?php echo $safeStreamerURL; ?>videos/favicon.ico" sizes="16x16,24x24,32x32,48x48,144x144" />
    <meta name="msapplication-TileImage" content="<?php echo $safeStreamerURL; ?>videos/favicon.png">
    <?php } ?>

    <script src="<?php echo $global['webSiteRootURL']; ?>view/js/setTimezoneCookie.js" type="text/javascript"></script>
    <script src="<?php echo $global['webSiteRootURL']; ?>node_modules/jquery/dist/jquery.min.js" type="text/javascript"></script>
    <script>
        <?php $encoderRetrySession = function_exists('getPHPSessionIDURL') ? (string) getPHPSessionIDURL() : ''; ?>
        window.encoderRetryURL = <?php echo json_encode($global['webSiteRootURL'] . 'view/retryQueueItem.json.php' . ($encoderRetrySession !== '' ? '?' . $encoderRetrySession : ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.encoderCancelURL = <?php echo json_encode($global['webSiteRootURL'] . 'view/cancelQueueItem.json.php' . ($encoderRetrySession !== '' ? '?' . $encoderRetrySession : ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.encoderCancelLabels = <?php echo json_encode([
            'cancel' => function_exists('__') ? __('Cancel', true) : 'Cancel',
            'confirm' => function_exists('__') ? __('Cancel this waiting video?', true) : 'Cancel this waiting video?',
            'error' => function_exists('__') ? __('An error occurred', true) : 'An error occurred'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.encoderStalledLabels = <?php echo json_encode([
            'stalled' => function_exists('__') ? __('Stalled', true) : 'Stalled',
            'elapsed' => function_exists('__') ? __('No progress for %d min', true) : 'No progress for %d min'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.encoderStalledConfig = {seconds: 300};
        window.queueStepperLabels = <?php echo json_encode([
            'progress' => function_exists('__') ? __('Video progress', true) : 'Video progress',
            'download' => function_exists('__') ? __('Download', true) : 'Download',
            'encode' => function_exists('__') ? __('Encode', true) : 'Encode',
            'transfer' => function_exists('__') ? __('Transfer', true) : 'Transfer',
            'downloading' => function_exists('__') ? __('Downloading', true) : 'Downloading',
            'encoding' => function_exists('__') ? __('Encoding', true) : 'Encoding',
            'transferring' => function_exists('__') ? __('Transferring', true) : 'Transferring',
            'done' => function_exists('__') ? __('Done', true) : 'Done',
            'current' => function_exists('__') ? __('Current', true) : 'Current',
            'pending' => function_exists('__') ? __('Pending', true) : 'Pending',
            'failed' => function_exists('__') ? __('Failed', true) : 'Failed',
            'renditions' => function_exists('__') ? __('Extra renditions may still appear.', true) : 'Extra renditions may still appear.'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.encoderDelayLabels = <?php echo json_encode([
            'busy' => function_exists('__') ? __('Many videos are waiting to be encoded. If your video is queued, it is safe. Videos waiting or processing: %d.', true) : 'Many videos are waiting to be encoded. If your video is queued, it is safe. Videos waiting or processing: %d.',
            'delayed' => function_exists('__') ? __('Encoding may be delayed on our side. If your video is queued or processing, it is safe, so do not upload it again. Videos waiting or processing: %d.', true) : 'Encoding may be delayed on our side. If your video is queued or processing, it is safe, so do not upload it again. Videos waiting or processing: %d.',
            'close' => function_exists('__') ? __('Dismiss notice', true) : 'Dismiss notice'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.QUEUE_NOTIFY_LABELS = <?php echo json_encode([
            'on' => function_exists('__') ? __('Notify me when done', true) : 'Notify me when done',
            'off' => function_exists('__') ? __('Turn off notifications', true) : 'Turn off notifications',
            'done' => function_exists('__') ? __('Done', true) : 'Done',
            'failed' => function_exists('__') ? __('Failed', true) : 'Failed',
            'blocked' => function_exists('__') ? __('Notifications are blocked by your browser', true) : 'Notifications are blocked by your browser'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.encoderRetryLabels = <?php echo json_encode([
            'retry' => function_exists('__') ? __('Retry', true) : 'Retry',
            'waiting' => function_exists('__') ? __('Queued', true) : 'Queued',
            'confirmation' => function_exists('__') ? __('Requeued by user', true) : 'Requeued by user',
            'error' => function_exists('__') ? __('An error occurred', true) : 'An error occurred'
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
    <script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/queueRetry.js?cache=<?php echo is_file(__DIR__ . '/js/queueRetry.js') ? (int) filemtime(__DIR__ . '/js/queueRetry.js') : 0; ?>" type="text/javascript"></script>
    <script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/queueStalled.js?cache=<?php echo is_file(__DIR__ . '/js/queueStalled.js') ? (int) filemtime(__DIR__ . '/js/queueStalled.js') : 0; ?>" type="text/javascript"></script>
    <script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/queueStepper.js?cache=<?php echo is_file(__DIR__ . '/js/queueStepper.js') ? (int) filemtime(__DIR__ . '/js/queueStepper.js') : 0; ?>" type="text/javascript"></script>
    <script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/queueCancel.js?cache=<?php echo is_file(__DIR__ . '/js/queueCancel.js') ? (int) filemtime(__DIR__ . '/js/queueCancel.js') : 0; ?>" type="text/javascript"></script>
    <script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/queueNotify.js?cache=<?php echo is_file(__DIR__ . '/js/queueNotify.js') ? (int) filemtime(__DIR__ . '/js/queueNotify.js') : 0; ?>" type="text/javascript"></script>
    <script src="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>view/js/queueDelayNotice.js?cache=<?php echo is_file(__DIR__ . '/js/queueDelayNotice.js') ? (int) filemtime(__DIR__ . '/js/queueDelayNotice.js') : 0; ?>" type="text/javascript"></script>
    <link href="<?php echo $global['webSiteRootURL']; ?>node_modules/bootstrap/dist/css/bootstrap.min.css" rel="stylesheet" type="text/css" />
    <script src="<?php echo $global['webSiteRootURL']; ?>node_modules/bootstrap/dist/js/bootstrap.min.js" type="text/javascript"></script>
    <?php if ($streamerURL !== '') { ?>
    <script src="<?php echo $safeStreamerURL; ?>node_modules/sweetalert/dist/sweetalert.min.js" type="text/javascript"></script>
    <link href="<?php echo $safeStreamerURL; ?>node_modules/@fortawesome/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo $safeStreamerURL; ?>node_modules/jquery-toast-plugin/dist/jquery.toast.min.css" rel="stylesheet" type="text/css" />
    <script src="<?php echo $safeStreamerURL; ?>node_modules/jquery-toast-plugin/dist/jquery.toast.min.js" type="text/javascript"></script>

    <script src="<?php echo $safeStreamerURL; ?>view/js/script.js" type="text/javascript"></script>
    <script src="<?php echo $safeStreamerURL; ?>node_modules/js-cookie/dist/js.cookie.js" type="text/javascript"></script>
    <?php } ?>

    <script src="<?php echo $global['webSiteRootURL']; ?>view/js/polyfill.min.js" type="text/javascript"></script>

    <link rel="stylesheet" href="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/css/jquery.fileupload.css" />
    <link rel="stylesheet" href="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/css/jquery.fileupload-ui.css" />
    <!-- CSS adjustments for browsers with JavaScript disabled -->
    <noscript>
        <link rel="stylesheet" href="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/css/jquery.fileupload-noscript.css" />
    </noscript>
    <noscript>
        <link rel="stylesheet" href="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/css/jquery.fileupload-ui-noscript.css" />
    </noscript>
    <?php if ($streamerURL !== '') { ?>
    <link href="<?php echo $safeStreamerURL; ?>view/css/DataTables/datatables.min.css" rel="stylesheet" type="text/css" />
    <script src="<?php echo $safeStreamerURL; ?>view/css/DataTables/datatables.min.js" type="text/javascript"></script>
    <script src="<?php echo $safeStreamerURL; ?>view/js/avideoDataTable.js?cache=<?php echo filemtime(__FILE__); ?>" type="text/javascript"></script>
    <?php } ?>
    <script src="<?php echo $global['webSiteRootURL']; ?>view/js/encoderDataTable.js?cache=<?php echo filemtime(__DIR__ . '/js/encoderDataTable.js'); ?>" type="text/javascript"></script>

    <script src="<?php echo $global['webSiteRootURL']; ?>view/js/main.js?<?php echo filectime($global['systemRootPath'] . 'view/js/main.js'); ?>" type="text/javascript"></script>
    <link href="<?php echo $global['webSiteRootURL']; ?>view/css/style.css?<?php echo filectime($global['systemRootPath'] . 'view/css/style.css'); ?>" rel="stylesheet" type="text/css" />
    <link href="<?php echo $global['webSiteRootURL']; ?>view/css/update.css?<?php echo filemtime(__DIR__ . '/css/update.css'); ?>" rel="stylesheet" type="text/css" />
    <link href="<?php echo $global['webSiteRootURL']; ?>view/css/monitor.css?<?php echo filemtime(__DIR__ . '/css/monitor.css'); ?>" rel="stylesheet" type="text/css" />

    <?php if ($streamerURL !== '') { ?>
    <link href="<?php echo $safeStreamerURL; ?>view/css/main.css" rel="stylesheet" type="text/css" crossorigin="anonymous" />
    <?php } ?>
    <?php if (!empty($safeSignInBrandURL)) { ?>
    <link id="signInTheme" href="<?php echo $safeSignInBrandURL; ?>view/theme.css.php" rel="stylesheet" type="text/css" referrerpolicy="no-referrer" />
    <?php } elseif ($streamerURL !== '') { ?>
    <link href="<?php echo $safeStreamerURL; ?>view/theme.css.php" rel="stylesheet" type="text/css" />
    <?php } ?>
    <?php if ($streamerURL !== '') { ?>
    <link href="<?php echo $safeStreamerURL; ?>node_modules/animate.css/animate.min.css" rel="stylesheet" type="text/css" />


    <script src="<?php echo $safeStreamerURL; ?>view/js/jquery-ui/jquery-ui.min.js" type="text/javascript"></script>
    <link href="<?php echo $safeStreamerURL; ?>view/js/jquery-ui/jquery-ui.min.css" rel="stylesheet" type="text/css" />
    <?php } ?>
    <script>
        var webSiteRootPath = <?php echo json_encode((string) $global['webSiteRootPath'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var webSiteRootURL = <?php echo json_encode((string) $streamerURL, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var PHPSESSID = <?php echo json_encode((string) session_id(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var acceptFileTypes = /(\.|\/)(<?php echo implode('|', $global['allowed']); ?>)$/i;
    </script>

    <?php if ($streamerURL !== '') { ?>
    <link href="<?php echo $safeStreamerURL; ?>view/css/flagstrap/css/flags.css" rel="stylesheet" type="text/css" media="print" onload="this.media='all'" />
    <link href="<?php echo $safeStreamerURL; ?>view/bootstrap/bootstrapSelectPicker/css/bootstrap-select.min.css" rel="stylesheet" type="text/css" />
    <script src="<?php echo $safeStreamerURL; ?>view/bootstrap/bootstrapSelectPicker/js/bootstrap-select.js" type="text/javascript"></script>
    <?php } ?>

    <script>
        function changeLang() {
            document.getElementById('form_lang').submit();
        }

        <?php
        // Convert GET parameters into JavaScript object
        $getParams = json_encode($_GET, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

        // Convert POST parameters into JavaScript object (if session exists)
        $postParams = !empty($_POST) ? json_encode($_POST, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) : '{}';
        ?>

        function setTimezoneCookie() {
            var timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            var existingTimezone = getCookie('timezone');
            var url = new URL(window.location.href);
            var urlTimezone = url.searchParams.get("timezone");

            if (timezone !== existingTimezone) {
                document.cookie = "timezone=" + timezone + ";path=/";

                // Only reload if the timezone parameter is not in the URL or different
                if (timezone !== urlTimezone) {
                    var getParams = <?php echo $getParams; ?>; // PHP GET parameters
                    var postParams = <?php echo $postParams; ?>; // PHP POST parameters

                    // Convert objects to URL query string
                    Object.keys(getParams).forEach(key => url.searchParams.set(key, getParams[key]));
                    url.searchParams.set("timezone", timezone); // Add timezone parameter

                    // Create a form to submit POST data
                    var form = document.createElement("form");
                    form.method = "POST";
                    form.action = url.toString();

                    for (var key in postParams) {
                        if (postParams.hasOwnProperty(key)) {
                            var hiddenField = document.createElement("input");
                            hiddenField.type = "hidden";
                            hiddenField.name = key;
                            hiddenField.value = postParams[key];
                            form.appendChild(hiddenField);
                        }
                    }

                    document.body.appendChild(form);
                    form.submit(); // Auto-submit form to preserve POST data
                }
            }
        }
    </script>

    <style>
        <?php
        if (!empty($_GET['noNavbar'])) {
        ?>body,
        body>div.main-container {
            padding: 0;
        }

        <?php
        }
        ?>.bootstrap-select button.dropdown-toggle span.lanG {
            display: none
        }

        .queue-item-status-queue .queue-item-heading {
            flex-wrap: wrap;
        }

        .queue-item-heading .queue-cancel-btn {
            flex: 0 0 auto;
            margin-left: 4px;
        }

        @media (max-width: 767px), (pointer: coarse) {
            .queue-item-heading .queue-cancel-btn {
                min-height: 44px;
                padding: 8px 12px;
            }
        }

        .buttonLogoff {
            padding: 8px 12px !important;
            margin-top: 5px !important;
            border-radius: 4px !important;
        }

        .select_lang {
            padding: 5px 0 0 10px;
        }

        .select_lang .lanG {
            font-size: 11px;
            padding-left: 10px
        }

        .select_lang .dropdown-menu>li>a {
            padding: 3px 10px !important;
        }
    </style>
