// Turns a failed upload into a short, plain message.
function explainUpload(jqXHR, textStatus, result, file) {
    var defaults = {
        network: 'Your connection was lost. Check your internet and press Retry.',
        tooLarge: 'This file is too large. The limit is %s.',
        format: 'This file type is not supported. Allowed formats: %s.',
        busy: 'The server is busy or out of memory right now. Wait a minute and press Retry.',
        duplicate: 'This file is already being processed. Wait a moment before trying again.',
        generic: 'The upload failed. Press Retry.',
        retry: 'Retry'
    };
    var T = {};
    var given = window.uploadErrorText || {};
    for (var k in defaults) {
        T[k] = given[k] || defaults[k];
    }
    T.allowed = given.allowed || [];
    if (!T.allowed.length && typeof acceptFileTypes !== 'undefined') {
        var m = /\(([^()]*)\)\$$/.exec(acceptFileTypes.source);
        if (m) {
            T.allowed = m[1].split('|');
        }
    }
    var status = (jqXHR && jqXHR.status) || 0;
    var body = String((jqXHR && jqXHR.responseText) || '');
    if (result && typeof result === 'object') {
        body += ' ' + (typeof result.msg === 'string' ? result.msg : '') + ' ' + (typeof result.error === 'string' ? result.error : '');
    } else if (typeof result === 'string') {
        body += ' ' + result;
    }
    var limit = '';
    if (typeof $ === 'function' && $('#max_file_size').length) {
        limit = $.trim($('#max_file_size').text());
    }
    var max = Number(window.streamerMaxFileSize) || 0;
    if (!limit && max > 0) {
        limit = Math.round(max / 1048576) + ' MB';
    }
    var limitText = limit || '-';
    var name = (file && file.name) || '';
    var badType = typeof acceptFileTypes !== 'undefined' && name && !acceptFileTypes.test(name);
    var fmt = (T.allowed || []).join(', ');
    var fill = function (s, v) { return String(s || '').replace('%s', v); };

    if (status === 413 || (max > 0 && file && file.size > max)) {
        return fill(T.tooLarge, limitText);
    }
    if (status === 415 || status === 422 || badType) {
        return fill(T.format, fmt);
    }
    if (status === 409 || status === 429 || /already|duplicate|processing/i.test(body)) {
        return T.duplicate || T.generic || '';
    }
    if (status === 502 || status === 503 || status === 504 || status === 507 || /memory|busy|unavailable/i.test(body)) {
        return T.busy || T.generic || '';
    }
    if (status === 0 && textStatus !== 'parsererror') {
        return T.network || T.generic || '';
    }
    return T.generic || '';
}

$(function () {

    var ul = $('#upload ul');

    // Shows the reason inside the item, with a Retry button when it can help.
    function showUploadError(data, message, canRetry) {
        var li = data.context;
        li.find('.upload-error-msg, .upload-retry').remove();
        li.removeClass('working').addClass('error upload-failed');
        li.find('p.action').text('Error');
        $('<p class="upload-error-msg" role="alert"></p>').text(message).appendTo(li);
        if (!canRetry) {
            return;
        }
        var T = window.uploadErrorText || {};
        var btn = $('<button type="button" class="btn btn-default btn-sm upload-retry"></button>').text(T.retry || 'Retry');
        btn.click(function () {
            li.find('.upload-error-msg, .upload-retry').remove();
            li.removeClass('error upload-failed').addClass('working');
            li.find('input').val(0).change();
            li.find('p.action').text('Uploading...');
            data.submit();
        });
        btn.appendTo(li);
        btn.focus();
    }

    $('#drop a').click(function () {
        // Simulate a click on the file input button
        // to show the file browser dialog
        $(this).parent().find('input').click();
    });

    // Initialize the jQuery File Upload plugin
    $('#upload').fileupload({
        // This element will accept file drag/drop uploading
        dropZone: $('#drop'),

        // This function is called when a file is added to the queue;
        // either via the browse button, or via drag/drop:
        add: function (e, data) {
            var tpl = $('<li class="working"><input type="text" value="0" data-width="48" data-height="48"' +
                    ' data-fgColor="#0788a5" data-readOnly="1" data-bgColor="#3e4043" /><p style="color:#AAA;" class="action">Uploading...</p><p class="filename"></p><span></span></li>');

            // Append the file name and file size
            tpl.find('p.filename').text(data.files[0].name)
                    .append('<i>' + formatFileSize(data.files[0].size) + '</i>');

            // Add the HTML to the UL element
            data.context = tpl.appendTo(ul);

            // Initialize the knob plugin
            tpl.find('input').knob();

            // Listen for clicks on the cancel icon
            tpl.find('span').click(function () {

                if (tpl.hasClass('working') && data.jqXHR) {
                    tpl.removeClass('working');
                    data.jqXHR.abort();
                }

                tpl.fadeOut(function () {
                    tpl.remove();
                });

            });
            data.formData =  {
                "audioOnly": $('#inputAudioOnly').is(":checked"), 
                "spectrum": $('#inputAudioSpectrum').is(":checked"), 
                "webm": $('#inputWebM').is(":checked"),
                "inputHLS": $('#inputHLS').is(":checked"),
                "inputLow": $('#inputLow').is(":checked"),
                "inputSD": $('#inputSD').is(":checked"),
                "inputHD": $('#inputHD').is(":checked"),
                "title": $('#title').val(),
                "description": $('#description').val(),
                "categories_id": $('#categories_id_upload').val(),
                "releaseDate": $('#releaseDate').val(),
                "callback": $('#callback').val(),
                "timezone": timezone,
                "usergroups_id": $(".usergroups_id:checked").map(function(){ return $(this).val(); }).get()
            };
            // A file that can never succeed (wrong type or over the size limit) is not sent
            var maxSize = Number(window.streamerMaxFileSize) || 0;
            if ((typeof acceptFileTypes !== 'undefined' && !acceptFileTypes.test(data.files[0].name)) ||
                    (maxSize > 0 && data.files[0].size > maxSize)) {
                showUploadError(data, explainUpload(null, 'error', null, data.files[0]), false);
                return;
            }
            // Automatically upload the file once it is added to the queue
            data.submit();
        },

        progress: function (e, data) {

            // Calculate the completion percentage of the upload
            var progress = parseInt(data.loaded / data.total * 100, 10);

            // Update the hidden input field and trigger a change
            // so that the jQuery knob plugin knows to update the dial
            data.context.find('input').val(progress).change();

            if (progress == 100) {
                data.context.removeClass('working');
            }
        },

        fail: function (e, data) {
            // Something has gone wrong!
            if (data.textStatus === 'abort' && !data.context.hasClass('working')) {
                return;
            }
            showUploadError(data, explainUpload(data.jqXHR, data.textStatus, null, data.files[0]), true);
        },
        done: function (e, data) {
            if (data.result && data.result.error) {
                showUploadError(data, explainUpload(data.jqXHR, data.textStatus, data.result, data.files[0]), true);
            } else {
                data.context.find('p.action').html("File on queue");
                data.context.addClass('working');
            }
        }

    });

    // Prevent the default action when a file is dropped on the window
    $(document).on('drop dragover', function (e) {
        e.preventDefault();
    });

    // Helper function that formats the file sizes
    function formatFileSize(bytes) {
        if (typeof bytes !== 'number') {
            return '';
        }

        if (bytes >= 1000000000) {
            return (bytes / 1000000000).toFixed(2) + ' GB';
        }

        if (bytes >= 1000000) {
            return (bytes / 1000000).toFixed(2) + ' MB';
        }

        return (bytes / 1000).toFixed(2) + ' KB';
    }

});