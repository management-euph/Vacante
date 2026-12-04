/**
 * Novoton → Categories (views/novoton_categories/manage.tpl).
 *
 * The page works without this file: the root category and "Country names per
 * language" are a plain form, "Test a hotel" a GET form. This adds:
 *   - opening a country to see its resorts;
 *   - the search (a country or a resort) and the filters (Not created yet,
 *     Needs a look, To move), with "[shown] of [total]";
 *   - the unsaved changes: listed in the summary, the bar at the bottom of
 *     the window, Undo, and a question before leaving;
 *   - the pattern ({root} › {country} › {resort}) following the chosen root,
 *     the "no root" warning, and a note that the examples and the list are
 *     for the saved root until it is saved.
 *
 * Saved state is each control's defaultSelected / defaultChecked, so Undo
 * needs no extra markup. Loaded inside the mainbox capture (the admin's AJAX
 * navigation runs it again), hence the guard.
 *
 * @package NovotonHolidays
 */
(function () {
    'use strict';

    function arr(list) { return Array.prototype.slice.call(list || []); }
    function num(el, attr) { return parseInt((el && el.getAttribute(attr)) || '0', 10) || 0; }

    // "[n] change|[n] changes", and Romanian's third form ("[n] de …"), as
    // Travel Core's destination picker reads them.
    function fill(text, values) {
        var out = String(text || '');
        if (out.indexOf('|') !== -1) {
            var forms = out.split('|');
            var n = Number(values.n);
            out = n === 1 ? forms[0] : forms[forms.length > 2 && n !== 0 ? 2 : 1];
            if (forms.length > 2 && n >= 2 && n % 100 < 20) { out = forms[1]; }
        }
        Object.keys(values).forEach(function (k) { out = out.split('[' + k + ']').join(String(values[k])); });
        return out;
    }

    // "Catalog / Hotel" (the option's label) → "Hotel", as the paths name it.
    function shortName(option) {
        var parts = String(option ? option.text : '').split(' / ');
        return parts[parts.length - 1].trim();
    }

    function initPage(page) {
        if (!page || page.__nvtCat) {
            return;
        }
        page.__nvtCat = true;

        var words = {};
        try { words = JSON.parse(page.getAttribute('data-nvt-cat-words') || '{}') || {}; } catch (e) { words = {}; }
        var w = function (key) { return words[key] || ''; };

        var form = page.querySelector('[data-nvt-cat-form]');
        var root = page.querySelector('[data-nvt-cat-root]');
        var names = page.querySelector('[data-nvt-cat-names]');
        var search = page.querySelector('[data-nvt-cat-search]');
        var savebar = page.querySelector('[data-nvt-cat-savebar]');
        var pendingList = page.querySelector('[data-nvt-cat-pending-list]');
        var countEl = page.querySelector('[data-nvt-cat-count]');
        var noneEl = page.querySelector('[data-nvt-cat-none]');
        var countries = arr(page.querySelectorAll('[data-nvt-cat-country]'));
        var filter = 'all';
        var lastQuery = '';
        var submitting = false;

        function show(selector, visible) {
            arr(page.querySelectorAll(selector)).forEach(function (el) { el.hidden = !visible; });
        }

        // ── The settings: what is not saved yet ──

        function savedOption() {
            var options = arr(root ? root.options : []);
            for (var i = 0; i < options.length; i++) {
                if (options[i].defaultSelected) { return options[i]; }
            }
            return options[0] || null;
        }

        function chosenOption() {
            return root && root.selectedIndex >= 0 ? root.options[root.selectedIndex] : null;
        }

        function changes() {
            var list = [];
            var saved = savedOption();
            if (root && saved && root.value !== saved.value) {
                list.push(root.value === '0'
                    ? w('root_removed')
                    : fill(w('root_change'), { from: saved.value === '0' ? w('none') : shortName(saved), to: shortName(chosenOption()) }));
            }
            if (names && names.checked !== names.defaultChecked) {
                list.push(names.checked ? w('names_on') : w('names_off'));
            }
            return list;
        }

        function renderRoot() {
            if (!root) {
                return;
            }
            var hasRoot = root.value !== '' && root.value !== '0';
            var patternRoot = page.querySelector('[data-nvt-cat-pattern-root]');
            if (patternRoot) {
                patternRoot.textContent = hasRoot ? shortName(chosenOption()) : (patternRoot.getAttribute('data-placeholder') || '');
            }
            show('[data-nvt-cat-pattern-wait]', !hasRoot);
            show('[data-nvt-cat-noroot]', !hasRoot);
            var saved = savedOption();
            show('[data-nvt-cat-stale]', !!saved && root.value !== saved.value);
        }

        function renderPending() {
            var list = changes();
            var dirty = list.length > 0;
            page.classList.toggle('is-dirty', dirty);
            if (pendingList) {
                pendingList.innerHTML = '';
                list.forEach(function (text) {
                    var li = document.createElement('li');
                    li.textContent = text;
                    pendingList.appendChild(li);
                });
            }
            arr(page.querySelectorAll('[data-nvt-cat-pending]')).forEach(function (el) {
                el.textContent = dirty ? fill(w('pending'), { n: list.length }) : w('clean');
                el.classList.toggle('is-clean', !dirty);
            });
            if (savebar) { savebar.hidden = !dirty; }
            renderRoot();
        }

        function undo() {
            var saved = savedOption();
            if (root && saved) { root.value = saved.value; }
            if (names) { names.checked = names.defaultChecked; }
            renderPending();
        }

        // ── The destinations: open, search, filter ──

        function bodyOf(country) { return document.getElementById(country.getAttribute('data-nvt-cat-country') || ''); }
        function toggleOf(country) { return country.querySelector('[data-nvt-cat-toggle]'); }
        function isOpen(country) {
            var button = toggleOf(country);
            return !!button && button.getAttribute('aria-expanded') === 'true';
        }

        function setOpen(country, open) {
            var button = toggleOf(country);
            if (button) {
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
                var arrow = button.querySelector('.nvt-cat-toggle__arrow');
                if (arrow) { arrow.textContent = open ? '▼' : '▶'; }
            }
        }

        function matches(el, prefix) {
            if (filter === 'new') { return prefix === 'row' ? el.getAttribute('data-state') === 'new' : num(el, 'data-new') > 0; }
            if (filter === 'warn') { return prefix === 'row' ? el.getAttribute('data-warn') === '1' : num(el, 'data-warn') > 0; }
            if (filter === 'to_move') { return num(el, 'data-to-move') > 0; }
            return true;
        }

        function render() {
            var q = search ? search.value.trim().toLowerCase() : '';
            var searched = q !== lastQuery;
            lastQuery = q;
            var shown = 0;

            countries.forEach(function (country) {
                var body = bodyOf(country);
                var button = toggleOf(country);
                var own = ((button ? button.textContent : '') + ' ' + (country.getAttribute('data-key') || '')).toLowerCase();
                var countryHit = q === '' || own.indexOf(q) !== -1;
                var rowsShown = 0;
                arr(body ? body.querySelectorAll('tr[data-search]') : []).forEach(function (row) {
                    var visible = matches(row, 'row') && (countryHit || (row.getAttribute('data-search') || '').indexOf(q) !== -1);
                    row.hidden = !visible;
                    if (visible) { rowsShown++; }
                });

                var visible = matches(country, 'country') && (countryHit || rowsShown > 0);
                country.hidden = !visible;
                if (visible) { shown++; }

                // A search that finds a resort opens its country; clearing the
                // search closes what it opened.
                if (searched) {
                    if (q !== '' && !countryHit && rowsShown > 0 && !isOpen(country)) {
                        setOpen(country, true);
                        country.__nvtSearchOpened = true;
                    } else if (q === '' && country.__nvtSearchOpened) {
                        setOpen(country, false);
                        country.__nvtSearchOpened = false;
                    }
                }
                if (body) { body.hidden = !(visible && isOpen(country)); }
            });

            if (countEl) {
                countEl.textContent = (q !== '' || filter !== 'all') && countries.length > 0
                    ? fill(w('showing'), { shown: shown, total: countries.length })
                    : '';
            }
            if (noneEl) { noneEl.hidden = shown > 0 || countries.length === 0; }
        }

        function setFilter(value) {
            filter = value || 'all';
            arr(page.querySelectorAll('[data-nvt-cat-filter]')).forEach(function (chip) {
                chip.setAttribute('aria-pressed', chip.getAttribute('data-nvt-cat-filter') === filter ? 'true' : 'false');
            });
            render();
        }

        // ── Events ──

        page.addEventListener('click', function (e) {
            var target = e.target instanceof Element ? e.target : null;
            if (!target) {
                return;
            }
            var toggle = target.closest('[data-nvt-cat-toggle]');
            if (toggle) {
                var country = toggle.closest('[data-nvt-cat-country]');
                if (country) {
                    setOpen(country, !isOpen(country));
                    country.__nvtSearchOpened = false;
                    render();
                }
                return;
            }
            var chip = target.closest('[data-nvt-cat-filter]');
            if (chip) {
                setFilter(chip.getAttribute('data-nvt-cat-filter'));
                return;
            }
            var showFilter = target.closest('[data-nvt-cat-show]');
            if (showFilter) {
                setFilter(showFilter.getAttribute('data-nvt-cat-show'));
                var table = page.querySelector('[data-nvt-cat-table]');
                if (table && table.scrollIntoView) { table.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                return;
            }
            if (target.closest('[data-nvt-cat-undo]')) {
                undo();
                return;
            }
            // "Choose a root category": to the select, ready to choose.
            var link = target.closest('a[href="#nvt-cat-root"]');
            if (link && root) {
                e.preventDefault();
                if (root.scrollIntoView) { root.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
                root.focus();
            }
        });

        if (root) { root.addEventListener('change', renderPending); }
        if (names) { names.addEventListener('change', renderPending); }
        if (search) { search.addEventListener('input', render); }
        if (form) {
            form.addEventListener('submit', function () { submitting = true; });
        }

        // Unsaved changes are lost on any link away; ask first. Saving is not leaving.
        window.addEventListener('beforeunload', function (e) {
            if (!submitting && document.body.contains(page) && page.classList.contains('is-dirty')) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        render();
        renderPending();
    }

    function init() {
        arr(document.querySelectorAll('[data-nvt-cat]')).forEach(initPage);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
