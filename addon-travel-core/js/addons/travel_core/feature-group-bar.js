/**
 * Travel Core — Feature Mappings: the feature group bar on the Hotels,
 * Circuits and Packages tabs (components/feature_group_bar.tpl, each row's
 * list from components/feature_select.tpl).
 *
 * The server writes the page as saved. As soon as the group or a row's
 * feature changes, before Save:
 *
 *  - the check beside the group says where the chosen features stand: all in
 *    it, how many are not (with a button that chooses the one group they all
 *    sit in, when they share one), or no group chosen;
 *  - each row's tag says where its feature stands, with a link to change its
 *    group in Products › Features when it is outside; a note about the saved
 *    feature (its style, "not written until chosen", "no longer exists")
 *    hides while the row holds another choice;
 *  - every list puts the chosen group first, labelled as this tab's group,
 *    and the others back in their order (each <optgroup>'s place with no
 *    group chosen);
 *  - "Not saved yet", with Undo and Save in the bar and beside the form's own
 *    Save, shows while anything in the form differs from what was loaded.
 *
 * Undo resets the form. The texts come from the bar's data attributes, with
 * [placeholders]. One listener per event on the document; the page is read
 * again after the browser restores a form (back, forward, reload).
 */
(function () {
    'use strict';

    if (window.__travelFeatureGroupBar) {
        return;
    }
    window.__travelFeatureGroupBar = true;

    var BAR = '[data-travel-fg-bar]';
    var GROUP = '[data-travel-fg-group-select]';
    var FEATURE = 'select[data-travel-fg-feature]';
    var FIELD = '[data-travel-fg-field]';

    function text(bar, name) {
        return bar.getAttribute('data-travel-fg-' + name) || '';
    }

    /** A label with its [placeholders] filled in; unknown ones stay. */
    function fill(template, vars) {
        return String(template).replace(/\[(\w+)]/g, function (match, name) {
            return Object.prototype.hasOwnProperty.call(vars, name) ? String(vars[name]) : match;
        });
    }

    function each(list, callback) {
        Array.prototype.forEach.call(list, callback);
    }

    function barOf(form) {
        return form ? form.querySelector(BAR) : null;
    }

    function groupSelect(bar) {
        return bar.querySelector(GROUP);
    }

    /** The group chosen in the bar now: its id ('0' for none) and name. */
    function chosenGroup(bar) {
        var select = groupSelect(bar);
        if (!select || select.value === '0' || select.selectedIndex < 0) {
            return { id: '0', name: '' };
        }

        return { id: select.value, name: select.options[select.selectedIndex].text };
    }

    /** The value a list was loaded with: its selected option, else its first. */
    function savedValue(select) {
        for (var i = 0; i < select.options.length; i++) {
            if (select.options[i].defaultSelected) {
                return select.options[i].value;
            }
        }

        return select.options.length ? select.options[0].value : '';
    }

    function changed(control) {
        if (control.disabled || !control.name) {
            return false;
        }
        if (control.tagName === 'SELECT') {
            if (control.multiple) {
                return Array.prototype.some.call(control.options, function (option) {
                    return option.selected !== option.defaultSelected;
                });
            }

            return control.value !== savedValue(control);
        }
        if (control.tagName === 'TEXTAREA') {
            return control.value !== control.defaultValue;
        }
        if (control.tagName !== 'INPUT') {
            return false;
        }
        if (control.type === 'checkbox' || control.type === 'radio') {
            return control.checked !== control.defaultChecked;
        }
        if (['hidden', 'submit', 'button', 'reset', 'image', 'file'].indexOf(control.type) !== -1) {
            return false;
        }

        return control.value !== control.defaultValue;
    }

    /** A row's chosen feature: its id and its group's id and name, or null. */
    function featureOf(select) {
        var option = select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
        if (!option || option.value === '0') {
            return null;
        }
        var parent = option.parentNode;
        var grouped = parent && parent.tagName === 'OPTGROUP';

        return {
            id: option.value,
            group: grouped ? (parent.getAttribute('data-travel-fg-group') || '0') : '0',
            name: grouped ? (parent.getAttribute('data-travel-fg-name') || '') : '',
        };
    }

    function tag(state, label) {
        var span = document.createElement('span');
        span.className = 'travel-fg-tag' + (state ? ' ' + state : '');
        span.textContent = label;

        return span;
    }

    function changeLink(bar, featureId) {
        var link = document.createElement('a');
        link.className = 'travel-fg-change';
        link.href = text(bar, 'change-url').replace(/([?&]feature_id=)\d*/, '$1' + featureId);
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.title = text(bar, 'change-title');
        link.appendChild(document.createTextNode(text(bar, 'change')));
        var arrow = document.createElement('span');
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = ' \u2197';
        link.appendChild(arrow);

        return link;
    }

    /** One row: its notes about the saved feature, its outline, its tag. */
    function renderRow(bar, select, group) {
        var field = select.closest(FIELD);
        if (!field) {
            return;
        }
        var unchanged = select.value === savedValue(select);
        each(field.querySelectorAll('[data-travel-fg-saved-note]'), function (note) {
            note.hidden = !unchanged;
        });
        if (field.hasAttribute('data-travel-fg-mark-unset')) {
            field.classList.toggle('is-unset', select.value === '0' && !(unchanged && field.hasAttribute('data-travel-fg-missing')));
        }

        var slot = field.querySelector('[data-travel-fg-tag]');
        if (!slot) {
            return;
        }
        while (slot.firstChild) {
            slot.removeChild(slot.firstChild);
        }
        var feature = featureOf(select);
        if (!feature) {
            return;
        }
        if (group.id === '0') {
            slot.appendChild(tag('', feature.name ? fill(text(bar, 'tag-in'), { group: feature.name }) : text(bar, 'tag-none')));
        } else if (feature.group === group.id) {
            slot.appendChild(tag('is-in', fill(text(bar, 'tag-in'), { group: group.name })));
        } else {
            slot.appendChild(tag('is-out', feature.name
                ? fill(text(bar, 'tag-out'), { current: feature.name, group: group.name })
                : fill(text(bar, 'tag-out-none'), { group: group.name })));
            slot.appendChild(changeLink(bar, feature.id));
        }
    }

    /** The check beside the group, from every row's choice now. */
    function renderCheck(bar, form, group) {
        var total = 0;
        var outside = 0;
        var homes = {};
        each(form.querySelectorAll(FEATURE), function (select) {
            var feature = featureOf(select);
            if (!feature) {
                return;
            }
            total++;
            if (group.id !== '0' && feature.group !== group.id) {
                outside++;
                homes[feature.group] = feature.name;
            }
        });

        var state = 'none';
        var label;
        if (group.id === '0') {
            label = text(bar, 'any');
        } else if (!total) {
            label = text(bar, 'empty');
        } else if (!outside) {
            state = 'in';
            label = total === 1
                ? fill(text(bar, 'one-in'), { group: group.name })
                : fill(text(bar, 'all-in'), { count: total, group: group.name });
        } else {
            state = 'out';
            if (total === 1) {
                label = fill(text(bar, 'one-out'), { group: group.name });
            } else if (outside === 1) {
                label = fill(text(bar, 'out-one'), { total: total, group: group.name });
            } else {
                label = fill(text(bar, 'out'), { count: outside, total: total, group: group.name });
            }
        }

        var chip = bar.querySelector('[data-travel-fg-chip]');
        if (chip) {
            chip.className = 'travel-fg-check__chip is-' + state;
            chip.textContent = label;
        }

        // Every chosen feature outside the group, all in one other group: offer it.
        var ids = Object.keys(homes);
        var home = state === 'out' && outside === total && ids.length === 1 && ids[0] !== '0' ? ids[0] : '';
        var offer = bar.querySelector('[data-travel-fg-home]');
        if (!offer) {
            return;
        }
        offer.hidden = !home;
        if (!home) {
            return;
        }
        var homeName = homes[home] || '#' + home;
        var homeText = offer.querySelector('[data-travel-fg-home-text]');
        if (homeText) {
            homeText.textContent = fill(text(bar, total === 1 ? 'home-one' : 'home-all'), { group: homeName });
        }
        var use = offer.querySelector('[data-travel-fg-use]');
        if (use) {
            use.setAttribute('data-travel-fg-use', home);
            use.textContent = fill(text(bar, 'use-text'), { group: homeName });
        }
    }

    /** The chosen group's list first, labelled as this tab's; the others in their order. */
    function reorder(form, group) {
        each(form.querySelectorAll(FEATURE), function (select) {
            var value = select.value;
            var lists = Array.prototype.slice.call(select.getElementsByTagName('optgroup'));
            var rank = function (list) {
                return group.id !== '0' && list.getAttribute('data-travel-fg-group') === group.id
                    ? -1
                    : parseInt(list.getAttribute('data-travel-fg-sort'), 10) || 0;
            };
            lists.sort(function (a, b) {
                return rank(a) - rank(b);
            });
            lists.forEach(function (list) {
                var label = list.getAttribute(rank(list) === -1 ? 'data-travel-fg-chosen' : 'data-travel-fg-plain');
                if (label) {
                    list.label = label;
                }
                select.appendChild(list);
            });
            select.value = value;
        });
    }

    function refresh(bar) {
        var form = bar.closest('form');
        if (!form) {
            return;
        }
        var group = chosenGroup(bar);
        renderCheck(bar, form, group);
        each(form.querySelectorAll(FEATURE), function (select) {
            renderRow(bar, select, group);
        });
        var dirty = Array.prototype.some.call(form.elements, changed);
        each(form.querySelectorAll('[data-travel-fg-unsaved]'), function (element) {
            element.hidden = !dirty;
        });
    }

    function refreshAll() {
        each(document.querySelectorAll(BAR), function (bar) {
            var form = bar.closest('form');
            if (form) {
                reorder(form, chosenGroup(bar));
                refresh(bar);
            }
        });
    }

    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        var bar = barOf(target.closest('form'));
        if (!bar) {
            return;
        }
        if (target.matches(GROUP)) {
            reorder(target.form, chosenGroup(bar));
        }
        refresh(bar);
    });

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        var use = target ? target.closest('[data-travel-fg-use]') : null;
        var undo = target ? target.closest('[data-travel-fg-undo]') : null;
        var bar = (use || undo) ? (use || undo).closest(BAR) : null;
        if (!bar) {
            return;
        }
        var select = groupSelect(bar);
        if (use && select) {
            select.value = use.getAttribute('data-travel-fg-use') || '0';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        } else if (undo && select && select.form) {
            select.form.reset();
        }
        // The button goes away with the change: keep the focus in the bar.
        if (select) {
            select.focus();
        }
    });

    // A reset puts the values back after its event: read the form then.
    document.addEventListener('reset', function (event) {
        var bar = event.target instanceof Element ? barOf(event.target) : null;
        if (bar) {
            setTimeout(function () {
                var form = bar.closest('form');
                if (form) {
                    reorder(form, chosenGroup(bar));
                    refresh(bar);
                }
            }, 0);
        }
    }, true);

    // The browser may restore a form's values (back, forward, reload).
    window.addEventListener('pageshow', refreshAll);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refreshAll);
    } else {
        refreshAll();
    }
}());
