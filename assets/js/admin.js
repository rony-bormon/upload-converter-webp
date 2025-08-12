jQuery(function ($) {
    // Lightbox open
    $(document).on('click', '.wpturbo-lightbox-trigger', function () {
        var src = $(this).data('full-url');
        var title = $(this).next('small').text();
        $('#wpturbo-lightbox-image').attr('src', src);
        $('#wpturbo-lightbox-title').text(title);
        $('#wpturbo-lightbox-overlay').fadeIn();
    });

    // Lightbox close
    $('#wpturbo-lightbox-close, #wpturbo-lightbox-overlay').on('click', function (e) {
        if ($(e.target).is('#wpturbo-lightbox-overlay') || $(e.target).is('#wpturbo-lightbox-close')) {
            $('#wpturbo-lightbox-overlay').fadeOut();
        }
    });

    // Select all / Deselect all
    $('#wpturbo-select-all').on('click', function () {
        $('#wpturbo-selector input[type=checkbox]').prop('checked', true);
    });
    $('#wpturbo-deselect-all').on('click', function () {
        $('#wpturbo-selector input[type=checkbox]').prop('checked', false);
    });

    // Batch Convert
    $('#wpturbo-convert-selected').on('click', function () {
        var ids = $('#wpturbo-selector input[type=checkbox]:checked').map(function () {
            return $(this).val();
        }).get();

        if (!ids.length) {
            alert('Please select at least one image.');
            return;
        }

        var status = $('#wpturbo-status');
        status.html('Starting conversion...<br/>');

        var current = 0;
        function convertNext() {
            if (current >= ids.length) {
                status.append('<br/>✅ All done.');
                return;
            }
            var id = ids[current];
            status.append('Converting image ID ' + id + '...<br/>');
            $.post(wpturbo_ajax.ajaxurl, {
                action: 'wpturbo_convert_single',
                id: id,
                nonce: wpturbo_ajax.nonce
            }, function (res) {
                if (res.success) {
                    status.append('<span style="color:green;">✔ ' + res.data + '</span><br/>');
                } else {
                    status.append('<span style="color:red;">✖ ' + res.data + '</span><br/>');
                }
                current++;
                convertNext();
            }).fail(function () {
                status.append('<span style="color:red;">✖ AJAX error</span><br/>');
                current++;
                convertNext();
            });
        }

        convertNext();
    });
});
