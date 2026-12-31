<?php
$config = dirname(__FILE__) . '/../videos/configuration.php';
if (!file_exists($config)) {
    header("Location: install/index.php");
}
if (!empty($_POST['webSiteRootURL'])) {
    $_GET['webSiteRootURL'] = $_POST['webSiteRootURL'];
}
if (!empty($_POST['user'])) {
    $_GET['user'] = $_POST['user'];
}
if (!empty($_POST['pass'])) {
    $_GET['pass'] = $_POST['pass'];
}
//header('Access-Control-Allow-Origin: *');
require_once $config;
require_once '../objects/Encoder.php';
require_once '../objects/Configuration.php';
require_once '../objects/Format.php';
require_once '../objects/Streamer.php';
require_once '../objects/Login.php';
require_once '../objects/LocalEncoderPromotion.php';
require_once '../locale/function.php';

$isSignInLink = !empty($_GET['webSiteRootURL']) && !empty($_GET['user']) && !empty($_GET['pass']) && empty($_GET['justLogin']);
if ($isSignInLink) {
    Login::logoff();
}
$rows = Encoder::getAllQueue();
$config = new Configuration();
// Try the login cookies before any output, so the response can still set or clear them.
Login::isLogged();
$streamerURL = Streamer::getStreamerURL();

$config = new Configuration();

$updateFiles = getUpdatesFiles();

$ad = $config->getAutodelete();

if (empty($_COOKIE['format']) && !empty($_SESSION['format'])) {
    $_COOKIE['format'] = $_SESSION['format'];
}

$safeLang = htmlspecialchars(strtolower((string) @$_SESSION['lang']), ENT_QUOTES, 'UTF-8');
// The request may prefill the sign-in site, but index.header.php replaces $streamerURL and never uses
// the request's address for scripts.
$signInURL = $streamerURL;
$showSignIn = !Login::canUpload();
$autoSignIn = $isSignInLink && !empty($signInURL) && (Streamer::isSignInLinkTrusted($signInURL)
    || (trim((string) $config->getAllowedStreamersURL()) === '' && Streamer::isSameOriginSignInPost($signInURL)));
$safeSignInURL = htmlspecialchars((string) $signInURL, ENT_QUOTES, 'UTF-8');
// The theme and custom logo follow the automatic sign-in destination. Shared scripts keep their configured source.
$safeSignInBrandURL = '';
if ($showSignIn && $autoSignIn && filter_var($signInURL, FILTER_VALIDATE_URL)
    && Login::getSiteIdentity($signInURL) !== '' && parse_url($signInURL, PHP_URL_USER) === null) {
    $safeSignInBrandURL = rtrim($safeSignInURL, '/') . '/';
}
$safeRequestUser = htmlspecialchars((string) @$_REQUEST['user'], ENT_QUOTES, 'UTF-8');
$safeRequestPass = htmlspecialchars((string) @$_REQUEST['pass'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?php echo $safeLang; ?>">

<head>
    <?php
    include __DIR__ . '/index.header.php';
    if ($showSignIn) { ?>
        <link rel="stylesheet" href="<?php echo $global['webSiteRootURL']; ?>view/css/signIn.css?<?php echo filemtime(__DIR__ . '/css/signIn.css'); ?>" />
    <?php } elseif (Login::isAdmin()) { ?>
        <link rel="stylesheet" href="<?php echo $global['webSiteRootURL']; ?>view/css/admin.css?<?php echo filemtime($global['systemRootPath'] . 'view/css/admin.css'); ?>" />
    <?php } ?>
</head>

<body>
    <?php if ($showSignIn) { ?>
        <div id="pleaseWaitDialog" class="modal encoder-sign-in<?php echo $autoSignIn ? ' in' : ''; ?>"
             data-backdrop="false" data-keyboard="false" tabindex="-1" role="dialog" aria-modal="true"
             aria-labelledby="signInStatus">
            <div class="modal-dialog">
                <div class="modal-content">
                    <?php
                    // Only the selected Streamer's custom logo. Its /logo.png route can fall back to product branding.
                    if ($safeSignInBrandURL !== '') { ?>
                        <img id="signInLogo" hidden alt="" referrerpolicy="no-referrer"
                             src="<?php echo $safeSignInBrandURL; ?>videos/userPhoto/logo.png" />
                    <?php } ?>
                    <p id="signInStatus" role="status"><?php echo __('Signing in...'); ?></p>
                    <div class="progress" aria-hidden="true"><div class="progress-bar"></div></div>
                </div>
            </div>
        </div>
    <?php } ?>
    <?php
    if (empty($_GET['noNavbar'])) {
    ?>
        <nav class="navbar navbar-default navbar-fixed-top">
            <div class="container">
                <div class="navbar-header">
                    <a class="navbar-brand" href="<?php echo $safeStreamerURL; ?>">
                        <?php
                        if (Login::isLogged() && !empty($_SESSION['login']->siteLogo)) {
                            $safeSiteLogo = htmlspecialchars((string) $_SESSION['login']->siteLogo, ENT_QUOTES, 'UTF-8');
                        ?>
                            <img src="<?php echo $safeSiteLogo; ?>?<?php echo uniqid(); ?>" class="img img-responsive" />
                        <?php
                        }
                        ?>
                    </a>
                </div>
                <div id="navbar" class="navbar-collapse collapse">
                    <ul class="nav navbar-nav navbar-right">
                        <li>
                            <div class="navbar-lang-btn">
                                <div class="select_lang">
                                    <form method="post" action="" id="form_lang">
                                        <select class="selectpicker" data-width="fit" name="lang" onchange='changeLang();'>
                                            <?php
                                            $dir_lang = '../locale';
                                            if (file_exists($dir_lang) && is_dir($dir_lang)) {
                                                $scan_arr = scandir($dir_lang);
                                                $files_arr = array_diff($scan_arr, array('.', '..', 'function.php', 'locale.json.php', 'index.php'));
                                                foreach ($files_arr as $file_lang) {
                                                    $t_lang = basename($file_lang, '.php');
                                                    display_lang(json_decode($langs_codes, true), $t_lang);
                                                }
                                            }
                                            ?>
                                        </select>
                                    </form>
                                </div>
                            </div>
                        </li>
                        <?php
                        if (Login::isLogged()) {
                        ?>
                            <!--
                                    <li><a href="<?php echo $safeStreamerURL; ?>"><span class="glyphicon glyphicon-film"></span> Stream Site</a></li>
                                -->
                            <li><a href="logoff" class="buttonLogoff btn btn-default"><span class="glyphicon glyphicon-log-out"></span> <?php echo __('Logoff'); ?></a></li>

                        <?php
                        }
                        ?>
                    </ul>
                </div><!--/.nav-collapse -->
            </div>
        </nav>
        <?php if ($streamerURL !== '') { ?>
        <script>
            $(document).ready(function() {
                if (typeof $.fn.selectpicker === 'function') {
                    $('.selectpicker').selectpicker();
                }
            });
        </script>
        <?php } ?>
    <?php
    }
    ?>
    <div class="container-fluid main-container">
        <?php
        if ($showSignIn) {
        ?>
            <div class="row">
                <div class="col-xs-1 col-md-2"></div>
                <div class="col-xs-10 col-md-8 ">
                    <form class="form-compact well form-horizontal" id="loginForm"<?php echo $autoSignIn ? ' hidden' : ''; ?>>
                        <fieldset>
                            <legend><span class="icon-badge"><i class="fas fa-sign-in" aria-hidden="true"></i></span> <?php echo __('Please sign in'); ?></legend>
                            <div class="form-group">
                                <label class="col-md-4 control-label"><?php echo __('Streamer Site'); ?></label>
                                <div class="col-md-8 inputGroupContainer">
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="glyphicon glyphicon-globe"></i></span>
                                        <input id="siteURL" placeholder="http://www.your-tube-site.com" class="form-control" type="url" value="<?php echo $safeSignInURL; ?>" required />
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-4 control-label"><?php echo __('User'); ?></label>
                                <div class="col-md-8 inputGroupContainer">
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="glyphicon glyphicon-user"></i></span>
                                        <input id="inputUser" placeholder="<?php echo __('User'); ?>" class="form-control" type="text" value="<?php echo $safeRequestUser; ?>" required />
                                    </div>
                                </div>
                            </div>


                            <div class="form-group">
                                <label class="col-md-4 control-label"><?php echo __('Password'); ?></label>
                                <div class="col-md-8 inputGroupContainer">
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="glyphicon glyphicon-lock"></i></span>
                                        <input id="inputPassword" placeholder="<?php echo __('Password'); ?>" class="form-control" type="password" value="<?php echo $safeRequestPass; ?>" />
                                    </div>
                                </div>
                            </div>
                            <!-- Button -->
                            <div class="form-group">
                                <div class="col-md-12">
                                    <button type="submit" class="btn btn-success  btn-block" id="mainButton"><span class="fas fa-sign-in"></span> <?php echo __('Sign in'); ?></button>
                                </div>
                            </div>
                        </fieldset>

                    </form>
                </div>
                <div class="col-xs-1 col-md-2"></div>
            </div>
            <script>
                var encodedPass = <?php
                                    // if pass all parameters submit the form
                                    echo (!empty($safeSignInURL) && !empty($_REQUEST['user']) && !empty($_REQUEST['pass'])) ? 'true' : 'false';
                                    ?>;
                $(document).ready(function() {
                    var logo = document.getElementById('signInLogo');
                    if (logo) {
                        // A cached image may have finished loading before the handler was attached.
                        logo.hidden = !logo.naturalWidth;
                        logo.onload = function() { logo.hidden = false; };
                    }
                    var signInTheme = document.getElementById('signInTheme');
                    if (signInTheme) {
                        // A retry can switch sites. Never load CSS from an address typed into the form.
                        $('#siteURL').on('input change', function() {
                            signInTheme.disabled = this.value.replace(/\/+$/, '') !== this.defaultValue.replace(/\/+$/, '');
                        });
                    }

                    function showLoginError(message) {
                        modal.hidePleaseWait();
                        // A manual retry can target a different Streamer.
                        $('#signInLogo').remove();
                        $('#loginForm').prop('hidden', false);
                        <?php if ($streamerURL !== '') { ?>
                        // The scripts can come from another site than the one signing in, and that site may be down.
                        if (typeof swal === 'function') {
                            swal("<?php echo __('Sorry!'); ?>", message, "error");
                            return;
                        }
                        <?php } ?>
                        $('#loginForm [role="alert"]').remove();
                        $('<div class="alert alert-danger" role="alert"></div>').text(message).prependTo('#loginForm');
                    }
                    $('#loginForm').submit(function(evt) {
                        evt.preventDefault();
                        modal.showPleaseWait();
                        $.ajax({
                            url: 'login',
                            data: {
                                "user": $('#inputUser').val(),
                                "pass": $('#inputPassword').val(),
                                "siteURL": $('#siteURL').val(),
                                "encodedPass": encodedPass
                            },
                            type: 'post',
                            dataType: 'json',
                            timeout: 30000,
                            error: function() {
                                showLoginError("<?php echo __('We could not find your streamer site!'); ?>");
                            },
                            success: function(response) {
                                if (response && response.error) {
                                    showLoginError(response.error);
                                } else if (!response || !response.streamer) {
                                    showLoginError("<?php echo __('We could not find your streamer site!'); ?>");
                                } else if (!response.isLogged) {
                                    showLoginError("<?php echo __('Your user or password is wrong!'); ?>");
                                } else {
                                    var url = new URL(document.location);
                                    url.searchParams.append('justLogin', 1);
                                    url.searchParams.append('playlists_id', <?php echo intval(@$_REQUEST['playlists_id']); ?>);
                                    if (typeof response.PHPSESSID !== 'undefined' && response.PHPSESSID) {
                                        PHPSESSID = response.PHPSESSID;
                                        url.searchParams.append('PHPSESSID', response.PHPSESSID);
                                    }
                                    document.location = url;
                                }
                            }
                        });
                        return false;
                    });

                    // Only a changed value is a typed password: moving through the field with Tab keeps the link's one.
                    $('#inputPassword').on('input', function() {
                        encodedPass = false;
                    });

                    <?php
                    if ($isSignInLink && !empty($safeSignInURL)) {
                        if ($autoSignIn) {
                            echo '$(\'#loginForm\').submit()';
                        } else {
                            echo '$(\'<div class="alert alert-info" role="status"></div>\').text(' . json_encode(__('Check the Streamer Site, then click Sign in.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ').prependTo(\'#loginForm\');';
                            echo '$(\'#mainButton\').focus();';
                        }
                    }
                    ?>

                });
            </script>
        <?php
        } else {
            $advancedCustom = getAdvancedCustomizedObjectData();
            if (empty($advancedCustom)) {
                error_log("ERROR on get {$aURL} " . $json_file);
                $advancedCustom = new stdClass();
            }
            $localEncoderURL = EncoderLocalEncoderPromotion::getURL($_SESSION['login']->streamer ?? '', $advancedCustom);
            $localEncoderLaunchURL = EncoderLocalEncoderPromotion::getLaunchURL($global['webSiteRootURL'], $_SESSION['login']->streamer ?? '', $advancedCustom);
            $loginResult = null;
            if (!empty($_SESSION['login']->result)) {
                $loginResult = json_decode($_SESSION['login']->result);
            }

            $streamerVideoHLS = null;
            if (isset($_SESSION['login']->videoHLS)) {
                $streamerVideoHLS = !empty($_SESSION['login']->videoHLS);
            } elseif (is_object($loginResult) && isset($loginResult->videoHLS)) {
                $streamerVideoHLS = !empty($loginResult->videoHLS);
            } elseif (!empty($_SESSION['login']->isLogged)) {
                // The streamer login.json only sends videoHLS when the VideoHLS plugin is enabled,
                // so a logged-in response without it means HLS keys cannot be served
                $streamerVideoHLS = false;
            }

            if ($streamerVideoHLS === false) {
                $advancedCustom->doNotShowEncoderHLS = true;
                $advancedCustom->doNotShowEncoderAutomaticHLS = true;
            } else if ($streamerVideoHLS === true && !isset($advancedCustom->doNotShowEncoderHLS)) {
                $advancedCustom->doNotShowEncoderHLS = false;
                $advancedCustom->doNotShowEncoderAutomaticHLS = false;
            }

            $advancedCustom->encoderHLSDisabledReason = '';
            if (!empty($advancedCustom->doNotShowEncoderAutomaticHLS)) {
                if ($streamerVideoHLS === false) {
                    $advancedCustom->encoderHLSDisabledReason = __('HLS is disabled on your streamer settings (videoHLS is off).');
                } elseif ($streamerVideoHLS === null) {
                    $advancedCustom->encoderHLSDisabledReason = __('Encoder could not confirm HLS permission from your streamer login response.');
                } else {
                    $advancedCustom->encoderHLSDisabledReason = __('HLS was disabled by encoder advanced configuration.');
                }
            }
            fixAdvancedCustom($advancedCustom);
        ?>

            <div class="col-md-4" id="rightContainer">
                <div class="panel panel-default">
                    <div class="panel-heading tabbable-line">
                        <ul class="nav nav-tabs">
                            <li class="nav-item active  <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>">
                                <a data-toggle="tab" href="#basicOptions" class="nav-link"><i class="fas fa-cog"></i> <?php echo __('Basic'); ?></a>
                            </li>
                            <?php
                            if (empty($global['hideAdvanced'])) {
                            ?>
                                <li class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>">
                                    <a data-toggle="tab" href="#advancedOptions" class="nav-link"><i class="fas fa-cogs"></i> <?php echo __('Advanced'); ?></a>
                                </li>
                            <?php
                            }
                            ?>
                        </ul>
                    </div>
                    <div class="panel-body">
                        <div class="tab-content">
                            <div id="basicOptions" class="tab-pane fade in active">
                                <?php
                                include './index_shareVideos.php';
                                ?>
                            </div>
                            <div id="advancedOptions" class="tab-pane fade">
                                <?php
                                //include $global['systemRootPath'].'view/streamerResources/videoPoster.php';
                                include $global['systemRootPath'] . 'view/streamerResources/userGroups.php';
                                include $global['systemRootPath'] . 'view/streamerResources/status.php';
                                //include $global['systemRootPath'].'view/streamerResources/tags.php';
                                //include $global['systemRootPath'].'view/streamerResources/videoOwner.php';
                                include $global['systemRootPath'] . 'view/streamerResources/videosId.php';
                                include $global['systemRootPath'] . 'view/streamerResources/resolutions.php';
                                include $global['systemRootPath'] . 'view/streamerResources/info.php';
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- The main CSS file -->
            <div class="col-md-8">
                <div id="noNavbarPlaceholder"></div>
                <?php include $global['systemRootPath'] . 'view/monitorStatus.php'; ?>
                <div class="panel panel-default">
                    <div class="panel-heading tabbable-line">
                        <ul class="nav nav-tabs" id="mainTabs">
                            <li <?php
                                if (empty($_POST['updateFile'])) {
                                ?> class="nav-item active <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>" <?php
                                                                                                                                                } else {
                                                                                                                                                    ?> class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>" <?php
                                                                                                                                                                                                                                                            } ?>>
                                <a data-toggle="tab" href="#encoding" class="nav-link"><i class="fas fa-list-ul" aria-hidden="true"></i> <span><?php echo __('Sharing Queue'); ?></span></a>
                            </li>
                            <li class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>">
                                <a data-toggle="tab" href="#log" class="nav-link"><i class="fas fa-history" aria-hidden="true"></i> <span><?php echo __('Queue Log'); ?></span></a>
                            </li>

                            <?php
                            if (Login::isAdmin()) {
                                if (empty($global['disableConfigurations'])) {
                            ?>
                                    <li class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>">
                                        <a data-toggle="tab" href="#config" class="nav-link"><i class="fas fa-sliders-h" aria-hidden="true"></i> <span><?php echo __('Configurations'); ?></span></a>
                                    </li>
                                    <li <?php
                                        if (!empty($_POST['updateFile'])) {
                                        ?> class="nav-item active <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>" <?php
                                                                                                                                                        } else {
                                                                                                                                                            ?> class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>" <?php
                                                                                                                                                                                                                                                                    } ?>>
                                        <a data-toggle="tab" href="#update" class="nav-link"><i class="fas fa-wrench" aria-hidden="true"></i> <span><?php echo __('Update'); ?></span> <?php if (!empty($updateFiles)) { ?>
                                                <label class="label label-danger"><?php echo count($updateFiles); ?></label><?php } ?>
                                        </a>
                                    </li>
                                <?php
                                }
                                ?>
                                <li class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>">
                                    <a data-toggle="tab" href="#streamers" class="nav-link"><i class="fas fa-server" aria-hidden="true"></i> <span><?php echo __('Streamers'); ?></span></a>
                                </li>
                                <?php
                                // Initial dot from view/monitorStatus.php; the Monitor tab updates it after each refresh.
                                $monitorTabTone = 'muted';
                                if (isset($monitorReport)) {
                                    if ($monitorStopped || !empty($monitorReport['lastError'])) {
                                        $monitorTabTone = 'danger';
                                    } elseif ($monitorReport['tablesMissing'] || !empty($monitorReport['streamerIssues'])) {
                                        $monitorTabTone = 'warning';
                                    } else {
                                        $monitorTabTone = 'success';
                                    }
                                }
                                ?>
                                <li class="nav-item <?php echo getCSSAnimationClassAndStyle('animate__bounceInDown', 'tabsRight', 0.1); ?>">
                                    <a data-toggle="tab" href="#monitor" class="nav-link"><i class="fas fa-heartbeat" aria-hidden="true"></i> <span><?php echo __('Monitor'); ?></span> <i class="monitor-tab-dot text-<?php echo $monitorTabTone; ?>" aria-hidden="true"></i></a>
                                </li>
                            <?php
                            }
                            ?>
                        </ul>
                    </div>
                    <div class="panel-body">
                        <div class="tab-content">
                            <div id="encoding" class="tab-pane fade in active">
                                <div id="queueSummary" class="queue-summary" style="display: none;"></div>
                                <div id="queueEmptyState" class="queue-empty-state">
                                    <i class="fas fa-inbox" aria-hidden="true"></i>
                                    <?php echo __('No videos in the sharing queue'); ?>
                                </div>
                            </div>
                            <div id="log" class="tab-pane fade">
                                <div class="log-heading">
                                    <p class="text-muted"><?php echo __('Review video processing, status details and available actions.'); ?></p>
                                </div>
                                <table id="grid" class="table table-hover log-table">
                                    <caption class="sr-only"><?php echo __('Queue Log'); ?></caption>
                                    <thead>
                                        <tr>
                                            <th data-column-id="title" data-formatter="title"><?php echo __('Title'); ?></th>
                                            <th data-column-id="status" data-formatter="status"><?php echo __('Status'); ?></th>
                                            <th data-column-id="created" data-formatter="dates" data-order="desc"><?php echo __('Dates'); ?></th>
                                            <th data-column-id="commands" data-formatter="commands" data-sortable="false"><?php echo __('Actions'); ?></th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                            <?php
                            include './index_configurations.php';
                            ?>
                            <?php
                            if (Login::isAdmin()) {
                            ?>
                                <div id="streamers" class="tab-pane fade encoder-admin">
                                    <div class="admin-heading">
                                        <h2><?php echo __('Streamers'); ?></h2>
                                        <span id="streamerFeedback" role="status" aria-live="polite"><?php echo __('Changes are saved automatically.'); ?></span>
                                    </div>
                                    <p id="streamerHint"><?php echo __('Lower numbers are processed first.'); ?> <?php echo __('Admins can manage all sites on this encoder.'); ?></p>
                                    <table id="gridStreamer" class="table table-hover" aria-describedby="streamerHint">
                                        <caption class="sr-only"><?php echo __('Streamers'); ?></caption>
                                        <thead>
                                            <tr>
                                                <th data-column-id="siteURL" data-formatter="text"><?php echo __('Streamer Site'); ?></th>
                                                <th data-column-id="user" data-formatter="text"><?php echo __('User'); ?></th>
                                                <th data-column-id="priority" data-formatter="priority" data-width="134px"><?php echo __('Priority'); ?></th>
                                                <th data-column-id="isAdmin" data-formatter="admin" data-width="112px"><?php echo __('Admin'); ?></th>
                                                <th data-column-id="commands" data-formatter="commands" data-sortable="false" data-width="74px"><?php echo __('Actions'); ?></th>
                                            </tr>
                                        </thead>
                                    </table>
                                </div>
                            <?php
                                include $global['systemRootPath'] . 'view/monitorTab.php';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                $(function() {
                    var activeUploads = new Set();

                    function warnBeforeLeaving(event) {
                        event.preventDefault();
                        event.returnValue = true;
                    }

                    // Blueimp emits start and stop once per batch on the widget inside the upload pane.
                    $('#upload').on('fileuploadstart.encoderLeave', function(event) {
                        if (!activeUploads.size) {
                            window.addEventListener('beforeunload', warnBeforeLeaving);
                        }
                        activeUploads.add(event.target);
                    }).on('fileuploadstop.encoderLeave', function(event) {
                        if (activeUploads.delete(event.target) && !activeUploads.size) {
                            window.removeEventListener('beforeunload', warnBeforeLeaving);
                        }
                    });
                });
            </script>
            <script>
                var encodingNowIds = new Array();
                var localEncoderURL = <?php echo json_encode($localEncoderLaunchURL, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
                var localEncoderRetryLabel = <?php echo json_encode(__('Try this import on your computer with Local Encoder'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

                function localEncoderPageLink(source) {
                    var suffix = '#open=1';
                    try {
                        var url = new URL(source);
                        if (/^https?:$/.test(url.protocol) && !url.username && !url.password) {
                            suffix += '&url=' + encodeURIComponent(url.href);
                        }
                    } catch (error) { /* An empty/invalid source still opens the site guide. */ }
                    return localEncoderURL ? localEncoderURL + suffix : '';
                }

                function localEncoderImportLink(job) {
                    if (!localEncoderURL || !job.local_encoder_import_failed) {
                        return '';
                    }
                    return $('<a class="btn btn-default btn-sm" target="_blank" rel="noopener noreferrer"/>')
                        .attr('href', localEncoderPageLink(job.local_encoder_source_url)).text(localEncoderRetryLabel).prop('outerHTML');
                }

                function checkFiles() {
                    var path = $('#path').val();
                    if (!path) {
                        return false;
                    }
                    $.ajax({
                        url: 'listFiles.json?<?php echo getPHPSessionIDURL(); ?>',
                        data: {
                            "path": path
                        },
                        xhrFields: {
                            //withCredentials: true
                        },
                        type: 'post',
                        success: function(response) {
                            $('#files').empty();
                            if (response) {
                                for (i = 0; i < response.length; i++) {
                                    if (!response[i])
                                        continue;

                                    $('<li class="list-group-item"><span class="label label-success" style="display: none;"><span class="glyphicon glyphicon-ok"></span> <?php echo __('Added on queue'); ?>.. </span><div class="material-switch pull-right"><input id="someSwitchOption' + response[i].id + '" class="someSwitchOption" type="checkbox"/><label for="someSwitchOption' + response[i].id + '" class="label-primary"></label></div></li>')
                                        .appendTo('#files')
                                        .attr('id', 'li' + i)
                                        .attr('path', response[i].path)
                                        .append(escapeHTML(response[i].name));
                                }
                            }
                        }
                    });
                }

                function isAChannel() {
                    return /^(http(s)?:\/\/)?((w){3}.)?youtu(be|.be)?(\.com)?\/(channel|user).+/gm.test($('#inputVideoURL').val());
                }

                function escapeHTML(value) {
                    if (value === null || typeof value === 'undefined') {
                        return '';
                    }
                    return $('<div/>').text(String(value)).html();
                }

                // Address for a link built from a stored value: only http/https; null leaves the link without href.
                function httpLinkAddress(value, path) {
                    if (!/^https?:\/\//i.test(value)) {
                        return null;
                    }
                    return path ? value + (value.endsWith('/') ? '' : '/') + path : value;
                }

                function parseQueueReturnVars(value) {
                    if (value && typeof value === 'object') {
                        return value;
                    }
                    try {
                        return JSON.parse(value || '{}') || {};
                    } catch (error) {
                        // A legacy row without video metadata must still be readable/actionable.
                        return {};
                    }
                }

                var queueSummaryLabels = {
                    queue: "<?php echo __('Queued'); ?>",
                    downloading: "<?php echo __('Downloading'); ?>",
                    downloaded: "<?php echo __('Downloaded'); ?>",
                    encoding: "<?php echo __('Encoding'); ?>",
                    transferring: "<?php echo __('Transferring'); ?>",
                    packing: "<?php echo __('Packing'); ?>",
                    fixing: "<?php echo __('Fixing'); ?>",
                    done: "<?php echo __('Done'); ?>",
                    error: "<?php echo __('Error'); ?>"
                };

                // Shared per-status maps used by both createQueueItem() and updateQueueItemVisual().
                var queueStatusClasses = {
                    encoding: 'label-status-encoding',
                    downloading: 'label-status-downloading',
                    downloaded: 'label-status-downloaded',
                    queue: 'label-status-queue',
                    error: 'label-status-error',
                    done: 'label-status-done',
                    transferring: 'label-status-transferring',
                    packing: 'label-status-packing',
                    fixing: 'label-status-fixing'
                };

                var queueObsClass = {
                    error: 'text-danger',
                    encoding: 'text-info',
                    downloading: 'text-warning',
                    downloaded: 'text-success',
                    done: 'text-success',
                    queue: 'text-muted',
                    transferring: 'text-primary',
                    packing: 'text-primary',
                    fixing: 'text-primary'
                };

                var queueObsIcon = {
                    error: 'fas fa-exclamation-triangle',
                    encoding: 'fas fa-circle-notch fa-spin',
                    downloading: 'fas fa-circle-notch fa-spin',
                    downloaded: 'fas fa-check-circle',
                    done: 'fas fa-check-circle',
                    queue: 'fas fa-hourglass-half',
                    transferring: 'fas fa-circle-notch fa-spin',
                    packing: 'fas fa-circle-notch fa-spin',
                    fixing: 'fas fa-circle-notch fa-spin'
                };

                var originalTitle = (typeof document !== 'undefined' && document.title) || '';
                var queueProgressById = {};
                var queueWasWorking = false;

                // Shows the average progress, a done mark or the normal title in the browser tab.
                function updateTabTitle(queueList) {
                    var list = Array.isArray(queueList) ? queueList : [];
                    var activeStatuses = ['encoding', 'downloading', 'downloaded', 'queue'];
                    var sum = 0;
                    var active = 0;
                    var done = 0;
                    list.forEach(function(item) {
                        var status = String(item.status || '').toLowerCase();
                        if (status === 'done') {
                            done++;
                        }
                        if (activeStatuses.indexOf(status) === -1) {
                            return;
                        }
                        var value = parseFloat(typeof item.progress !== 'undefined' ? item.progress : queueProgressById[item.id]);
                        sum += isNaN(value) ? 0 : Math.min(100, Math.max(0, value));
                        active++;
                    });
                    if (active > 0) {
                        queueWasWorking = true;
                        document.title = Math.round(sum / active) + '% \u00b7 ' + originalTitle;
                    } else if (done > 0 && queueWasWorking) {
                        document.title = '\u2714 ' + queueSummaryLabels.done + ' \u00b7 ' + originalTitle;
                    } else {
                        if (!list.length) {
                            queueWasWorking = false;
                        }
                        document.title = originalTitle;
                    }
                }

                function updateQueueSummary(queueList) {
                    updateTabTitle(queueList);
                    var counts = {};
                    (queueList || []).forEach(function(item) {
                        var status = (item.status || '').toLowerCase();
                        counts[status] = (counts[status] || 0) + 1;
                    });

                    var html = '';
                    Object.keys(queueSummaryLabels).forEach(function(status) {
                        if (!counts[status]) {
                            return;
                        }
                        html += '<span class="label label-status-' + status + '">' + queueSummaryLabels[status] + ': ' + counts[status] + '</span> ';
                    });

                    if (html) {
                        $('#queueSummary').html(html).show();
                    } else {
                        $('#queueSummary').hide();
                    }
                }

                function setDownloadProgress(id, progress, setText) {
                    var selector = "#downloadProgress" + id;
                    progress = parseInt(progress);

                    $(selector).slideDown();
                    if (progress < 0) {
                        progress = 0;
                    } else if (progress > 100) {
                        progress = 100;
                    }
                    var text = "<strong><?php echo __('Downloading'); ?></strong> " + progress + '%';
                    if (progress < 100) {
                        $(selector).addClass('active');
                        $(selector).find('.progress-bar').removeClass('progress-bar-success');
                        $(selector).find('.progress-bar').addClass('progress-bar-danger');
                    } else {
                        text = "<strong><?php echo __('Downloaded'); ?></strong>";
                        $(selector).removeClass('active');
                        $(selector).find('.progress-bar').removeClass('progress-bar-danger');
                        $(selector).find('.progress-bar').addClass('progress-bar-success');
                    }
                    if (setText) {
                        $("#encodingProgress" + id).find('.progress-completed').html(text);
                    }

                    //console.log('progress-bar', progress);
                    $(selector).find('.progress-bar').css({
                        'width': progress + '%'
                    });
                }

                function updateQueueItemVisual(queueItem) {
                    const id = queueItem.id;
                    const selector = '#encodeProgress' + id;

                    if (!$(selector).length) {
                        // Item ainda não existe, será criado por createQueueItem
                        return;
                    }

                    const status = queueItem.status.toLowerCase();
                    const statusText = status.toUpperCase();

                    // Atualiza status label
                    const statusLabel = $(selector).find('.label-status');
                    statusLabel.removeClass().addClass('label label-status ' + (queueStatusClasses[status] || 'label-default')).text(statusText);

                    // Atualiza a cor de destaque (borda) do card conforme o status
                    $(selector).removeClass(Object.keys(queueStatusClasses).map(function(s) {
                        return 'queue-item-status-' + s;
                    }).join(' ')).addClass('queue-item-status-' + status);

                    // Atualiza título e nome, se quiser:
                    $(selector).find('.progress-type').html(`<strong>${escapeHTML(queueItem.title)}</strong>`);
                    $(selector).find('.progress-completed').text(queueItem.name || '');

                    // Atualiza a etapa atual (status_obs)
                    const status_obs = (queueItem.recovery_message || queueItem.status_obs)?.trim();
                    $(selector).find('.local-encoder-import-help').remove();
                    var localEncoderLink = localEncoderImportLink(queueItem);
                    if (localEncoderLink) {
                        $('<p class="local-encoder-import-help"/>').append(localEncoderLink).appendTo($(selector));
                    }
                    const stage = $(selector).find('.queue-item-stage');
                    if (status_obs) {
                        stage.removeClass(Object.keys(queueObsClass).map(function(s) {
                            return queueObsClass[s];
                        }).join(' ')).addClass(queueObsClass[status] || 'text-muted');
                        stage.find('.queue-item-stage-icon').attr('class', 'queue-item-stage-icon ' + (queueObsIcon[status] || 'fas fa-info-circle'));
                        stage.find('.queue-item-stage-text').text(status_obs);
                        stage.show();
                    } else {
                        stage.hide();
                    }
                }


                function setEncodingProgress(id, progress, text) {
                    var selector = "#encodingProgress" + id;
                    if (!isNaN(progress)) {
                        progress = parseInt(progress);
                        $(selector).slideDown().removeClass('stage-pending');
                        if (progress < 0) {
                            progress = 0;
                        } else if (progress > 100) {
                            progress = 100;
                        }
                        $(selector).find('.progress-completed').html("<strong>" + escapeHTML(text) + "</strong> <span class=\"badge\">" + progress + '%</span>');
                        $(selector).find('.progress-bar').css({
                            'width': progress + '%'
                        });
                        if (progress < 100) {
                            $(selector).addClass('active');
                            $(selector).find('.progress-bar').removeClass('progress-bar-success progress-bar-info');
                            $(selector).find('.progress-bar').addClass('progress-bar-primary');

                        } else {
                            $(selector).removeClass('active');
                            $(selector).find('.progress-bar').removeClass('progress-bar-primary progress-bar-info');
                            $(selector).find('.progress-bar').addClass('progress-bar-success');

                        }
                        setDownloadProgress(id, 100, false);
                    }
                }

                // While a job is "encoding" but ffmpeg hasn't started writing its progress file yet
                // (thumbnail/GIF/WEBP generation, per-track audio extraction, MP3/MP4 auto-convert),
                // fill the bar so its striped animation is visible instead of a stuck-looking 0%.
                // The status_obs box (see updateQueueItemVisual) shows exactly which stage this is.
                function setEncodingStagePending(id, text) {
                    var selector = "#encodingProgress" + id;
                    $(selector).slideDown().addClass('active stage-pending');
                    $(selector).find('.progress-bar')
                        .removeClass('progress-bar-success progress-bar-primary')
                        .addClass('progress-bar-info')
                        .css({
                            'width': '100%'
                        });
                    $(selector).find('.progress-completed').html("<strong>" + escapeHTML(text) + "</strong> <span class=\"badge\">" + escapeHTML("<?php echo __('Preparing'); ?>") + "</span>");
                }

                // Chips shown under the progress bars while a job is actively downloading
                // or encoding (see parseProgress()/getYoutubeDlProgress() on the PHP side).
                var metaChipConfig = [{
                        cls: 'eta',
                        prop: 'remainTimeHuman',
                        label: "<?php echo __('Time remaining'); ?>"
                    },
                    {
                        cls: 'speed',
                        prop: 'speed',
                        label: "<?php echo __('Speed'); ?>"
                    },
                    {
                        cls: 'fps',
                        prop: 'fps',
                        label: 'FPS',
                        suffix: ' fps'
                    },
                    {
                        cls: 'bitrate',
                        prop: 'bitrate',
                        label: "<?php echo __('Bitrate'); ?>"
                    },
                    {
                        cls: 'size',
                        prop: 'size',
                        label: "<?php echo __('Size'); ?>"
                    }
                ];

                function updateEncodingMeta(id, stat) {
                    var container = $('#queueItemMeta' + id);
                    if (!container.length) {
                        return;
                    }
                    var hasData = false;
                    metaChipConfig.forEach(function(cfg) {
                        var chip = container.find('.meta-' + cfg.cls);
                        var value = stat ? stat[cfg.prop] : '';
                        if (value) {
                            chip.attr('title', cfg.label).find('.meta-value').text(value + (cfg.suffix || ''));
                            chip.show();
                            hasData = true;
                        } else {
                            chip.hide();
                        }
                    });
                    container.toggle(hasData);
                }

                var renditionLabels = <?php echo json_encode([
                    'low' => __('Low'),
                    'sd' => __('SD'),
                    'hd' => __('HD'),
                    'hls' => 'HLS',
                    'webm' => 'WebM',
                    'waiting' => __('Waiting'),
                    'converting' => __('Converting'),
                    'ready' => __('Ready'),
                    'failed' => __('Failed'),
                    'renditions' => __('Renditions')
                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
                var renditionFormatById = {};
                var renditionIcons = {
                    waiting: 'fas fa-hourglass-half',
                    converting: 'fas fa-circle-notch fa-spin',
                    ready: 'fas fa-check',
                    failed: 'fas fa-exclamation-triangle'
                };
                var renditionDefs = [
                    {key: 'low', re: /\blow\b/i},
                    {key: 'sd', re: /\bsd\b/i},
                    {key: 'hd', re: /\bhd\b/i},
                    {key: 'hls', re: /\bhls\b/i},
                    {key: 'webm', re: /web\s?m/i}
                ];

                // State comes from the job status and its current step text, not from a separate flag.
                // Without a recognisable step, the whole job shares one coarse state.
                function renditionChipStates(text, status, step) {
                    var chips = renditionDefs.filter(function(d) {
                        return d.re.test(text);
                    });
                    if (!chips.length) {
                        chips = [{key: 'other', re: null}];
                    }
                    var current = -1;
                    for (var i = 0; i < chips.length; i++) {
                        if (chips[i].re && chips[i].re.test(step || '')) {
                            current = i;
                            break;
                        }
                    }
                    status = String(status || '').toLowerCase();
                    return chips.map(function(chip, index) {
                        var state = 'waiting';
                        if (status === 'done' || status === 'packing' || status === 'transferring') {
                            state = 'ready';
                        } else if (status === 'error') {
                            state = current < 0 || index === current ? 'failed' : (index < current ? 'ready' : 'waiting');
                        } else if (status === 'encoding') {
                            state = current < 0 ? 'converting' : (index < current ? 'ready' : (index === current ? 'converting' : 'waiting'));
                        }
                        return {key: chip.key, state: state};
                    });
                }

                function renderRenditionChips(item, step) {
                    var box = $('#encodeProgress' + item.id).find('.rendition-chips');
                    var text = String(item.format || renditionFormatById[item.id] || '');
                    // The format is learned from the Queue Log rows; without it no chips are drawn.
                    if (!box.length || !text) {
                        return;
                    }
                    var chips = renditionChipStates(text, item.status, step);
                    var signature = JSON.stringify(chips);
                    if (box.data('signature') === signature) {
                        return;
                    }
                    box.attr('aria-label', renditionLabels.renditions);
                    box.data('signature', signature).empty();
                    chips.forEach(function(chip) {
                        $('<span/>').addClass('rendition-chip rendition-chip--' + chip.state)
                            .append($('<i aria-hidden="true"/>').addClass(renditionIcons[chip.state]))
                            .append($('<span/>').text(' ' + (renditionLabels[chip.key] || text) + ': ' + renditionLabels[chip.state]))
                            .appendTo(box);
                    });
                }

                var checkProgressTimeout = 2000; //2 seconds while something is actively downloading/encoding
                var queueWaitLabels = <?php echo json_encode([
                    'position' => __('Position %s of %s'),
                    'short' => __('under a minute'),
                    'minutes' => __('%s min'),
                    'hours' => __('%s h %s min'),
                    'estimate' => __('Estimated wait')
                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

                function formatQueueWait(seconds) {
                    if (!Number.isSafeInteger(seconds) || seconds <= 0) {
                        return '';
                    }
                    if (seconds < 60) {
                        return '~' + queueWaitLabels.short;
                    }
                    const minutes = Math.round(seconds / 60);
                    if (minutes < 60) {
                        return '~' + queueWaitLabels.minutes.replace('%s', minutes);
                    }
                    return '~' + queueWaitLabels.hours.replace('%s', Math.floor(minutes / 60)).replace('%s', minutes % 60);
                }

                function updateQueueWait(card, item) {
                    const position = item.queue_position;
                    const total = item.queue_waiting_total;
                    const waiting = typeof item.status === 'string' && item.status.toLowerCase() === 'queue'
                        && Number.isSafeInteger(position) && position > 0
                        && Number.isSafeInteger(total) && total >= position;
                    const wait = waiting ? formatQueueWait(item.queue_wait_seconds) : '';
                    let label = waiting ? queueWaitLabels.position.replace('%s', position).replace('%s', total) : '';
                    if (wait) {
                        label += ' · ' + wait;
                    }
                    const badge = card.find('.queue-position');
                    if (badge.text() !== label) {
                        badge.text(label);
                    }
                    badge.attr('title', wait ? queueWaitLabels.estimate : null).toggle(!!label);
                }

                function checkProgress() {
                    $.ajax({
                        url: 'status?<?php echo getPHPSessionIDURL(); ?>',
                        xhrFields: {
                            //withCredentials: true
                        },
                        success: function(response) {
                            queueProgressById = {};
                            (response.encoding || []).forEach(function(job, index) {
                                var stat = (response.encoding_status || [])[index];
                                if (stat && stat.progress) {
                                    queueProgressById[job.id] = stat.progress;
                                }
                            });
                            (response.downloading || []).forEach(function(job, index) {
                                var stat = (response.download_status || [])[index];
                                if (stat && stat.progress) {
                                    queueProgressById[job.id] = stat.progress;
                                }
                            });
                            updateQueueSummary(response.queue_list);
                            // A finished job can leave the active list between two polls.
                            const visibleCards = new Set(response.queue_list.map(function(item) {
                                return 'encodeProgress' + item.id;
                            }));
                            $('#encoding .queue-item-status-queue').each(function() {
                                if (!visibleCards.has(this.id)) {
                                    updateQueueWait($(this), {});
                                }
                            });
                            if (response.queue_list.length) {
                                for (i = 0; i < response.queue_list.length; i++) {
                                    const item = response.queue_list[i];
                                    if ($('#encodeProgress' + item.id).length) {
                                        updateQueueItemVisual(item);
                                    } else {
                                        createQueueItem(item, response.queue_list[i - 1]);
                                    }
                                    updateQueueWait($('#encodeProgress' + item.id), item);
                                    renderRenditionChips(item, item.status_obs || '');
                                }
                            }

                            // Actively downloading (yt-dlp/import): live % + speed/ETA chips.
                            if (response.downloading && response.downloading.length > 0) {
                                for (i = 0; i < response.downloading.length; i++) {
                                    var downloadingId = response.downloading[i].id;
                                    var downloadStat = response.download_status[i];
                                    if (downloadStat) {
                                        setDownloadProgress(downloadingId, downloadStat.progress, true);
                                        updateEncodingMeta(downloadingId, {
                                            remainTimeHuman: downloadStat.eta,
                                            speed: downloadStat.speed
                                        });
                                    }
                                }
                            }

                            // Fully downloaded, waiting on the encode queue: force the bar to 100%
                            // (more reliable than a possibly-stale/cleared download progress file).
                            if (response.downloaded.length > 0) {
                                for (i = 0; i < response.downloaded.length; i++) {
                                    setDownloadProgress(response.downloaded[i].id, 100, true);
                                }
                            }

                            // Actively encoding: percentage, format name and live ffmpeg stats.
                            var newEncodingNowIds = [];
                            if (response.encoding.length > 0) {
                                for (i = 0; i < response.encoding.length; i++) {
                                    newEncodingNowIds.push(response.encoding[i].id);
                                }
                                for (i = 0; i < response.encoding.length; i++) {
                                    var encodingId = response.encoding[i].id;
                                    var encodingStat = response.encoding_status[i];
                                    if (encodingStat && encodingStat.progress) {
                                        setEncodingProgress(encodingId, encodingStat.progress, response.encoding[i].name || '');
                                        updateEncodingMeta(encodingId, encodingStat);
                                    } else {
                                        // Pre-processing stage (thumbnails/audio tracks/etc.): no numeric
                                        // % yet, see the status_obs box below the bar for what's happening.
                                        setEncodingStagePending(encodingId, response.encoding[i].name || '');
                                    }
                                }
                            }

                            // Any id that fell out of the encoding set (moved on to packing/fixing/
                            // transferring/done/error, or errored out before finishing) gets its card removed.
                            for (i = 0; i < encodingNowIds.length; i++) {
                                if (newEncodingNowIds.indexOf(encodingNowIds[i]) == -1) {
                                    removeQueueItem(encodingNowIds[i]);
                                }
                            }
                            encodingNowIds = newEncodingNowIds;

                            if (response.transferring.length > 0) {
                                for (i = 0; i < response.transferring.length; i++) {
                                    removeQueueItem(response.transferring[i].id);
                                }
                            }

                            var isActive = response.encoding.length > 0 || (response.downloading && response.downloading.length > 0);
                            setTimeout(function() {
                                checkProgress();
                            }, isActive ? checkProgressTimeout : checkProgressTimeout * 2);
                        }
                    });
                }

                var checkProgressRemoveTimeout = [];
                var createQueueTemplate = <?php echo json_encode(file_get_contents($global['systemRootPath'] . 'view/encodeProgressTemplate.html')); ?>;

                function createQueueItem(queueItem, queueItemAfter) {
                    clearTimeout(checkProgressRemoveTimeout[queueItem.id]);
                    if ($('#encodeProgress' + queueItem.id).length) {
                        return false;
                    }

                    const status = queueItem.status.toLowerCase();

                    const itemsArray = {
                        id: queueItem.id,
                        priority: queueItem.streamer_priority,
                        statusText: status.toUpperCase(),
                        statusLabelClass: 'label label-status ' + (queueStatusClasses[status] || 'label-default')
                    };

                    const item = $(arrayToTemplate(itemsArray, createQueueTemplate));
                    // Keep site, title and format out of template replacements. updateQueueItemVisual fills the latter two.
                    item.find('.queue-item-site').text(queueItem.streamer_site || '').attr('href', httpLinkAddress(queueItem.streamer_site));

                    $('#queueEmptyState').hide();
                    if (typeof queueItemAfter === 'undefined' || !$("#encodeProgress" + queueItemAfter.id).length) {
                        $("#encoding").append(item);
                    } else {
                        item.insertAfter("#encodeProgress" + queueItemAfter.id);
                    }
                    updateQueueItemVisual(queueItem);
                }


                function removeQueueItem(id) {
                    checkProgressRemoveTimeout[id] = setTimeout(function() {
                        $("#encodeProgress" + id).fadeOut("slow", function() {
                            $(this).remove();
                            if (!$('#encoding').find('.queue-item').length) {
                                $('#queueEmptyState').show();
                            }
                        });
                        $("#downloadProgress" + id).slideUp("fast", function() {
                            $(this).remove();
                        });
                    }, 3000);
                }

                var streamerMaxFileSize = 0;

                $(document).ready(function() {
                    <?php // Queue templates, format cookies and site status depend on the Streamer.
                    if ($streamerURL !== '') { ?>
                    checkProgress();

                    $("input[name='format']").click(function() {
                        Cookies.set('format', $(this).attr('id'), {
                            sameSite: 'None'
                        });
                    });

                    var streamerURL = webSiteRootURL;
                    <?php
                    /**
                     * If you are over https change the URL to https
                     */
                    $url = parse_url($global['webSiteRootURL']);
                    if ($url['scheme'] == 'https') {
                    ?>
                        streamerURL = streamerURL.replace(/^http:\/\//i, 'https://');
                    <?php
                    }
                    ?>
                    $.ajax({
                        url: streamerURL + 'status',
                        xhrFields: {
                            //withCredentials: true
                        },
                        success: function(response) {
                            $('#max_file_size').text(response.max_file_size);
                            streamerMaxFileSize = response.file_upload_max_size;
                            $('#currentStorageUsage').text((response.currentStorageUsage / 60).toFixed(2) + " <?php echo __('Minutes'); ?>");
                        }
                    });

                    <?php } ?>

                    $("#addQueueBtn").click(function() {
                        $('#files li').each(function() {
                            if ($(this).find('.someSwitchOption').is(":checked")) {
                                var id = $(this).attr('id');
                                $.ajax({
                                    url: 'queue?<?php echo getPHPSessionIDURL(); ?>',
                                    data: {
                                        "fileURI": $(this).attr('path'),
                                        "audioOnly": $('#inputAudioOnly').is(":checked"),
                                        "spectrum": $('#inputAudioSpectrum').is(":checked"),
                                        "webm": $('#inputWebM').is(":checked"),
                                        "inputHLS": $('#inputHLS').is(":checked"),
                                        "inputLow": $('#inputLow').is(":checked"),
                                        "inputSD": $('#inputSD').is(":checked"),
                                        "inputHD": $('#inputHD').is(":checked"),
                                        "inputAutoHLS": $('#inputAutoHLS').is(":checked"),
                                        "inputAutoMP4": $('#inputAutoMP4').is(":checked"),
                                        "inputAutoWebm": $('#inputAutoWebm').is(":checked"),
                                        "inputAutoAudio": $('#inputAutoAudio').is(":checked"),
                                        "categories_id": $('#bulk_categories_id').val(),
                                        "releaseDate": $('#bulk_releaseDate').val(),
                                        "callback": $('#callback').val(),
                                        "usergroups_id": $(".usergroups_id:checked").map(function() {
                                            return $(this).val();
                                        }).get()
                                    },
                                    xhrFields: {
                                        //withCredentials: true
                                    },
                                    type: 'post',
                                    success: function(response) {
                                        $('#' + id).find('.label').fadeIn();
                                    }
                                });
                            }

                        })

                    });

                    $("#pathBtn").click(function() {
                        checkFiles();
                    });

                    $("#checkBtn").click(function() {
                        $('#files').find('input:checkbox').prop('checked', true);
                    });
                    $("#uncheckBtn").click(function() {
                        $('#files').find('input:checkbox').prop('checked', false);
                    });

                    function adminFeedback(selector, saved) {
                        var message = saved ? <?php echo json_encode(__('Changes saved.')); ?> : <?php echo json_encode(__('Could not save changes. Please try again.')); ?>;
                        $(selector).toggleClass('text-danger', !saved).toggleClass('text-success', saved).text(message);
                    }

                    $('#config').on('input change', 'input, textarea, select', function() {
                        $('#configFeedback').removeClass('text-danger text-success').text(<?php echo json_encode(__('Unsaved changes')); ?>);
                    });

                    $('#saveConfig').click(function() {
                        var button = $(this).prop('disabled', true);
                        modal.showPleaseWait();
                        var formats = new Array();
                        var count = 0;
                        $(".formats").each(function(index) {
                            var id = $(this).attr('id');
                            var parts = id.split("_");
                            formats[count++] = [parts[1], $(this).val()];
                        });

                        var resolutions = $("input[name='resolutions']:checked").map(function() {
                            return $(this).val();
                        }).toArray();

                        $.ajax({
                            url: 'saveConfig?<?php echo getPHPSessionIDURL(); ?>',
                            data: {
                                "formats": formats,
                                "allowedStreamers": $("#allowedStreamers").val(),
                                "defaultPriority": $("#defaultPriority").val(),
                                "autodelete": $("#autodelete").is(":checked"),
                                "gpuEncoder": $("#gpuEncoder").is(":checked"),
                                "resolutions": resolutions,
                                "csrfToken": <?php echo json_encode(getEncoderAdminCSRFToken()); ?>
                            },
                            type: 'post',
                            dataType: 'json',
                            success: function(response) {
                                adminFeedback('#configFeedback', !!response && response.error === false);
                            },
                            error: function() {
                                adminFeedback('#configFeedback', false);
                            },
                            complete: function() {
                                button.prop('disabled', false);
                                modal.hidePleaseWait();
                            }
                        });
                        return false;
                    });


                    $('#downloadForm').submit(function(evt) {
                        evt.preventDefault();
                        var videos_id = $('#update_video_id').val();
                        if (videos_id) {
                            swal({
                                    title: "<?php echo __('You will overwrite the video ID:'); ?> " + videos_id,
                                    text: "<?php echo __('The video will be replaced with this new file, are you sure you want to proceed?'); ?>",
                                    icon: "warning",
                                    buttons: true,
                                    dangerMode: true,
                                })
                                .then(function(confirm) {
                                    if (confirm) {
                                        submitDownloadForm();
                                    }
                                });
                        } else {
                            submitDownloadForm();
                        }
                        return false;
                    });

                    $('#inputAudioOnly').change(function() {
                        if ($(this).is(":checked")) {
                            $('#webm').fadeOut("slow", function() {
                                $('#spectrum').fadeIn();
                            });
                        } else {
                            $('#spectrum').fadeOut("slow", function() {
                                $('#webm').fadeIn();
                            });
                        }
                    });

                    <?php if ($streamerURL !== '') { ?>
                    var grid = encoderDataTable("#grid", {
                        url: "queue.json?<?php echo getPHPSessionIDURL(); ?>",
                        options: {
                            autoWidth: false,
                            avideoControls: {refresh: false, columns: false},
                            drawCallback: function() {
                                var table = this.api();
                                if (table.search()) {
                                    $(table.table().body()).find('.dataTables_empty').text(<?php echo json_encode(__('No matching videos found')); ?>);
                                }
                            },
                            dom: '<"log-toolbar"<"log-toolbar-actions"B><"log-toolbar-length"l><"log-toolbar-search"f>>rt<"log-footer"ip>',
                            buttons: [
                                {text: '<i class="fas fa-sync" aria-hidden="true"></i> ' + <?php echo json_encode(__('Refresh')); ?>, action: function(e, dt) { dt.ajax.reload(null, false); }},
                                {extend: 'colvis', text: <?php echo json_encode(__('Columns')); ?>}
                            ],
                            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, <?php echo json_encode(__('All')); ?>]],
                            language: <?php echo json_encode([
                                'search' => __('Search'),
                                'searchPlaceholder' => __('Search for a video'),
                                'lengthMenu' => __('Show _MENU_ entries'),
                                'info' => __('Showing _START_ to _END_ of _TOTAL_ entries'),
                                'infoEmpty' => __('No entries to display'),
                                'infoFiltered' => '',
                                'emptyTable' => __('No videos in the queue log'),
                                'zeroRecords' => __('No matching videos found'),
                                'paginate' => ['previous' => __('Previous'), 'next' => __('Next')],
                                'aria' => ['sortAscending' => __('Sort ascending'), 'sortDescending' => __('Sort descending')]
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>
                        },
                        formatters: {
                            "commands": function(column, row) {
                                var returnVars = parseQueueReturnVars(row.return_vars);
                                var actions = $('<div class="log-actions"/>');
                                var buttons = [
                                    [returnVars.videos_id, 'editFile', 'glyphicon-edit', <?php echo json_encode(__('Edit')); ?>, 'btn-default'],
                                    [row.status === 'done' || row.status === 'transferring', 'sendFileQueue', 'glyphicon-send', <?php echo json_encode(__('Send Notify')); ?>, 'btn-default'],
                                    [['queue', 'encoding', 'packing', 'transferring'].indexOf(row.status) === -1, 'reQueue', 'glyphicon-refresh', <?php echo json_encode(__('Re-Queue')); ?>, 'btn-default'],
                                    [row.status === 'error' || row.status === 'done', 'recheckOutput', 'glyphicon-check', <?php echo json_encode(__('Recheck')); ?>, 'btn-default'],
                                    [row.status === 'error' || row.status === 'done', 'renewOutputAccess', 'glyphicon-lock', <?php echo json_encode(__('Renew site access')); ?>, 'btn-default'],
                                    [true, 'deleteQueue', 'glyphicon-trash', <?php echo json_encode(__('Delete Queue')); ?>, 'btn-danger']
                                ];
                                buttons.forEach(function(button) {
                                    if (!button[0]) { return; }
                                    $('<button type="button"/>').addClass('btn btn-sm command-' + button[1] + ' ' + button[4])
                                        .append($('<span aria-hidden="true"/>').addClass('glyphicon ' + button[2]))
                                        .append($('<span/>').text(button[3])).appendTo(actions);
                                });
                                return actions.prop('outerHTML');
                            },
                            "dates": function(column, row) {
                                var dates = $('<dl class="log-dates"/>');
                                [[<?php echo json_encode(__('Created')); ?>, row.created], [<?php echo json_encode(__('Modified')); ?>, row.modified]].forEach(function(item) {
                                    var parts = String(item[1] || '').split(' ');
                                    dates.append($('<dt/>').text(item[0]));
                                    dates.append($('<dd/>').append($('<span/>').text(parts[0] || '\u2014'))
                                        .append($('<small class="text-muted"/>').text(parts.slice(1).join(' '))));
                                });
                                return dates.prop('outerHTML');
                            },
                            "status": function(column, row) {
                                var statusKey = (row.status || '').toLowerCase();
                                var labelClass = queueStatusClasses[statusKey] || 'label-default';
                                var iconClass = queueObsIcon[statusKey] || 'fas fa-info-circle';
                                var content = '<span class="label log-status ' + labelClass + '"><i class="' + iconClass + '" aria-hidden="true"></i> ' + escapeHTML(queueSummaryLabels[statusKey] || row.status) + '</span>';
                                if (row.encoding_status && row.encoding_status.remainTimeHuman && statusKey === 'encoding') {
                                    content += '<small class="log-eta"><i class="fas fa-clock" aria-hidden="true"></i> ' + <?php echo json_encode(__('Remaining time')); ?> + ': <strong>' + escapeHTML(row.encoding_status.remainTimeHuman) + '</strong></small>';
                                }
                                if (row.recovery_message && statusKey === 'error') {
                                    content += '<small class="log-stage">' + escapeHTML(row.recovery_message) + '</small>';
                                }
                                if (row.failure_details && statusKey === 'error') {
                                    content += '<details class="log-details"><summary>' + <?php echo json_encode(__('Details')); ?> + '</summary><div class="log-observation">' + escapeHTML(row.failure_details) + '</div></details>';
                                } else if (row.status_obs && !row.recovery_message) {
                                    if (row.status_obs.length > 120 || /[\r\n]/.test(row.status_obs)) {
                                        content += '<details class="log-details"><summary>' + <?php echo json_encode(__('Details')); ?> + '</summary><div class="log-observation">' + escapeHTML(row.status_obs) + '</div></details>';
                                    } else {
                                        content += '<small class="log-stage">' + escapeHTML(row.status_obs) + '</small>';
                                    }
                                }
                                content += localEncoderImportLink(row);
                                return '<div class="log-stack">' + content + '</div>';
                            },
                            "title": function(column, row) {
                                var returnVars = parseQueueReturnVars(row.return_vars);
                                var location = getLocation(row.streamer);
                                var title = $('<div class="log-stack"/>');
                                var filename = String(row.title || '\u2014');
                                var titleNode = $('<strong class="log-title"/>').text(filename);
                                if (filename.startsWith('original_v_')) {
                                    titleNode = $('<a class="log-title" target="_blank" rel="noopener"/>')
                                        .attr('href', httpLinkAddress(row.streamer, 'videos/' + encodeURIComponent(filename))).text(filename);
                                } else if (returnVars.videos_id) {
                                    titleNode = $('<a class="log-title" target="_blank" rel="noopener"/>')
                                        .attr('href', httpLinkAddress(row.streamer, 'video/' + encodeURIComponent(returnVars.videos_id))).text(filename);
                                }
                                title.append(titleNode);
                                var metadata = $('<div class="log-metadata text-muted"/>')
                                    .append($('<span/>').text('#' + row.id))
                                    .append($('<span/>').text(location.hostname))
                                    .append($('<span/>').text(<?php echo json_encode(__('Priority')); ?> + ' ' + row.priority));
                                title.append(metadata);
                                var badges = $('<div class="log-badges"/>');
                                if (row.format) {
                                    badges.append($('<span class="log-chip"/>').text(row.format));
                                }
                                Object.keys(row.fileInfo || {}).forEach(function(key) {
                                    var info = row.fileInfo[key];
                                    if (info && info.text) {
                                        badges.append($('<span class="log-chip"/>').text(info.text));
                                    }
                                });
                                return title.append(badges).prop('outerHTML');
                            }
                        }
                    }).on("draw.dt", function() {
                        /* Executes after data is loaded and rendered */
                        $("#grid").DataTable().rows().data().each(function(row) {
                            renditionFormatById[row.id] = row.format;
                            renderRenditionChips(row, row.status_obs || '');
                        });
                        grid.find(".command-reQueue").off("click.encoderTable").on("click.encoderTable", function(e) {
                            modal.showPleaseWait();
                            var row = $("#grid").DataTable().row($(this).closest("tr")).data();
                            console.log(row);
                            $.ajax({
                                url: 'queue?<?php echo getPHPSessionIDURL(); ?>',
                                data: {
                                    "id": row.id,
                                    "fileURI": row.fileURI
                                },
                                xhrFields: {
                                    //withCredentials: true
                                },
                                type: 'post',
                                success: function(response) {
                                    $("#grid").DataTable().ajax.reload(null, false);
                                },
                                error: function(xhr) {
                                    avideoAlertError(xhr.responseJSON && xhr.responseJSON.msg
                                        ? xhr.responseJSON.msg : <?php echo json_encode(__('An error occurred')); ?>);
                                },
                                complete: function() {
                                    modal.hidePleaseWait();
                                }
                            });
                        });

                        grid.find(".command-recheckOutput, .command-renewOutputAccess").off("click.encoderTable").on("click.encoderTable", function() {
                            var button = $(this);
                            var row = $("#grid").DataTable().row(button.closest("tr")).data();
                            var recheck = function(password) {
                                button.prop('disabled', true);
                                modal.showPleaseWait();
                                $('#renewStreamerSubmit').prop('disabled', true);
                                var data = {id: row.id};
                                if (password !== undefined) {
                                    data.password = password;
                                } else if (button.hasClass('command-renewOutputAccess')) {
                                    data.renew = 1;
                                }
                                $.ajax({
                                    url: 'view/recheck.json.php?<?php echo getPHPSessionIDURL(); ?>',
                                    type: 'POST',
                                    dataType: 'json',
                                    data: data
                                }).done(function(response) {
                                    if (response.authentication_required) {
                                        $('#renewStreamerMessage').text(response.msg);
                                        $('#renewStreamerAccount').text(response.account + ' — ' + response.site);
                                        $('#renewStreamerUsername').val(response.account);
                                        $('#renewStreamerPassword').val('');
                                        $('#renewStreamerForm').off('submit.encoderRenew').on('submit.encoderRenew', function(event) {
                                            event.preventDefault();
                                            var secret = $('#renewStreamerPassword').val();
                                            $('#renewStreamerPassword').val('');
                                            recheck(secret);
                                        });
                                        $('#renewStreamerModal').modal('show');
                                        return;
                                    }
                                    if (!response.error) {
                                        $('#renewStreamerModal').modal('hide');
                                    }
                                    var message = response.msg;
                                    (response.files || []).forEach(function(file) {
                                        message += '\n' + file.name + ': ' + (file.error
                                            ? <?php echo json_encode(__('Could not read duration')); ?> : file.duration);
                                    });
                                    avideoAlert(<?php echo json_encode(__('Recheck')); ?>, message, response.error ? 'error' : 'success');
                                    if (response.started) {
                                        var refreshTransfer = function() {
                                            $('#grid').DataTable().ajax.reload(function(data) {
                                                var active = (data.data || []).some(function(item) {
                                                    return String(item.id) === String(row.id) && ['packing', 'transferring'].indexOf(item.status) !== -1;
                                                });
                                                if (active) {
                                                    setTimeout(refreshTransfer, 3000);
                                                }
                                            }, false);
                                        };
                                        refreshTransfer();
                                    }
                                }).fail(function(xhr) {
                                    avideoAlertError(xhr.responseJSON && xhr.responseJSON.msg
                                        ? xhr.responseJSON.msg : <?php echo json_encode(__('An error occurred')); ?>);
                                }).always(function() {
                                    button.prop('disabled', false);
                                    $('#renewStreamerSubmit').prop('disabled', false);
                                    modal.hidePleaseWait();
                                });
                            };
                            recheck();
                        });

                        grid.find(".command-deleteQueue").off("click.encoderTable").on("click.encoderTable", function(e) {
                            modal.showPleaseWait();
                            var row = $("#grid").DataTable().row($(this).closest("tr")).data();
                            console.log(row);
                            $.ajax({
                                url: 'deleteQueue?<?php echo getPHPSessionIDURL(); ?>',
                                data: {
                                    "id": row.id
                                },
                                xhrFields: {
                                    //withCredentials: true
                                },
                                type: 'post',
                                success: function(response) {
                                    $("#grid").DataTable().ajax.reload(null, false);
                                    modal.hidePleaseWait();
                                    if (response.error) {
                                        avideoAlertError(response.msg);
                                    }
                                }
                            });
                        });
                        grid.find(".command-sendFileQueue").off("click.encoderTable").on("click.encoderTable", function(e) {
                            modal.showPleaseWait();
                            var row = $("#grid").DataTable().row($(this).closest("tr")).data();
                            console.log(row);
                            $.ajax({
                                url: 'send.json?<?php echo getPHPSessionIDURL(); ?>',
                                data: {
                                    "id": row.id
                                },
                                xhrFields: {
                                    //withCredentials: true
                                },
                                type: 'post',
                                success: function(response) {
                                    $("#grid").DataTable().ajax.reload(null, false);
                                    modal.hidePleaseWait();
                                }
                            });
                        });
                        grid.find(".command-editFile").off("click.encoderTable").on("click.encoderTable", function(e) {
                            var row = $("#grid").DataTable().row($(this).closest("tr")).data();
                            var return_vars = parseQueueReturnVars(row.return_vars);
                            avideoModalIframe(webSiteRootURL + 'view/managerVideosLight.php?avideoIframe=1&videos_id=' + encodeURIComponent(return_vars.videos_id));
                        });
                        $('[data-toggle="popover"]').popover();
                    });



                    var gridStreamer = encoderDataTable("#gridStreamer", {
                        url: "streamers.json?<?php echo getPHPSessionIDURL(); ?>",
                        options: {
                            autoWidth: false,
                            dom: '<"log-toolbar"<"log-toolbar-actions"B><"log-toolbar-length"l><"log-toolbar-search"f>>rt<"log-footer"ip>',
                            columnDefs: [
                                { targets: [0, 1], className: 'streamer-name' },
                                { targets: 4, className: 'streamer-actions' }
                            ],
                            language: {
                                search: "<?php echo __('Search'); ?>",
                                searchPlaceholder: "<?php echo __('Streamer Site'); ?>",
                                lengthMenu: "<?php echo __('Show _MENU_ entries'); ?>",
                                info: "<?php echo __('Showing _START_ to _END_ of _TOTAL_ entries'); ?>",
                                infoEmpty: "<?php echo __('No entries to display'); ?>",
                                infoFiltered: '',
                                emptyTable: "<?php echo __('No entries to display'); ?>",
                                zeroRecords: "<?php echo __('No entries to display'); ?>",
                                paginate: {previous: "<?php echo __('Previous'); ?>", next: "<?php echo __('Next'); ?>"}
                            }
                        },
                        formatters: {
                            "text": function(column, row) {
                                var site = column.id === 'siteURL';
                                return '<span class="streamer-identity' + (site ? ' streamer-site' : '') + '"><i aria-hidden="true" class="fas ' +
                                    (site ? 'fa-globe' : 'fa-user') + '"></i><span>' + escapeHTML(row[column.id]) + '</span></span>';
                            },
                            "priority": function(column, row) {
                                var tag = "<label class='streamer-field'><span><?php echo __('Priority'); ?></span><select class='priority form-control' rowId='" + Number(row.id) + "'>";
                                for (var i = 1; i <= 10; i++) {
                                    tag += "<option value='" + i + "' " + (Number(row.priority) === i ? "selected" : "") + ">" + i + "</option>";
                                }
                                return tag + "</select></label>";
                            },
                            "admin": function(column, row) {
                                var tag = "<label class='streamer-field'><span><?php echo __('Admin'); ?></span><select class='isAdmin form-control' rowId='" + Number(row.id) + "'>";
                                tag += "<option value='1' " + (Number(row.isAdmin) === 1 ? "selected" : "") + "><?php echo __('Yes'); ?></option>";
                                tag += "<option value='0' " + (Number(row.isAdmin) === 1 ? "" : "selected") + "><?php echo __('No'); ?></option>";
                                return tag + "</select></label>";
                            },
                            "commands": function() {
                                return '<button type="button" class="btn btn-default command-delete" title="<?php echo __('Remove streamer'); ?>"><i class="fas fa-trash-alt" aria-hidden="true"></i><span class="sr-only"><?php echo __('Remove streamer'); ?></span></button>';
                            }
                        }
                    }).on("draw.dt", function() {
                        gridStreamer.find('tbody tr').each(function() {
                            var row = gridStreamer.DataTable().row(this).data();
                            if (!row) {
                                return;
                            }
                            var account = row.user + ' · ' + row.siteURL;
                            $(this).find('.streamer-field').each(function() {
                                $(this).find('select').attr('aria-label', $(this).find('span').text() + ' · ' + account);
                            });
                            $(this).find('.command-delete').attr('aria-label', <?php echo json_encode(__('Remove streamer')); ?> + ' · ' + account);
                        });
                    });

                    function saveStreamer(url, data) {
                        modal.showPleaseWait();
                        $.ajax({
                            url: url,
                            data: data,
                            type: 'post',
                            dataType: 'json',
                            success: function(result) {
                                adminFeedback('#streamerFeedback', result === true || Number(result) > 0);
                            },
                            error: function() {
                                adminFeedback('#streamerFeedback', false);
                            },
                            complete: function() {
                                modal.hidePleaseWait();
                                gridStreamer.DataTable().ajax.reload(null, false);
                            }
                        });
                    }

                    gridStreamer.on('change.encoderTable', '.priority', function() {
                        saveStreamer('priority?<?php echo getPHPSessionIDURL(); ?>', {
                            "id": $(this).attr('rowId'),
                            "priority": $(this).val()
                        });
                    });
                    gridStreamer.on('change.encoderTable', '.isAdmin', function() {
                        saveStreamer('isAdmin?<?php echo getPHPSessionIDURL(); ?>', {
                            "id": $(this).attr('rowId'),
                            "isAdmin": $(this).val(),
                            "csrfToken": <?php echo json_encode(getEncoderAdminCSRFToken()); ?>
                        });
                    });
                    gridStreamer.on('click.encoderTable', '.command-delete', function() {
                        var row = gridStreamer.DataTable().row($(this).closest('tr')).data();
                        swal({
                            title: <?php echo json_encode(__('Remove streamer?')); ?>,
                            text: row.user + ' · ' + row.siteURL + '\n\n' + <?php echo json_encode(__('This can also remove the associated queue entries.')); ?>,
                            icon: 'warning',
                            buttons: [<?php echo json_encode(__('Cancel')); ?>, <?php echo json_encode(__('Delete')); ?>],
                            dangerMode: true
                        }).then(function(confirmed) {
                            if (confirmed) {
                                saveStreamer('removeStreamer?<?php echo getPHPSessionIDURL(); ?>', {id: row.id});
                            }
                        });
                    });
                    <?php } ?>
                    $('[data-toggle="tooltip"]').tooltip();
                });

                function submitDownloadForm() {
                    $('#localEncoderImportError').addClass('hidden');
                    $('[data-local-encoder-retry]').attr('href', localEncoderPageLink($('#inputVideoURL').val()));

                    if (isAChannel()) {
                        <?php
                        if (Login::canBulkEncode()) {
                        ?>
                            var span = document.createElement("span");
                            span.innerHTML = "<?php echo __('This is a Channel, are you sure you want to download all videos on this channel?'); ?><br><?php echo __('It may take a while to complete'); ?><br>Start Index: <input type='number'  id='startIndex' value='0' style='width:100px;'><br>End Index: <input type='number'  id='endIndex' value='100' style='width:100px;'>";

                            swal({
                                    title: "<?php echo __('Are you sure?'); ?>",
                                    content: span,
                                    icon: "warning",
                                    buttons: true,
                                    dangerMode: true,
                                })
                                .then(function(confirm) {
                                    if (confirm) {
                                        modal.showPleaseWait();
                                        $.ajax({
                                            url: 'youtubeDl.json?<?php echo getPHPSessionIDURL(); ?>',
                                            data: {
                                                "audioOnly": $('#inputAudioOnly').is(":checked"),
                                                "spectrum": $('#inputAudioSpectrum').is(":checked"),
                                                "webm": $('#inputWebM').is(":checked"),
                                                "override_status": $('#override_status').val(),
                                                "videoURL": $('#inputVideoURL').val(),
                                                "update_video_id": $('#update_video_id').val(),
                                                "inputHLS": $('#inputHLS').is(":checked"),
                                                "inputLow": $('#inputLow').is(":checked"),
                                                "inputSD": $('#inputSD').is(":checked"),
                                                "inputHD": $('#inputHD').is(":checked"),
                                                "inputAutoHLS": $('#inputAutoHLS').is(":checked"),
                                                "inputAutoMP4": $('#inputAutoMP4').is(":checked"),
                                                "inputAutoWebm": $('#inputAutoWebm').is(":checked"),
                                                "inputAutoAudio": $('#inputAutoAudio').is(":checked"),
                                                "categories_id": $('#download_categories_id').val(),
                                                "releaseDate": $('#download_releaseDate').val(),
                                                "callback": $('#callback').val(),
                                                "usergroups_id": $(".usergroups_id:checked").map(function() {
                                                    return $(this).val();
                                                }).get(),
                                                "startIndex": $('#startIndex').val(),
                                                "endIndex": $('#endIndex').val()
                                            },
                                            xhrFields: {
                                                //withCredentials: true
                                            },
                                            type: 'post',
                                            success: function(response) {
                                                if (response.text) {
                                                    avideoAlertSuccess("<?php echo __('All your videos were imported'); ?>");
                                                }
                                                console.log(response);
                                            }
                                        });
                                        setTimeout(function() {
                                            avideoAlertInfo("<?php echo __('All your videos channel will be process, this may take a while to be complete'); ?>");
                                        }, 500);
                                        modal.hidePleaseWait();
                                    }
                                });
                        <?php
                        } else {
                        ?>
                            avideoAlertError("<?php echo __('Channel Import is disabled'); ?>");
                        <?php
                        }
                        ?>
                    } else {
                        modal.showPleaseWait();
                        $.ajax({
                            url: 'youtubeDl.json?<?php echo getPHPSessionIDURL(); ?>',
                            data: {
                                "videoURL": $('#inputVideoURL').val(),
                                "audioOnly": $('#inputAudioOnly').is(":checked"),
                                "spectrum": $('#inputAudioSpectrum').is(":checked"),
                                "webm": $('#inputWebM').is(":checked"),
                                "override_status": $('#override_status').val(),
                                "update_video_id": $('#update_video_id').val(),
                                "inputHLS": $('#inputHLS').is(":checked"),
                                "inputLow": $('#inputLow').is(":checked"),
                                "inputSD": $('#inputSD').is(":checked"),
                                "inputHD": $('#inputHD').is(":checked"),
                                "inputAutoHLS": $('#inputAutoHLS').is(":checked"),
                                "inputAutoMP4": $('#inputAutoMP4').is(":checked"),
                                "inputAutoWebm": $('#inputAutoWebm').is(":checked"),
                                "inputAutoAudio": $('#inputAutoAudio').is(":checked"),
                                "categories_id": $('#download_categories_id').val(),
                                "releaseDate": $('#download_releaseDate').val(),
                                "callback": $('#callback').val(),
                                "usergroups_id": $(".usergroups_id:checked").map(function() {
                                    return $(this).val();
                                }).get()
                            },
                            xhrFields: {
                                //withCredentials: true
                            },
                            type: 'post',
                            success: function(response) {
                                $('#localEncoderImportError').toggleClass('hidden', !response.error);
                                if (response.text) {
                                    let message = response.text;
                                    if (Array.isArray(message)) {
                                        message = message.join(', '); // join all array elements into a string
                                    }
                                    avideoAlert(response.title, message, response.type);
                                }
                                console.log(response);
                            },
                            error: function() {
                                $('#localEncoderImportError').removeClass('hidden');
                                avideoAlertError(<?php echo json_encode(__('The video link could not be imported. Please try again.'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>);
                            },
                            complete: function() {
                                modal.hidePleaseWait();
                            }
                        });
                    }
                }

                function resetAutocompleteVideosID() {
                    $("#videoSearch").val('');
                    $("#update_video_id").val('');
                    $("#inputNextVideo-poster").attr("src", "view/img/notfound.jpg");
                }
            </script>
        <?php
        }
        ?>

    </div>

    <div class="modal fade" id="renewStreamerModal" tabindex="-1" role="dialog" aria-labelledby="renewStreamerTitle">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="renewStreamerForm">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo htmlspecialchars(__('Close'), ENT_QUOTES, 'UTF-8'); ?>"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="renewStreamerTitle"><?php echo __('Renew site access'); ?></h4>
                    </div>
                    <div class="modal-body">
                        <p id="renewStreamerMessage"></p>
                        <p><strong id="renewStreamerAccount"></strong></p>
                        <input type="hidden" id="renewStreamerUsername" autocomplete="username">
                        <div class="form-group">
                            <label for="renewStreamerPassword"><?php echo __('Password'); ?></label>
                            <input type="password" class="form-control" id="renewStreamerPassword" autocomplete="current-password" required maxlength="1024">
                        </div>
                        <p class="help-block"><?php echo __('Use the password for this account on the video site. Your encoded files will be kept.'); ?></p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal"><?php echo __('Cancel'); ?></button>
                        <button type="submit" class="btn btn-primary" id="renewStreamerSubmit"><?php echo __('Renew and continue'); ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        $(function() {
            $('#renewStreamerModal').on('hidden.bs.modal', function() {
                $('#renewStreamerPassword').val('');
                $('#renewStreamerForm').off('submit.encoderRenew');
            }).on('shown.bs.modal', function() {
                $('#renewStreamerPassword').trigger('focus');
            });
        });
    </script>
</body>

</html>
