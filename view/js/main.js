var modal;

/**
 * URL into hostname and path in javascript?
 * @param {type} href
 * @returns {Element|getLocation.l}
 * var l = getLocation("http://example.com/path");
 console.debug(l.hostname)
 >> "example.com"
 console.debug(l.pathname)
 >> "/path"
 */
var getLocation = function (href) {
    var l = document.createElement("a");
    l.href = href;
    return l;
};

$(function () {
    var pleaseWaitDiv = $("#pleaseWaitDialog");
    // Prefer the page's sign-in dialog even when the Streamer supplies a generic one.
    if (modal && !pleaseWaitDiv.length) {
        return;
    }
    modal = (function () {
        if (pleaseWaitDiv.length === 0) {
            pleaseWaitDiv = $('<div id="pleaseWaitDialog" class="modal fade"  data-backdrop="static" data-keyboard="false"><div class="modal-dialog"><div class="modal-content"><div class="modal-body"><h2>Processing...</h2><div class="progress"><div class="progress-bar progress-bar-striped active" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" style="width: 100%"></div></div></div></div></div></div>').appendTo('body');
        }

        return {
            showPleaseWait: function () {
                pleaseWaitDiv.modal();
            },
            hidePleaseWait: function () {
                pleaseWaitDiv.modal('hide');
            },
            setProgress: function (valeur) {
                pleaseWaitDiv.find('.progress-bar').css('width', valeur + '%').attr('aria-valuenow', valeur);
            },
            setText: function (text) {
                pleaseWaitDiv.find('h2').html(text);
            },
        };
    })();
});

var reloadIfIsNotEditingCategoryTimeout;
function addNewCategory(streamerURL) {
    clearTimeout(reloadIfIsNotEditingCategoryTimeout);
    avideoModalIframe(streamerURL + 'categories');
    reloadIfIsNotEditingCategoryTimeout = setTimeout(function () {
        reloadIfIsNotEditingCategory(streamerURL);
    }, 500);
}

function reloadIfIsNotEditingCategory(streamerURL) {
    clearTimeout(reloadIfIsNotEditingCategoryTimeout);
    if (!avideoModalIframeIsVisible()) {
        loadCategories(streamerURL);
    } else {
        reloadIfIsNotEditingCategoryTimeout = setTimeout(function () {
            reloadIfIsNotEditingCategory(streamerURL);
        }, 500);
    }
}

function loadCategories(streamerURL) {
    console.log('loadCategories');
    modal.showPleaseWait();
    $.ajax({
        url: streamerURL + 'objects/categories.json.php',
        success: function (response) {
            $('.categories_id').empty();
            for (var item in response.rows) {
                if (typeof response.rows[item] != 'object') {
                    continue;
                }
                // Names can arrive HTML-encoded: decode once, then set as text. Use the native innerHTML of a
                // textarea (its content is never parsed as elements); jQuery .html() could parse it as HTML.
                var categoryDecoder = document.createElement('textarea');
                categoryDecoder.innerHTML = String(response.rows[item].hierarchyAndName);
                var categoryName = categoryDecoder.value;
                $('.categories_id').append($('<option></option>').val(parseInt(response.rows[item].id, 10) || 0).text(' ' + categoryName));
            }
            modal.hidePleaseWait();
        }
    });
}
