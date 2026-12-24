/**
 * Travel Core — Feature Mappings: the forms whose rows choose a CS-Cart
 * feature (components/feature_select.tpl): the Hotels, Circuits and Packages
 * tabs, where one Save keeps every row (components/feature_form_foot.tpl),
 * and a hotel value's Edit page.
 *
 * The server writes the page as saved. As a choice changes, before Save:
 *
 *  - each list says what a feature is already used for ("Transport #21 ·
 *    used by Packages › Transport"): by the form's other rows, for the
 *    feature each holds now and the ones its hotel values have, which keep
 *    theirs whatever the row holds; and by another tab, as the server wrote
 *    on the option. The chosen one shows its name alone;
 *  - under the list, the chosen feature's style and group, and Edit opens
 *    it; then, in red, that another detail uses it too, or that its style
 *    cannot hold this detail. A note about the saved feature ("no longer
 *    exists", "no value linked") hides while the row holds another choice;
 *  - "Not saved yet", with Undo, shows beside Save while any list differs
 *    from what was loaded. Undo puts every list back. Until then Apply,
 *    which writes the saved choices, waits.
 *
 * One listener per event on the document; the page is read again after the
 * browser restores a form (back, forward, reload).
 */
(function () {
    'use strict';

    if (window.__travelFeatureMappingForm) {
        return;
    }
    window.__travelFeatureMappingForm = true;

    var TEXTS = '[data-travel-fg-texts]';
    var UNSAVED = '[data-travel-fg-unsaved]';

    /** Each option's own text, before what it is used for is added. */
    var names = new WeakMap();

    function each(list, callback) {
        Array.prototype.forEach.call(list, callback);
    }

    function write(element, text) {
        if (element.textContent !== text) {
            element.textContent = text;
        }
    }

    /** Whether a list still holds the option it was loaded with: the selected one, else its first. */
    function unchanged(select) {
        var saved = select.options[0];
        each(select.options, function (option) {
            if (option.defaultSelected) {
                saved = option;
            }
        });

        return !saved || select.value === saved.value;
    }

    /** The form's rows, each with its list and the option it holds (null: "Not mapped"). */
    function rowsOf(form) {
        return Array.prototype.map.call(form.querySelectorAll('[data-travel-fg-field]'), function (field) {
            var select = field.querySelector('[data-travel-fg-feature]');
            var option = select.options[select.selectedIndex];

            return {
                field: field,
                select: select,
                chosen: option && option.value !== '0' ? option : null,
                name: field.getAttribute('data-travel-fg-name'),
                facility: field.hasAttribute('data-travel-fg-facility'),
                // feature id => the row's hotel values that have it, in words
                values: JSON.parse(field.getAttribute('data-travel-fg-values') || '{}')
            };
        });
    }

    /**
     * What else a row's option is used for: the form's other rows that hold
     * it now, those whose hotel values have it, then what the server wrote
     * on it. The hotel's facility details may share one feature.
     */
    function usesOf(option, row, rows) {
        var holding = [];
        var values = [];
        rows.forEach(function (other) {
            if (other === row || (row.facility && other.facility)) {
                return;
            }
            // Once a row: its values go with its name.
            if (other.chosen && other.chosen.value === option.value) {
                holding.push(other.name);
            } else if (other.values[option.value]) {
                values.push(other.values[option.value]);
            }
        });
        var used = holding.concat(values);
        var count = used.length + Number(option.getAttribute('data-travel-fg-uses') || 0);
        if (option.hasAttribute('data-travel-fg-used')) {
            used.push(option.getAttribute('data-travel-fg-used'));
        }

        return { text: used.join(', '), count: count };
    }

    /** One of the form's texts with [use] filled in (components/feature_form_texts.tpl). */
    function say(texts, attribute, use) {
        return texts.getAttribute(attribute).split('[use]').join(use);
    }

    /** One row's list: what each feature is used for, beside its name. */
    function renderOptions(row, rows, texts) {
        each(row.select.options, function (option) {
            if (option.value === '0') {
                return;
            }
            if (!names.has(option)) {
                names.set(option, option.textContent.trim());
            }
            var uses = option === row.chosen ? { text: '' } : usesOf(option, row, rows);
            write(option, names.get(option) + (uses.text ? ' · ' + say(texts, 'data-travel-fg-used-by', uses.text) : ''));
        });
    }

    /** The lines under one row's list, for the feature it holds. */
    function renderLines(row, rows, texts) {
        var field = row.field;
        var chosen = row.chosen;
        var asSaved = unchanged(row.select);
        each(field.querySelectorAll('[data-travel-fg-saved-note]'), function (note) {
            note.hidden = !asSaved;
        });

        var unset = field.querySelector('[data-travel-fg-unset]');
        if (unset) {
            unset.hidden = Boolean(chosen) || (asSaved && field.hasAttribute('data-travel-fg-gone'));
            field.classList.toggle('is-unset', !unset.hidden);
        }

        // Every feature is in an <optgroup>; "Not mapped" is in none.
        var type = chosen ? chosen.getAttribute('data-travel-fg-type') : '';
        var line = field.querySelector('[data-travel-fg-group]');
        line.hidden = !chosen;
        if (chosen) {
            write(line.querySelector('[data-travel-fg-type-name]'), texts.getAttribute('data-travel-fg-type-' + type.toLowerCase()) || '');
            write(line.querySelector('[data-travel-fg-group-text]'), chosen.closest('optgroup').getAttribute('data-travel-fg-in'));
            var edit = line.querySelector('a');
            edit.href = edit.href.replace(/feature_id=\d*/, 'feature_id=' + chosen.value);
        }

        var uses = chosen ? usesOf(chosen, row, rows) : { text: '', count: 0 };
        var also = field.querySelector('[data-travel-fg-also]');
        also.hidden = uses.count === 0;
        if (uses.count > 0) {
            write(also.firstElementChild, say(texts, uses.count === 1 ? 'data-travel-fg-also-one' : 'data-travel-fg-also-many', uses.text));
        }
        field.querySelector('[data-travel-fg-misfit]').hidden = !chosen || field.getAttribute('data-travel-fg-fits').split(' ').indexOf(type) >= 0;
    }

    /** "Not saved yet" beside Save; Apply, a form of its own on the same tab, waits for Save. */
    function renderUnsaved(form) {
        var note = form.querySelector(UNSAVED);
        if (!note) {
            return;
        }
        var saved = Array.prototype.every.call(form.querySelectorAll('select'), unchanged);
        note.hidden = saved;
        each(document.querySelectorAll('[data-travel-fg-apply]'), function (apply) {
            // 0: the saved choices write nothing, so it stays off.
            apply.querySelector('button').disabled = !saved || apply.getAttribute('data-travel-fg-apply') === '0';
            apply.querySelector('[data-travel-fg-save-first]').hidden = saved;
        });
    }

    function refresh(form) {
        var texts = form.querySelector(TEXTS);
        var rows = rowsOf(form);
        rows.forEach(function (row) {
            renderOptions(row, rows, texts);
            renderLines(row, rows, texts);
        });
        renderUnsaved(form);
    }

    function refreshAll() {
        each(document.querySelectorAll(TEXTS), function (texts) {
            refresh(texts.closest('form'));
        });
    }

    document.addEventListener('change', function (event) {
        var form = event.target instanceof Element ? event.target.closest('form') : null;
        if (form && form.querySelector(TEXTS)) {
            refresh(form);
        }
    });

    document.addEventListener('click', function (event) {
        var undo = event.target instanceof Element ? event.target.closest('[data-travel-fg-undo]') : null;
        if (undo) {
            undo.form.reset();
            refresh(undo.form);
            // Undo hides with the note. The focus stays in the same place, so
            // Tab goes to Save, but not on Save: a second Enter must not save.
            var foot = undo.closest(UNSAVED).parentElement;
            foot.tabIndex = -1;
            foot.focus();
        }
    });

    // The browser may restore a form's values (back, forward, reload).
    window.addEventListener('pageshow', refreshAll);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refreshAll);
    } else {
        refreshAll();
    }
}());
