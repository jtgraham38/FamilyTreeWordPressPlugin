/**
 * Initialize d3-milestones timelines for each shortcode instance on the page.
 */
(function () {
    'use strict';

    /**
     * Render one timeline chart from its embedded JSON payload.
     *
     * @param {Element} root Wrapper element for a single shortcode instance.
     */
    function initTimeline(root) {
        var chart = root.querySelector('.gra-tree-timeline__chart');
        var dataEl = root.querySelector('.gra-tree-timeline__data');

        if (!chart || !dataEl || typeof milestones !== 'function' || !chart.id) {
            return;
        }

        // Parse events prepared by PHP for this instance.
        var events;
        try {
            events = JSON.parse(dataEl.textContent);
        } catch (err) {
            return;
        }

        if (!Array.isArray(events) || !events.length) {
            return;
        }

        // Flat event list (no category/entries nesting) — category mapping
        // without nested entries[] makes d3-milestones call .map on undefined.
        var vis = milestones('#' + chart.id)
            .mapping({
                timestamp: 'timestamp',
                text: 'text',
                url: 'url'
            })
            .parseTime('%Y-%m-%d')
            .aggregateBy('year')
            .optimize(true)
            .orientation('horizontal')
            .distribution('top-bottom')
            .urlTarget('_blank');

        // Keep the chart sized to its container on window resize.
        if (typeof vis.autoResize === 'function') {
            vis.autoResize(true);
        }

        vis.render(events);
    }

    /**
     * Find and initialize every timeline shortcode on the page.
     */
    function initAll() {
        var roots = document.querySelectorAll('.gra-tree-timeline[data-gra-tree-timeline]');
        for (var i = 0; i < roots.length; i++) {
            initTimeline(roots[i]);
        }
    }

    // Run after DOM is ready (script is loaded in the footer).
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
