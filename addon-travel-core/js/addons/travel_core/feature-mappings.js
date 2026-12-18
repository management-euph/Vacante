/**
 * Travel Core — Feature Mappings › one hotel detail's values
 * (views/travel_feature_mappings/manage.tpl, list mode):
 *
 *  - ticking values opens the selection bar: Activate and Disable when a
 *    ticked value would change, Link variants for the ticked values with no
 *    CS-Cart variant, Delete for the ones that can be deleted (never a fixed
 *    list's standard values: FeatureMapBulk::canDelete);
 *  - with the whole page ticked on a list of several pages, a strip offers
 *    every value the filters match, which the server then selects itself
 *    (select_all=Y);
 *  - Delete asks first, in a <dialog> that says what goes with the values
 *    and what stays; "Disable instead" disables the ones it would delete;
 *  - a row's status menu changes that value alone;
 *  - the bar stays in view, below the admin's own fixed header.
 *
 * Every action posts the list form's hidden fields (the list's filters and
 * page, the security hash) to its action, travel_feature_mappings.
 * bulk_update, with bulk_action and the values. One listener per event on
 * the document: CS-Cart's AJAX pagination replaces the list, and its new
 * rows work without re-initialising.
 */
(function () {
    'use strict';

    if (window.__travelFeatureMappings) {
        return;
    }
    window.__travelFeatureMappings = true;

    var LIST = '[data-ca-fm-list]';
    var ROW = '[data-ca-fm-row]';
    var DIALOG = '[data-ca-fm-dialog]';
    var CONTROLS = '[data-ca-fm-page], [data-ca-fm-clear], [data-ca-fm-strip-button], [data-ca-fm-do], '
        + '[data-ca-fm-delete], [data-ca-fm-cancel], [data-ca-fm-instead], [data-ca-fm-confirm]';

    /** Set on the list while every value the filters match is selected. */
    var EVERY = 'data-ca-fm-every';

    /** Set on the list once it has posted: one action per page load. */
    var BUSY = 'data-ca-fm-busy';

    var MAX_NAMES = 6;

    /** The button that opened the dialog: focus goes back to it. */
    var opener = null;

    function data(element, name) {
        return element.getAttribute('data-ca-fm-' + name) || '';
    }

    function number(element, name) {
        var value = parseInt(data(element, name), 10);

        return isNaN(value) ? 0 : value;
    }

    /** A label with its [placeholders] filled in; unknown ones stay. */
    function fill(template, vars) {
        return String(template).replace(/\[(\w+)\]/g, function (match, name) {
            return Object.prototype.hasOwnProperty.call(vars, name) ? String(vars[name]) : match;
        });
    }

    function show(element, visible) {
        if (element) {
            element.hidden = !visible;
        }
    }

    function rows(list) {
        return Array.prototype.slice.call(list.querySelectorAll(ROW));
    }

    function box(row) {
        return row.querySelector('[data-ca-fm-check]');
    }

    function isTicked(row) {
        var input = box(row);

        return !!input && input.checked;
    }

    function flagged(rowList, name) {
        return rowList.filter(function (row) {
            return data(row, name) === 'Y';
        });
    }

    /**
     * What is selected and what the bar may offer for it. With every value
     * selected, the counts are the server's, for all of the list's pages.
     */
    function state(list) {
        var all = rows(list);
        var ticked = all.filter(isTicked);
        var every = list.hasAttribute(EVERY) && all.length > 0 && ticked.length === all.length;
        var total = Math.max(number(list, 'total'), all.length);

        return {
            rows: all,
            ticked: ticked,
            every: every,
            total: total,
            selected: every ? total : ticked.length,
            canActivate: every || ticked.some(function (row) {
                return data(row, 'status') !== 'A';
            }),
            canDisable: every || ticked.some(function (row) {
                return data(row, 'status') === 'A';
            }),
            linkable: every ? number(list, 'linkable') : flagged(ticked, 'linkable').length,
            deletable: every ? number(list, 'deletable') : flagged(ticked, 'deletable').length,
        };
    }

    function render(list) {
        var now = state(list);
        var some = now.ticked.length > 0;
        var wholePage = some && now.ticked.length === now.rows.length;

        if (!now.every) {
            list.removeAttribute(EVERY);
        }
        now.rows.forEach(function (row) {
            row.classList.toggle('is-selected', isTicked(row));
        });

        var bar = list.querySelector('[data-ca-fm-bar]');
        if (bar) {
            bar.classList.toggle('is-active', some);
        }
        var all = list.querySelector('[data-ca-fm-all]');
        if (all) {
            all.checked = wholePage;
            all.indeterminate = some && !wholePage;
        }
        var label = list.querySelector('[data-ca-fm-label]');
        if (label) {
            label.textContent = some
                ? fill(data(list, 't-selected'), { count: now.selected, total: now.total })
                : data(list, 't-none');
        }
        show(list.querySelector('[data-ca-fm-idle]'), !some);
        show(list.querySelector('[data-ca-fm-actions]'), some);

        var page = list.querySelector('[data-ca-fm-page]');
        if (page) {
            page.textContent = fill(data(list, 't-page'), { count: now.rows.length });
            show(page, some && !wholePage);
        }

        var activate = list.querySelector('[data-ca-fm-do="activate"]');
        if (activate) {
            activate.disabled = !now.canActivate;
        }
        var disable = list.querySelector('[data-ca-fm-do="deactivate"]');
        if (disable) {
            disable.disabled = !now.canDisable;
        }

        var link = list.querySelector('[data-ca-fm-do="link"]');
        if (link) {
            var linkLabel = link.querySelector('[data-ca-fm-link-label]') || link;
            linkLabel.textContent = fill(data(list, 't-link'), { count: now.linkable });
            show(link, now.linkable > 0);
        }

        var remove = list.querySelector('[data-ca-fm-delete]');
        if (remove) {
            var removeLabel = remove.querySelector('[data-ca-fm-delete-label]') || remove;
            removeLabel.textContent = now.deletable === now.selected
                ? data(list, 't-delete')
                : fill(data(list, 't-delete-some'), { count: now.deletable });
            show(remove, now.deletable > 0);
        }

        // The whole page ticked, and the list has more: every value
        var strip = list.querySelector('[data-ca-fm-strip]');
        if (strip) {
            var more = wholePage && now.total > now.rows.length;
            var stripText = strip.querySelector('[data-ca-fm-strip-text]');
            var stripButton = strip.querySelector('[data-ca-fm-strip-button]');
            if (stripText) {
                stripText.textContent = now.every
                    ? fill(data(list, 't-every-done'), { total: now.total })
                    : fill(data(list, 't-page-done'), { count: now.rows.length });
            }
            if (stripButton) {
                stripButton.textContent = now.every
                    ? data(list, 't-every-clear')
                    : fill(data(list, 't-every'), { total: now.total });
            }
            show(strip, more);
        }
    }

    function tickAll(list, on) {
        rows(list).forEach(function (row) {
            var input = box(row);
            if (input) {
                input.checked = on;
            }
        });
        if (!on) {
            list.removeAttribute(EVERY);
        }
    }

    function tickedIds(list) {
        return state(list).ticked.map(function (row) {
            return box(row).value;
        });
    }

    /**
     * Post an action: the list form's hidden fields, bulk_action, and the
     * values (or select_all=Y for every value the filters match);
     * deletable_only=Y for the ones among them that can be deleted. A form of
     * its own, so a row's status menu sends that row alone.
     */
    function post(list, action, ids, every, deletableOnly) {
        if (list.hasAttribute(BUSY) || (!every && ids.length === 0)) {
            return;
        }
        list.setAttribute(BUSY, 'Y');
        list.setAttribute('aria-busy', 'true');

        var form = document.createElement('form');
        form.method = 'post';
        form.action = list.getAttribute('action') || '';
        form.hidden = true;

        function add(name, value) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        }

        Array.prototype.forEach.call(list.querySelectorAll('input[type="hidden"][name]'), function (input) {
            add(input.name, input.value);
        });
        add('bulk_action', action);
        if (every) {
            add('select_all', 'Y');
        } else {
            ids.forEach(function (id) {
                add('map_ids[]', id);
            });
        }
        if (deletableOnly) {
            add('deletable_only', 'Y');
        }
        document.body.appendChild(form);
        form.submit();
    }

    function act(list, action) {
        post(list, action, tickedIds(list), state(list).every);
    }

    /**
     * The delete dialog's "Disable instead": the values it would delete, not
     * the standard values it says stay.
     */
    function disableInstead(list) {
        var now = state(list);
        var ids = flagged(now.ticked, 'deletable').map(function (row) {
            return box(row).value;
        });
        post(list, 'deactivate', ids, now.every, true);
    }

    /** "Eurosite 2 · Novoton 3": the provider values of the given rows. */
    function providerValues(rowList) {
        var counts = {};
        var order = [];
        var sum = 0;
        rowList.forEach(function (row) {
            Array.prototype.forEach.call(row.querySelectorAll('[data-ca-fm-provider]'), function (group) {
                var name = data(group, 'provider');
                var count = number(group, 'count');
                if (!Object.prototype.hasOwnProperty.call(counts, name)) {
                    counts[name] = 0;
                    order.push(name);
                }
                counts[name] += count;
                sum += count;
            });
        });

        return {
            sum: sum,
            text: order.map(function (name) {
                return name + ' ' + counts[name];
            }).join(' · '),
        };
    }

    /** Each of the dialog's lines in its one or many form. */
    function wordFor(element, count, vars) {
        element.textContent = fill(data(element, count === 1 ? 'one' : 'many'), vars);
    }

    function openDialog(list, button) {
        var dialog = list.querySelector(DIALOG);
        if (!dialog) {
            return;
        }
        var now = state(list);
        var going = now.every ? [] : flagged(now.ticked, 'deletable');
        var count = now.deletable;
        var kept = Math.max(0, now.selected - count);
        var vars = { count: count, type: data(list, 'type') };

        Array.prototype.forEach.call(dialog.querySelectorAll('[data-ca-fm-one]'), function (element) {
            if (!element.hasAttribute('data-ca-fm-aliases') && !element.hasAttribute('data-ca-fm-kept')) {
                wordFor(element, count, vars);
            }
        });

        var names = going.map(function (row) {
            return data(row, 'name');
        });
        var values = dialog.querySelector('[data-ca-fm-values]');
        if (values) {
            var listed = names.slice(0, MAX_NAMES).join(', ');
            if (names.length > MAX_NAMES) {
                listed += ', ' + fill(data(dialog, 't-more'), { count: names.length - MAX_NAMES });
            }
            values.textContent = listed;
            show(values, names.length > 0);
        }

        var aliases = dialog.querySelector('[data-ca-fm-aliases]');
        if (aliases) {
            if (now.every) {
                aliases.textContent = data(aliases, 'every');
                show(aliases, true);
            } else {
                var provider = providerValues(going);
                wordFor(aliases, provider.sum, { count: provider.sum, providers: provider.text });
                show(aliases, provider.sum > 0);
            }
        }

        var keptLine = dialog.querySelector('[data-ca-fm-kept]');
        if (keptLine) {
            wordFor(keptLine, kept, { count: kept, type: vars.type });
            show(keptLine, kept > 0);
        }

        opener = button;
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function refocus() {
        if (opener && document.contains(opener)) {
            opener.focus();
        }
        opener = null;
    }

    function closeDialog(dialog) {
        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
            refocus();
        }
    }

    /** A click on the backdrop of a modal dialog lands on the dialog itself. */
    function onBackdrop(dialog, event) {
        var edges = dialog.getBoundingClientRect();

        return edges.width > 0 && (event.clientX < edges.left || event.clientX > edges.right
            || event.clientY < edges.top || event.clientY > edges.bottom);
    }

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        var list = target ? target.closest(LIST) : null;
        if (!list) {
            return;
        }
        var dialog = target.closest(DIALOG);
        var control = target.closest(CONTROLS);
        if (!control) {
            if (dialog && target === dialog && onBackdrop(dialog, event)) {
                closeDialog(dialog);
            }

            return;
        }

        if (control.hasAttribute('data-ca-fm-page')) {
            tickAll(list, true);
        } else if (control.hasAttribute('data-ca-fm-clear')) {
            tickAll(list, false);
        } else if (control.hasAttribute('data-ca-fm-strip-button')) {
            if (state(list).every) {
                tickAll(list, false);
            } else {
                list.setAttribute(EVERY, 'Y');
            }
        } else if (control.hasAttribute('data-ca-fm-do')) {
            act(list, data(control, 'do'));

            return;
        } else if (control.hasAttribute('data-ca-fm-delete')) {
            openDialog(list, control);

            return;
        } else if (control.hasAttribute('data-ca-fm-cancel')) {
            if (dialog) {
                closeDialog(dialog);
            }

            return;
        } else if (control.hasAttribute('data-ca-fm-instead')) {
            disableInstead(list);

            return;
        } else if (control.hasAttribute('data-ca-fm-confirm')) {
            act(list, 'delete');

            return;
        }
        render(list);
    });

    document.addEventListener('change', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        var list = target ? target.closest(LIST) : null;
        if (!list) {
            return;
        }
        if (target.hasAttribute('data-ca-fm-status')) {
            // A row's status menu: that value alone
            var row = target.closest(ROW);
            var input = row ? box(row) : null;
            if (input && target.value !== data(row, 'status')) {
                post(list, target.value === 'A' ? 'activate' : 'deactivate', [input.value], false);
            }

            return;
        }
        if (target.hasAttribute('data-ca-fm-all')) {
            tickAll(list, target.checked);
        } else if (!target.hasAttribute('data-ca-fm-check')) {
            return;
        }
        render(list);
    });

    // A modal dialog closes on Escape by itself; focus goes back to Delete.
    document.addEventListener('close', function (event) {
        if (event.target instanceof Element && event.target.matches(DIALOG)) {
            refocus();
        }
    }, true);

    // Where <dialog> can't be modal, Escape still closes it.
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        var dialog = document.querySelector(DIALOG + '[open]');
        if (dialog && typeof dialog.showModal !== 'function') {
            closeDialog(dialog);
        }
    });

    /**
     * The bar sticks below the admin's own fixed or sticky header, whatever
     * its height: the lowest edge of such elements at the top of the window,
     * above the bar's column.
     */
    function headerBottom(list) {
        if (typeof document.elementsFromPoint !== 'function') {
            return 0;
        }
        var rect = list.getBoundingClientRect();
        var x = rect.left + Math.min(rect.width / 2, 200);
        var bottom = 0;
        for (var round = 0; round < 4; round++) {
            var stack = document.elementsFromPoint(x, bottom + 1) || [];
            var next = bottom;
            for (var i = 0; i < stack.length; i++) {
                var element = stack[i];
                // Not the bar itself, nor what holds the list
                if (element.closest(LIST) || element.contains(list)) {
                    continue;
                }
                var position = window.getComputedStyle(element).position;
                var edges = element.getBoundingClientRect();
                if ((position === 'fixed' || position === 'sticky') && edges.height < window.innerHeight / 2) {
                    next = Math.max(next, Math.round(edges.bottom));
                    break;
                }
            }
            if (next <= bottom) {
                break;
            }
            bottom = next;
        }

        return bottom;
    }

    var queued = false;

    function placeBars() {
        queued = false;
        Array.prototype.forEach.call(document.querySelectorAll(LIST), function (list) {
            var bar = list.querySelector('[data-ca-fm-bar]');
            if (bar) {
                bar.style.top = headerBottom(list) + 'px';
            }
        });
    }

    function queuePlaceBars() {
        if (!queued && document.querySelector(LIST)) {
            queued = true;
            if (typeof window.requestAnimationFrame === 'function') {
                window.requestAnimationFrame(placeBars);
            } else {
                window.setTimeout(placeBars, 16);
            }
        }
    }

    window.addEventListener('scroll', queuePlaceBars, { passive: true });
    window.addEventListener('resize', queuePlaceBars);

    /**
     * On load, and when the browser brings the page back (Back): ticks and
     * status menus the browser restored match the bar again.
     */
    function renderAll() {
        Array.prototype.forEach.call(document.querySelectorAll(LIST), function (list) {
            list.removeAttribute(BUSY);
            list.removeAttribute('aria-busy');
            rows(list).forEach(function (row) {
                var menu = row.querySelector('[data-ca-fm-status]');
                if (menu) {
                    menu.value = data(row, 'status');
                }
            });
            render(list);
        });
        queuePlaceBars();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderAll);
    } else {
        renderAll();
    }
    window.addEventListener('pageshow', renderAll);
}());
