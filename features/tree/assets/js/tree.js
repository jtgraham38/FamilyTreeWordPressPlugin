/**
 * Initialize family-chart instances for Graham Family Tree shortcodes.
 */
(function () {
    'use strict';

    /**
     * Boot every chart container on the page.
     */
    function initFamilyCharts() {
        if (typeof f3 === 'undefined' || typeof f3.createChart !== 'function') {
            return;
        }

        var charts = document.querySelectorAll('[data-gra-tree-chart]');
        for (var i = 0; i < charts.length; i++) {
            initOneChart(charts[i]);
        }
    }

    /**
     * Create one interactive family-chart from a container's data attributes.
     *
     * @param {HTMLElement} el Chart container.
     */
    function initOneChart(el) {
        if (el.getAttribute('data-gra-tree-ready') === '1') {
            return;
        }

        var raw = el.getAttribute('data-gra-tree-chart');
        var mainId = el.getAttribute('data-gra-tree-main') || '';
        if (!raw) {
            return;
        }

        var data;
        try {
            data = JSON.parse(raw);
        } catch (e) {
            return;
        }

        if (!Array.isArray(data) || data.length === 0) {
            return;
        }

        var chart = f3.createChart(el, data);

        // View-only: no empty "ADD" parent placeholders or edit UI.
        if (typeof chart.setSingleParentEmptyCard === 'function') {
            chart.setSingleParentEmptyCard(false);
        }

        var card = chart.setCardHtml().setCardDisplay([
            ['first name', 'last name'],
            ['birthday']
        ]);

        // Open the person's WordPress author archive on card click.
        card.setOnCardClick(function (e, d) {
            var url = d && d.data && d.data.data && d.data.data.author_url;
            if (url) {
                window.location.href = url;
            }
        });

        if (mainId) {
            chart.updateMainId(String(mainId));
        }

        chart.updateTree({ initial: true });
        el.setAttribute('data-gra-tree-ready', '1');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFamilyCharts);
    } else {
        initFamilyCharts();
    }
})();
