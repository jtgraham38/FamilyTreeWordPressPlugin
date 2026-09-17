/**
 * Media library picker for family-tree profile photos on user screens.
 */
(function ($) {
    'use strict';

    /**
     * Bind select/remove handlers for one photo field.
     *
     * @param {JQuery} $field Field wrapper.
     */
    function bindPhotoField($field) {
        var frame = null;
        var $input = $field.find('[data-photo-id]');
        var $preview = $field.find('[data-photo-preview]');
        var $remove = $field.find('[data-photo-remove]');

        $field.on('click', '[data-photo-select]', function (e) {
            e.preventDefault();

            if (frame) {
                frame.open();
                return;
            }

            frame = wp.media({
                title: 'Select profile photo',
                button: { text: 'Use this photo' },
                library: { type: 'image' },
                multiple: false
            });

            frame.on('select', function () {
                var attachment = frame.state().get('selection').first().toJSON();
                var url = (attachment.sizes && attachment.sizes.thumbnail)
                    ? attachment.sizes.thumbnail.url
                    : attachment.url;

                $input.val(attachment.id);
                $preview.attr('src', url).show();
                $remove.show();
            });

            frame.open();
        });

        $field.on('click', '[data-photo-remove]', function (e) {
            e.preventDefault();
            $input.val('0');
            $preview.attr('src', '').hide();
            $remove.hide();
        });
    }

    $(function () {
        $('[data-photo-field]').each(function () {
            bindPhotoField($(this));
        });
    });
})(jQuery);
