<?php
if(!isset($global['videoEditorForcePlaylist'])){
    $global['videoEditorForcePlaylist'] = !empty($_REQUEST['playlists_id']);
}
?>
<!-- <?php echo basename(__FILE__); ?> line=<?php echo __LINE__; ?> -->
<form id="fileupload" action="" method="POST" enctype="multipart/form-data">
    <input type="hidden" id="videos_id" name="videos_id">
    <?php // The Streamer sends the user name through htmlentities(): do not encode it twice, js/main.js sends these values back. ?>
    <input type="hidden" id="user" value="<?php echo htmlspecialchars((string) $_SESSION["login"]->user, ENT_QUOTES, 'UTF-8', false); ?>">
    <input type="hidden" id="pass" value="<?php echo htmlspecialchars((string) $_SESSION["login"]->pass, ENT_QUOTES, 'UTF-8', false); ?>">
    <!-- js/main.js sends #user and #pass only to this site, never to the request's webSiteRootURL -->
    <input type="hidden" id="sessionStreamerURL" value="<?php echo htmlspecialchars(Login::getSessionStreamerURL(), ENT_QUOTES, 'UTF-8'); ?>">
    <div class="form-group">
        <input type="text" class="form-control" id="title" name="title" placeholder="<?php echo __('Title'); ?>">
    </div>
    <div class="form-group">
        <textarea class="form-control" id="description" name="description" placeholder="<?php echo __('Description'); ?>"></textarea>
    </div>
    <?php
    $releaseDateId = 'releaseDate';
    include $global['systemRootPath'] . 'view/releaseDate.php';
    ?>
    <div class="clearfix"></div>
    <?php

    if (!empty($_SESSION['login']->categories)) {
    ?>
        <div class="form-group">
            <div style="display: flex;">
                <?php
                echo getCategoriesSelect('categories_id_upload');
                ?>
            </div>
        </div>
    <?php
    }
    ?>
    <!-- Redirect browsers with JavaScript disabled to the origin page -->
    <noscript><input type="hidden" name="redirect" value=""></noscript>
    <!-- The fileupload-buttonbar contains buttons to add/delete files and start/cancel the upload -->
    <div class="row fileupload-buttonbar">
        <div class="col-lg-12">
            <!-- The fileinput-button span is used to style the file input field as button -->
            <span class="btn btn-success fileinput-button col-sm-12">
                <i class="fas fa-plus" aria-hidden="true"></i>
                <span><?php echo __('Add files...'); ?></span>
                <input type="file" name="files[]" multiple />
            </span>
            <div class="btn-group btn-group-justified upload-action-group">
                <button type="submit" class="btn btn-primary start upload-action">
                    <i class="fas fa-upload" aria-hidden="true"></i>
                    <span><?php echo __('Upload'); ?></span>
                </button>
                <button type="reset" class="btn btn-warning cancel upload-action">
                    <i class="fas fa-ban" aria-hidden="true"></i>
                    <span><?php echo __('Cancel'); ?></span>
                </button>
                <button type="button" class="btn btn-danger delete upload-action">
                    <i class="fas fa-trash" aria-hidden="true"></i>
                    <span><?php echo __('Delete'); ?></span>
                </button>
            </div>
            <div class="upload-preferences">
                <label class="upload-preference" for="selectAll">
                    <input type="checkbox" class="toggle" id="selectAll" name="selectAll" />
                    <span class="upload-preference-icon" aria-hidden="true"><i class="fas fa-list-ul"></i></span>
                    <span class="upload-preference-text"><?php echo __('Select All'); ?></span>
                </label>
                <?php if (Login::getSessionStreamerURL() !== '') { ?>
                <label class="upload-preference" for="videoEditorToggle">
                    <input type="checkbox" id="videoEditorToggle">
                    <span class="upload-preference-icon" aria-hidden="true"><i class="fas fa-pencil-alt"></i></span>
                    <span class="upload-preference-text"><?php echo __('Edit while uploading'); ?></span>
                </label>
                <script>
                        var videoEditorEnabledByDefault = <?php echo empty($global['videoEditorEnabledByDefault']) ? 'false' : 'true'; ?>;
                        var videoEditorForcePlaylist = <?php echo empty($global['videoEditorForcePlaylist']) ? 'false' : 'true'; ?>;
                        var playlists_id = <?php echo intval(@$_REQUEST['playlists_id']); ?>;


                        function isEditorEnabled() {
                            var videoEditorEnabled = Cookies.get('videoEditorEnabled');
                            var editorEnabled;
                            if (typeof videoEditorEnabled === 'undefined') {
                                editorEnabled = videoEditorEnabledByDefault;
                            } else {
                                editorEnabled = videoEditorEnabled === 'true';
                            }
                            return editorEnabled;
                        }

                        $(document).ready(function() {
                            var editorEnabled = isEditorEnabled();
                            // Set the initial state of the checkbox based on the saved preference
                            $('#videoEditorToggle').prop('checked', editorEnabled);

                            // Handle checkbox change event
                            $('#videoEditorToggle').on('change', function() {
                                var isChecked = $(this).prop('checked');

                                // Save the user's choice in a cookie
                                Cookies.set('videoEditorEnabled', isChecked, {
                                    expires: 365
                                }); // Cookie expires in 365 days
                            });
                        });
                </script>
                <?php } ?>
            </div>
            <!-- The global file processing state -->
            <span class="fileupload-process"></span>
        </div>
    </div>
    <!-- The table listing the files available for upload/download -->
    <table role="presentation" class="table table-striped">
        <tbody class="files"></tbody>
    </table>
</form>
<!-- The template to display files available for upload -->
<script id="template-upload" type="text/x-tmpl">
    {% for (var i=0, file; file=o.files[i]; i++) { %}
    <tr class="template-upload fade">
    <td colspan="2">
    <span class="preview"></span>
    {% if (window.innerWidth > 480 || !o.options.loadImageFileTypes.test(file.type)) { %}
    <br>
    <p class="name">{%=file.name%}</p>
    {% } %}
    <strong class="error text-danger"></strong>
    <br>
    <p class="size"><?php echo __('Processing...'); ?></p>
    <div class="progress progress-striped active" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="progress-bar progress-bar-success" style="width:0%;"></div></div>
    <br>
    {% if (!i && !o.options.autoUpload) { %}
    <button class="btn btn-primary start" disabled>
    <i class="fas fa-upload"></i>
    <span><?php echo __('Start'); ?></span>
    </button>
    {% } %}
    {% if (!i) { %}
    <button class="btn btn-warning cancel">
    <i class="fas fa-ban"></i>
    <span><?php echo __('Cancel'); ?></span>
    </button>
    {% } %}
    </td>
    </tr>
    {% } %}
</script>
<!-- The template to display files available for download -->
<script id="template-download" type="text/x-tmpl">
    {% for (var i=0, file; file=o.files[i]; i++) { %}
    <tr class="template-download fade">
    <td>
    <span class="preview">
    {% if (file.thumbnailUrl) { %}
    <a href="{%=file.url%}" title="{%=file.name%}" download="{%=file.name%}" data-gallery><img src="{%=file.thumbnailUrl%}"></a>
    {% } %}
    </span>
    </td>
    <td>
    {% if (window.innerWidth > 480 || !file.thumbnailUrl) { %}
    <p class="name">
    {% if (file.url) { %}
    <a href="{%=file.url%}" title="{%=file.name%}" download="{%=file.name%}" {%=file.thumbnailUrl?'data-gallery':''%}>{%=file.name%}</a>
    {% } else { %}
    <span>{%=file.name%}</span>
    {% } %}
    </p>
    {% } %}
    {% if (file.error) { %}
    <div><span class="label label-danger"><?php echo __('Error'); ?></span> {%=file.error%}</div>
    {% } %}
    </td>
    <td>
    <span class="size">{%=o.formatFileSize(file.size)%}</span>
    </td>
    <td>
    {% if (file.deleteUrl) { %}
    <button class="btn btn-danger delete" data-type="{%=file.deleteType%}" data-url="{%=file.deleteUrl%}&PHPSESSID={%=PHPSESSID%}"{% if (file.deleteWithCredentials) { %} data-xhr-fields='{"withCredentials":true}'{% } %}>
    <i class="fas fa-trash"></i>
    <span><?php echo __('Delete'); ?></span>
    </button>
    <input type="checkbox" name="delete" value="1" class="toggle">
    {% } else { %}
    <button class="btn btn-warning cancel">
    <i class="fas fa-ban"></i>
    <span><?php echo __('Cancel'); ?></span>
    </button>
    {% } %}
    </td>
    </tr>
    {% } %}
</script>
<!-- The jQuery UI widget factory, can be omitted if jQuery UI is already included -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/vendor/jquery.ui.widget.js"></script>
<!-- The Templates plugin is included to render the upload/download listings -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/js/tmpl.min.js"></script>
<!-- The Load Image plugin is included for the preview images and image resizing functionality -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/js/load-image.all.min.js"></script>
<!-- The Canvas to Blob plugin is included for image resizing functionality -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/js/canvas-to-blob.min.js"></script>
<!-- blueimp Gallery script -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/js/jquery.blueimp-gallery.min.js"></script>
<!-- The Iframe Transport is required for browsers without support for XHR file uploads -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.iframe-transport.js"></script>
<!-- The basic File Upload plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload.js"></script>
<!-- The File Upload processing plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload-process.js"></script>
<!-- The File Upload image preview & resize plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload-image.js"></script>
<!-- The File Upload audio preview plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload-audio.js"></script>
<!-- The File Upload video preview plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload-video.js"></script>
<!-- The File Upload validation plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload-validate.js"></script>
<!-- The File Upload user interface plugin -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/jquery.fileupload-ui.js"></script>
<!-- The main application script -->
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/main.js?<?php echo filectime($global['systemRootPath'] . 'view/jquery-file-upload/js/main.js'); ?>"></script>
<!-- The XDomainRequest Transport is included for cross-domain file deletion for IE 8 and IE 9 -->
<!--[if (gte IE 8)&(lt IE 10)]>
<script src="<?php echo $global['webSiteRootURL']; ?>view/jquery-file-upload/js/cors/jquery.xdr-transport.js"></script>
<![endif]-->
