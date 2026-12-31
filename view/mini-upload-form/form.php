<!-- not used -->
<link href="view/mini-upload-form/assets/css/style.css" rel="stylesheet" />
<form id="upload" method="post" action="<?= $global['webSiteRootURL'] ?>upload" enctype="multipart/form-data">
    <div class="form-group">
        <input type="text" class="form-control" id="title" name="title" placeholder="<?php echo __('Title'); ?>" />
    </div>
    <div class="form-group">
        <textarea class="form-control" id="description" name="description" placeholder="<?php echo __('Description'); ?>"></textarea>
    </div>
    <?php
    if (!empty($_SESSION['login']->categories)) {
        ?>
        <div class="form-group">
            <div style="display: flex;">
                <?php 
                echo getCategoriesSelect('categories_id_miniupload');
                ?>
            </div>
        </div>
    <?php
}
?>
    <hr>
    <div id="drop">
        <?php echo __('Drop Your Files Here'); ?>

        <a><?php echo __('Browse'); ?></a>
        <input type="file" name="upl" multiple />
    </div>

    <ul>
        <!-- The file uploads will be shown here -->
    </ul>
</form>
<script>
    window.uploadErrorText = <?php
    echo json_encode([
        'network' => __('Your connection was lost. Check your internet and press Retry.'),
        'tooLarge' => __('This file is too large. The limit is %s.'),
        'format' => __('This file type is not supported. Allowed formats: %s.'),
        'busy' => __('The server is busy or out of memory right now. Wait a minute and press Retry.'),
        'duplicate' => __('This file is already being processed. Wait a moment before trying again.'),
        'generic' => __('The upload failed. Press Retry.'),
        'retry' => __('Retry'),
        'allowed' => isset($global['allowed']) && is_array($global['allowed']) ? array_values($global['allowed']) : [],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
</script>
<!-- JavaScript Includes -->
<script src="view/mini-upload-form/assets/js/jquery.knob.js"></script>

<!-- jQuery File Upload Dependencies -->
<script src="view/mini-upload-form/assets/js/jquery.ui.widget.js"></script>
<script src="view/mini-upload-form/assets/js/jquery.iframe-transport.js"></script>
<script src="view/mini-upload-form/assets/js/jquery.fileupload.js"></script>

<!-- Our main JS file -->
<script src="view/mini-upload-form/assets/js/script.js"></script>
