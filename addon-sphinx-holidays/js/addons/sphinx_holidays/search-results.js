/**
 * Sphinx on the hotel page: a live search that ended with no room.
 *
 * The hotel page's room cards come from sphinx_booking.search (Travel Core ·
 * Design A). A search still running renders a live container that
 * travel_core's pdp-design-a.js fills from each poll; at the end it fires
 * travel:live-done. When no room was shown, this shows Sphinx's no-results
 * block (#sphinx-no-results, search.tpl) with the nearby dates the last poll
 * found; a search that could not finish (no answer, or Sphinx's limit still
 * reached after a few tries) says so instead of "no availability". Loaded on
 * the hotel pages (hooks/index/scripts.post.tpl);
 * tests/js/sphinx-search-results.test.mjs imports it.
 */

(function () {
    // "2026-07-04" → "04.07".
    function formatAltDate(iso) {
        var p = (iso || '').split('-');
        return p.length === 3 ? p[2] + '.' + p[1] : iso;
    }

    // "Try nearby dates": the hotel page with each date the poll found.
    function renderAlternatives(noResults, alternatives) {
        var box = document.getElementById('sphinx-alt-dates');
        if (!box || !alternatives || !alternatives.length) return;
        var heading = noResults.getAttribute('data-alt-heading') || 'Try nearby dates:';
        var fromLabel = noResults.getAttribute('data-alt-from') || 'from';
        var strong = document.createElement('strong');
        strong.textContent = heading;
        var list = document.createElement('div');
        list.className = 'travel-alt-date-list';
        for (var i = 0; i < alternatives.length; i++) {
            var alt = alternatives[i];
            if (!alt || !alt.check_in || !alt.check_out) continue;
            var link = new URL(window.location.href);
            link.searchParams.set('check_in', alt.check_in);
            link.searchParams.set('check_out', alt.check_out);
            var label = formatAltDate(alt.check_in) + ' – ' + formatAltDate(alt.check_out);
            if (alt.price > 0) {
                label += ' · ' + fromLabel + ' ' + Number(alt.price).toFixed(0) + ' ' + (alt.currency === 'EUR' ? '€' : (alt.currency || ''));
            }
            var chip = document.createElement('a');
            chip.className = 'ty-btn travel-alt-date-chip';
            chip.href = link.toString();
            chip.textContent = label;
            list.appendChild(chip);
        }
        box.replaceChildren(strong, list);
        box.hidden = false;
    }

    document.addEventListener('travel:live-done', function (event) {
        var detail = event.detail || {};
        if (detail.shown) return;
        var noResults = document.getElementById('sphinx-no-results');
        if (!noResults) return;
        var text = document.getElementById('sphinx-no-results-text');
        var unfinished = noResults.getAttribute('data-unfinished');
        if (text && unfinished && (!detail.data || detail.data.status === 'error')) {
            text.textContent = unfinished;
        }
        noResults.hidden = false;
        renderAlternatives(noResults, (detail.data && detail.data.alternatives) || []);
    });
})();
