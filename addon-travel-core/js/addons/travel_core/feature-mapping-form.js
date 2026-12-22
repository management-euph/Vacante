/**
 * Travel Core — Feature Mappings: the forms on the Hotels, Circuits and
 * Packages tabs, where each row chooses a CS-Cart feature
 * (components/feature_select.tpl) and one Save keeps them all
 * (components/feature_form_foot.tpl).
 *
 * The server writes the page as saved. As a choice changes, before Save:
 *
 *  - the line under the row's list says which group its feature is in, and
 *    Edit opens that feature; a note about the saved feature (its style,
 *    "not written until chosen", "no longer exists") hides while the row
 *    holds another choice;
 *  - "Not saved yet", with Undo, shows beside Save while any list differs
 *    from what was loaded. Undo puts every list back.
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

    var UNSAVED = '[data-travel-fg-unsaved]';

    function each(list, callback) {
        Array.prototype.forEach.call(list, callback);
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

    /** One row: its notes about the saved feature, its outline, its feature's group. */
    function renderRow(field) {
        var select = field.querySelector('[data-travel-fg-feature]');
        var asSaved = unchanged(select);
        each(field.querySelectorAll('[data-travel-fg-saved-note]'), function (note) {
            note.hidden = !asSaved;
        });
        if (field.hasAttribute('data-travel-fg-mark-unset')) {
            field.classList.toggle('is-unset', select.value === '0' && !(asSaved && field.hasAttribute('data-travel-fg-missing')));
        }

        // Every feature is in an <optgroup>; "Not mapped" is in none.
        var option = select.options[select.selectedIndex];
        var optgroup = option ? option.closest('optgroup') : null;
        var line = field.querySelector('[data-travel-fg-group]');
        line.hidden = !optgroup;
        if (optgroup) {
            line.querySelector('[data-travel-fg-group-text]').textContent = optgroup.getAttribute('data-travel-fg-in');
            var edit = line.querySelector('a');
            edit.href = edit.href.replace(/feature_id=\d*/, 'feature_id=' + option.value);
        }
    }

    function refresh(form) {
        each(form.querySelectorAll('[data-travel-fg-field]'), renderRow);
        form.querySelector(UNSAVED).hidden = Array.prototype.every.call(form.querySelectorAll('select'), unchanged);
    }

    function refreshAll() {
        each(document.querySelectorAll(UNSAVED), function (note) {
            refresh(note.closest('form'));
        });
    }

    document.addEventListener('change', function (event) {
        var form = event.target instanceof Element ? event.target.closest('form') : null;
        if (form && form.querySelector(UNSAVED)) {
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
