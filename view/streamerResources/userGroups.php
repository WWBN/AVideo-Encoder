<?php
if (empty($_SESSION['login']->userGroups) || !empty($global['hideUserGroups'])) {
    return '';
}
?>
<div class="panel panel-default">
    <div class="panel-heading clearfix"><i class="fas fa-users"></i>
        <?php echo __('User Groups'); ?>

        <?php
        if (Login::isStreamerAdmin() && $streamerURL !== '') {
        ?>
            <button class="btn btn-primary pull-right" type="button" onclick="addNewUserGroup();"><i class="fas fa-plus"></i></button>
            <script>
                var reloadIfIsNotEditingUserGroupTimeout;

                function addNewUserGroup() {
                    clearTimeout(reloadIfIsNotEditingUserGroupTimeout);
                    avideoModalIframe(webSiteRootURL + 'usersGroups');
                    reloadIfIsNotEditingUserGroupTimeout = setTimeout(function() {
                        reloadIfIsNotEditingUserGroup();
                    }, 500);
                }

                function reloadIfIsNotEditingUserGroup() {
                    clearTimeout(reloadIfIsNotEditingUserGroupTimeout);
                    if (!avideoModalIframeIsVisible()) {
                        loadUserGroups();
                    } else {
                        reloadIfIsNotEditingUserGroupTimeout = setTimeout(function() {
                            reloadIfIsNotEditingUserGroup();
                        }, 500);
                    }
                }
            </script>
        <?php
        }
        ?>
    </div>
    <div class="panel-body" id="userGroupsList">
        <div class="row">
            <?php
            foreach ($_SESSION['login']->userGroups as $key => $value) {
                $groupName = htmlspecialchars((string) $value->group_name, ENT_QUOTES, 'UTF-8');
            ?>
                <div class="col-xs-12 col-sm-6 <?php echo getCSSAnimationClassAndStyle('animate__flipInX', 'usergroups'); ?>">
                    <label class="single-line-ellipsis" title="<?php echo $groupName; ?>">
                        <input type="checkbox" class="usergroups_id" name="usergroups_id[]" value="<?php echo htmlspecialchars((string) $value->id, ENT_QUOTES, 'UTF-8'); ?>" />
                        <i class="fas fa-lock"></i> <?php echo $groupName; ?>
                    </label>
                </div>
            <?php
            }
            ?>
        </div>
        <div class="alert alert-info" style="margin-bottom: 0px;"><i class="fas fa-info-circle"></i> <?php echo __('Uncheck all to make it public'); ?></div>

    </div>
</div>
<script>
    function loadUserGroups() {
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'objects/usersGroups.json.php',
            success: function(response) {
                $('#userGroupsList .row').empty();
                for (var item in response.rows) {
                    if (typeof response.rows[item] != 'object') {
                        continue;
                    }
                    var group = response.rows[item];
                    var entry = $('<div class="col-xs-12 col-sm-6"><label class="single-line-ellipsis"><input type="checkbox" class="usergroups_id" name="usergroups_id[]"> <i class="fas fa-lock"></i> <span></span></label></div>');
                    entry.find('label').attr('title', group.group_name);
                    entry.find('input').attr('value', group.id);
                    entry.find('span').text(group.group_name);
                    $('#userGroupsList .row').append(entry);
                }
                modal.hidePleaseWait();
            }
        });
    }
    $(document).ready(function() {
        //loadUserGroups();
    });
</script>
