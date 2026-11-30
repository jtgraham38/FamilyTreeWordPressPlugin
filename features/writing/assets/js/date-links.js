/**
 * Link dates the server renders as plain text inside <time>, timeline years, and tree birthdays.
 */
(function () {
    'use strict';

    /**
     * Build a year, month, or day archive URL from the localized permalink shape.
     *
     * @param {string|number} year  Four-digit year.
     * @param {number} month Month number, or 0 for a year archive.
     * @param {number} day   Day of month, or 0 for a month or year archive.
     * @return {string}
     */
    function archiveUrl(year, month, day) {
        var patterns = window.graTreeDates || {};
        var pattern = day ? patterns.day : (month ? patterns.month : patterns.year);
        if (!pattern) {
            return '';
        }

        var monthText = String(month);
        var dayText = String(day);
        if (patterns.padMonth && month < 10) {
            monthText = '0' + month;
        }
        if (patterns.padDay && day < 10) {
            dayText = '0' + day;
        }

        return pattern.replace('__Y__', String(year)).replace('__M__', monthText).replace('__D__', dayText);
    }

    /**
     * Wrap a date in an archive link when it is not already linked.
     *
     * @param {Element} el   Element whose whole text is the date label.
     * @param {string} href Archive URL.
     * @param {boolean} stopClick Keep a parent card click from also firing.
     */
    function wrapText(el, href, stopClick) {
        if (!href || el.querySelector('a') || (el.closest && el.closest('a'))) {
            return;
        }

        var link = document.createElement('a');
        link.className = 'gra-tree-date-link';
        link.href = href;
        link.textContent = el.textContent;
        if (stopClick) {
            link.addEventListener('click', function (event) {
                event.stopPropagation();
            });
        }
        el.textContent = '';
        el.appendChild(link);
    }

    /**
     * Link every plain date currently in the document.
     */
    function linkDates() {
        // Theme post and comment dates are a <time datetime="YYYY-MM-DD..."> label.
        var times = document.querySelectorAll('time[datetime]');
        for (var i = 0; i < times.length; i++) {
            var stamp = times[i].getAttribute('datetime') || '';
            var found = stamp.match(/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?/);
            if (!found) {
                continue;
            }
            var year = parseInt(found[1], 10);
            var month = found[2] ? parseInt(found[2], 10) : 0;
            var day = found[3] ? parseInt(found[3], 10) : 0;
            var timeLink = archiveUrl(year, month, day);
            if (!timeLink || times[i].closest('a') || times[i].querySelector('a')) {
                continue;
            }
            var anchor = document.createElement('a');
            anchor.className = 'gra-tree-date-link';
            anchor.href = timeLink;
            times[i].parentNode.insertBefore(anchor, times[i]);
            anchor.appendChild(times[i]);
        }

        // Timeline group labels are the calendar year.
        var years = document.querySelectorAll('.milestones__group__label__text__title');
        for (var y = 0; y < years.length; y++) {
            var label = (years[y].textContent || '').trim();
            if (!/^(?:1\d{3}|20\d{2})$/.test(label)) {
                continue;
            }
            wrapText(years[y], archiveUrl(label, 0, 0), false);
        }

        // Family-tree cards show a birthday as YYYY-MM-DD, YYYY-MM, or YYYY.
        var values = document.querySelectorAll('.f3-info-field-value');
        for (var v = 0; v < values.length; v++) {
            var text = (values[v].textContent || '').trim();
            var full = text.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            var monthOnly = text.match(/^(\d{4})-(\d{2})$/);
            var yearOnly = text.match(/^(\d{4})$/);
            if (full) {
                wrapText(values[v], archiveUrl(full[1], parseInt(full[2], 10), parseInt(full[3], 10)), true);
            } else if (monthOnly) {
                wrapText(values[v], archiveUrl(monthOnly[1], parseInt(monthOnly[2], 10), 0), true);
            } else if (yearOnly) {
                wrapText(values[v], archiveUrl(yearOnly[1], 0, 0), true);
            }
        }
    }

    // Charts and timelines draw their labels after the first pass.
    function start() {
        linkDates();
        if (typeof MutationObserver !== 'function' || !document.body) {
            return;
        }
        var pending = false;
        var observer = new MutationObserver(function () {
            if (pending) {
                return;
            }
            pending = true;
            window.requestAnimationFrame(function () {
                pending = false;
                linkDates();
            });
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
