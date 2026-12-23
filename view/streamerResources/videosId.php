<?php
// The search sends this session's user and password, so it only goes to the session's own site.
$videosIdStreamerURL = Login::isLogged() ? Login::getSessionStreamerURL() : '';
if (empty($advancedCustom->doNotAllowUpdateVideoId) && $videosIdStreamerURL !== '') {
    ?>
        <div class="panel panel-default">
            <div class="panel-heading"><i class="fas fa-desktop"></i> <?php echo __('Update existing video'); ?></div>
            <div class="panel-body">
                <img id="inputNextVideo-poster" src="view/img/notfound.jpg" class="ui-state-default img img-responsive" alt="" />
                <input type="text" class="form-control" id="videoSearch" name="videoSearch" placeholder="<?php echo __('Search for a video'); ?>" />
                <input type="number" class="form-control" id="update_video_id" name="update_video_id" placeholder="<?php echo __('Video Id'); ?>" />
            </div>
        </div>

        <script>
            $(function() {
                $("#videoSearch").autocomplete({
                    minLength: 0,
                    source: function(req, res) {
                        $.ajax({
                            url: <?php echo json_encode($videosIdStreamerURL . 'objects/videos.json.php?rowCount=6', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
                            data: {
                                searchPhrase: req.term,
                                users_id: '<?php echo Login::getStreamerUserId(); ?>',
                                user: <?php echo json_encode((string) Login::getStreamerUser(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
                                pass: <?php echo json_encode((string) Login::getStreamerPass(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
                                encodedPass: true
                            },
                            /*
                             xhrFields: {
                             //withCredentials: true
                             },
                             */
                            type: 'post',
                            success: function(data) {
                                res(data.rows);
                            }
                        });
                    },
                    focus: function(event, ui) {
                        $("#videoSearch").val(ui.item.title);
                        return false;
                    },
                    select: function(event, ui) {
                        $("#videoSearch").val(ui.item.title);
                        $("#update_video_id").val(ui.item.id);
                        console.log(ui.item.videosURL);
                        console.log(ui.item.videosURL.jpg);
                        $("#inputNextVideo-poster").attr("src", ui.item.videosURL.jpg.url);
                        return false;
                    }
                }).autocomplete("instance")._renderItem = function(ul, item) {
                    return $("<li>").append("<div>" + item.title + "</div>").appendTo(ul);
                };
            });
        </script>
    <?php
    }
?>