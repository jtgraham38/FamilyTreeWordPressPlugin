/**
 * Stop the block editor from inserting another image once the post is at its word-count limit.
 *
 * Allowance matches the server: one image for every 200 words, plus one.
 */
(function () {
    'use strict';

    if (!window.wp || !wp.data || !window.graTreeImageLimit) {
        return;
    }

    var wordsPerImage = parseInt(graTreeImageLimit.wordsPerImage, 10) || 200;
    var extraImages = parseInt(graTreeImageLimit.extraImages, 10);
    if (isNaN(extraImages)) {
        extraImages = 1;
    }

    var lastImages = null;
    var undoing = false;

    /**
     * Count words the same way PHP does: no block comments, no tags.
     *
     * @param {string} content Serialized post content.
     * @return {number}
     */
    function countWords(content) {
        var text = String(content).replace(/<!--[\s\S]*?-->/g, ' ');
        text = text.replace(/<[^>]+>/g, ' ');
        text = text.replace(/&nbsp;/gi, ' ');
        text = text.trim().replace(/\s+/g, ' ');
        if (!text) {
            return 0;
        }
        return text.split(/\s+/).length;
    }

    /**
     * Count img tags plus cover blocks that use a background image.
     *
     * @param {string} content Serialized post content.
     * @return {number}
     */
    function countImages(content) {
        var source = String(content);
        var imgs = source.match(/<img\b/gi);
        var images = imgs ? imgs.length : 0;
        var covers = source.match(/<!--\s+wp:cover\b[\s\S]*?-->/g) || [];
        covers.forEach(function (tag) {
            if (/"url"\s*:/.test(tag) || /"id"\s*:/.test(tag)) {
                images += 1;
            }
        });
        return images;
    }

    /**
     * Undo an insert that pushes the post past its image allowance.
     */
    function watchImageLimit() {
        var select = wp.data.select('core/editor');
        if (!select || typeof select.getEditedPostContent !== 'function') {
            return;
        }
        if (select.getCurrentPostType && select.getCurrentPostType() !== 'post') {
            return;
        }

        wp.data.subscribe(function () {
            if (undoing) {
                return;
            }

            var content = select.getEditedPostContent();
            if (typeof content !== 'string') {
                return;
            }

            var images = countImages(content);
            // Remember the saved count so an already-over-limit post is not undone on open.
            if (lastImages === null) {
                lastImages = images;
                return;
            }
            if (images === lastImages) {
                return;
            }

            var words = countWords(content);
            var max = Math.floor(words / wordsPerImage) + extraImages;
            if (images > lastImages && images > max) {
                var notice = graTreeImageLimit.message
                    .replace('%1$d', String(max))
                    .replace('%2$d', String(words));
                wp.data.dispatch('core/notices').createErrorNotice(notice, {
                    id: 'gra-tree-image-limit',
                    isDismissible: true
                });

                undoing = true;
                wp.data.dispatch('core/editor').undo();
                var reverted = select.getEditedPostContent();
                lastImages = typeof reverted === 'string' ? countImages(reverted) : lastImages;
                undoing = false;
                return;
            }

            lastImages = images;
        });
    }

    if (wp.domReady) {
        wp.domReady(watchImageLimit);
    } else {
        watchImageLimit();
    }
})();
