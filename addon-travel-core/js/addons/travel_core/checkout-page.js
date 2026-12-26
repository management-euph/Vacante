/**
 * The checkout page of a travel booking (components/checkout_page.tpl,
 * ViewModels\CheckoutPageFactory), around the store's own form:
 *
 *  - the booking's step bar goes above the form and the order summary;
 *  - an empty contact name gets the first tourist's, as if typed there, and
 *    a note under it says where it comes from;
 *  - the summary's "1 Product(s)" says what it is: "Stay, 6 nights";
 *  - the payment choices become short rows (booking-pages.css .travel-pay-*).
 *
 * The page belongs to the theme: each part looks for what it needs, and
 * where that is missing the page stays as the theme draws it. CS-Cart
 * renders checkout blocks again over AJAX, so everything runs again on every
 * commoninit and does nothing twice.
 */
(function () {
    'use strict';

    var PAGE = '[data-travel-checkout]';
    var PLACED = 'data-placed';
    var FORM = '#litecheckout_form, .litecheckout__form, form[name^="litecheckout"]';
    var PLACE_ORDER = 'button[name="dispatch[checkout.place_order]"], #litecheckout_place_order';
    var PAYMENT = 'input[type="radio"][name="selected_payment_method"], input[type="radio"].cm-select-payment';
    var TITLE = 'h1, .litecheckout__page-title, .ty-mainbox-title';
    /** Where "1 Product(s)" speaks of the cart in the page's header, not of the order. */
    var ELSEWHERE = 'header, .tygh-header, .tygh-top-panel, .ty-dropdown-box, [id^="cart_status"], .travel-ccard, script, style';

    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function words(text) {
        return (text || '').replace(/\s+/g, ' ').trim();
    }

    /** What an element says in words: a drawn logo's own ("VISA") are a picture. */
    function said(el) {
        if (el.matches('svg')) return '';
        var copy = el.cloneNode(true);
        all('svg', copy).forEach(function (svg) { svg.remove(); });
        return words(copy.textContent);
    }

    function isShown(el) {
        for (var node = el; node && node !== document.documentElement; node = node.parentElement) {
            if (getComputedStyle(node).display === 'none') return false;
        }
        return true;
    }

    function labelOf(field) {
        return (field.labels && field.labels[0]) || null;
    }

    // ── The page's data ────────────────────────────────────────────────
    /**
     * The newest answer's. A summary rendered again brings a new one, with
     * its own bar; the bar placed before goes. Without a booking left on the
     * page the bar goes too.
     */
    function currentPage() {
        var pages = all(PAGE);
        var fresh = pages.filter(function (page) { return !page.hasAttribute(PLACED); });
        if (!fresh.length && document.querySelector('.travel-ccard--sidebar')) return pages[0] || null;
        pages.forEach(function (page) {
            if (page.hasAttribute(PLACED)) page.remove();
        });
        return fresh[fresh.length - 1] || null;
    }

    // ── The step bar ───────────────────────────────────────────────────
    /**
     * Beside others on one line: a floated column, a flex row's or a grid's
     * item. A column of the theme's grid counts on a phone too, where the
     * columns stand under each other: turned, the phone puts them back.
     */
    function isBeside(el) {
        if (el.matches('.row-fluid > [class*="span"], .row > [class*="span"], .row > [class*="col-"]')) return true;
        var parent = getComputedStyle(el.parentElement);
        if (/grid/.test(parent.display)) return true;
        if (/flex/.test(parent.display)) return !/^column/.test(parent.flexDirection);
        return /left|right/.test(getComputedStyle(el).getPropertyValue('float'));
    }

    function isTitleRow(el) {
        var title = el.matches(TITLE) ? el : el.querySelector(TITLE);
        return title !== null && words(title.textContent) !== '' && words(title.textContent) === words(el.textContent);
    }

    /**
     * What the bar goes before: the row that holds the form, above the
     * summary's column too, and above the page's title. Null when the page
     * has no form to stand above.
     */
    function belowTheBar(page) {
        var anchor = all([FORM, PAYMENT, PLACE_ORDER].join(', ')).filter(function (el) {
            return !el.contains(page);
        })[0];
        if (!anchor) return null;
        var row = anchor;
        while (row.parentElement && !row.parentElement.contains(page)) row = row.parentElement;
        while (row.parentElement && row.parentElement !== document.body && isBeside(row)) row = row.parentElement;
        if (!row.parentElement) return null;
        var before = row.previousElementSibling;
        return before && isTitleRow(before) ? before : row;
    }

    function placeSteps(page) {
        if (page.hasAttribute(PLACED)) return;
        var below = belowTheBar(page);
        if (!below) return;
        below.parentElement.insertBefore(page, below);
        page.setAttribute(PLACED, '');
        page.hidden = false;
    }

    // ── "Stay, 6 nights" ───────────────────────────────────────────────
    function nameTheStay(page) {
        var items = words(page.getAttribute('data-items'));
        var stay = page.getAttribute('data-stay');
        if (!items || !stay) return;
        var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        var found = [];
        while (walker.nextNode()) {
            var node = walker.currentNode;
            if (words(node.nodeValue) === items && !node.parentElement.closest(ELSEWHERE + ', ' + PAGE)) found.push(node);
        }
        found.forEach(function (node) { node.nodeValue = stay; });
    }

    // ── The contact name ───────────────────────────────────────────────
    /** The guest typed in a name field (or emptied it): it is theirs from then on. */
    var theirs = false;
    var filling = false;
    /** The page heard of the name once. A store that renders the field again, empty, gets it back quietly: told each time, it would render again. */
    var told = false;

    /**
     * The label of one field for the whole name, whatever the field is called
     * inside ("Primul nume si ultimul nume"). The whole label: "Numele complet
     * al firmei" is somebody else's.
     */
    var WHOLE_NAME = /^(first name and last name|full name|primul nume si ultimul nume|(pre)?nume(le)? si (pre)?nume(le)?|nume(le)? complet)[ *:]*$/;

    function labelText(field) {
        var label = labelOf(field);
        var text = (label && label.textContent) || field.getAttribute('aria-label') || field.placeholder;
        return words(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    /** Which name a field holds, and whose: '' the contact's, b_ and s_ the addresses', 'label' by its label alone. Null for any other field. */
    function nameOf(field) {
        var is = /^user_data\[([bs]_)?(full_?name|firstname|lastname)]$/.exec(field.name);
        if (is) return { whose: is[1] || '', part: is[2].replace('_', '') };
        return /^user_data\[/.test(field.name) && WHOLE_NAME.test(labelText(field)) ? { whose: 'label', part: 'fullname' } : null;
    }

    /** The contact's name fields that show, else the billing or the delivery address's. */
    function nameFields() {
        var found = {};
        all('input[name^="user_data["]').forEach(function (field) {
            var is = nameOf(field);
            if (!is || field.type === 'hidden' || field.disabled || field.readOnly || !isShown(field)) return;
            found[is.whose] = found[is.whose] || {};
            found[is.whose][is.part] = found[is.whose][is.part] || field;
        });
        return found[''] || found.label || found.b_ || found.s_ || null;
    }

    /** What goes where: one field for the whole name, or the first and the last name apart. */
    function namesFor(fields, first, last) {
        if (!fields.fullname && fields.lastname) {
            return (fields.firstname ? [[fields.firstname, first]] : []).concat([[fields.lastname, last]]);
        }
        return [[fields.fullname || fields.firstname, words(first + ' ' + last)]];
    }

    function type(field, value) {
        field.value = value;
        if (told) return;
        filling = true;
        ['input', 'change'].forEach(function (name) {
            field.dispatchEvent(new Event(name, { bubbles: true }));
        });
        filling = false;
    }

    /** The note goes under the field; a theme that would draw it elsewhere gets none. */
    function noteUnder(field, text) {
        var box = field.parentElement;
        if (box.querySelector('.travel-contact-note')) return;
        var label = labelOf(field);
        var gap = function () { return label ? label.getBoundingClientRect().top - field.getBoundingClientRect().top : 0; };
        var before = gap();
        var note = document.createElement('small');
        note.className = 'travel-contact-note';
        note.textContent = text;
        box.appendChild(note);
        var isUnder = note.getBoundingClientRect().top >= field.getBoundingClientRect().bottom - 1;
        if (!isUnder || Math.abs(gap() - before) > 1) note.remove();
    }

    function removeNotes() {
        all('.travel-contact-note').forEach(function (note) { note.remove(); });
    }

    function fillContact(page) {
        var first = words(page.getAttribute('data-first'));
        var last = words(page.getAttribute('data-last'));
        var fields = first || last ? nameFields() : null;
        if (!fields) return;
        var names = namesFor(fields, first, last);
        var isEmpty = names.every(function (name) { return words(name[0].value) === ''; });
        if (isEmpty && !theirs) {
            names.forEach(function (name) { type(name[0], name[1]); });
            told = true;
        }

        var isOurs = names.every(function (name) { return words(name[0].value) === name[1]; });
        if (isOurs) noteUnder(names[names.length - 1][0], page.getAttribute('data-contact-note') || '');
        else removeNotes();
    }

    document.addEventListener('input', function (event) {
        if (filling || !(event.target instanceof HTMLInputElement) || !nameOf(event.target)) return;
        theirs = true;
        removeNotes();
    });

    // ── The payment choices ────────────────────────────────────────────
    /** One choice as the theme draws it: a box with the radio and, after it, the label with all its words. */
    function readRow(radio) {
        var label = labelOf(radio);
        var box = radio.parentElement;
        if (!label || !box || label.parentElement !== box || !isShown(label)) return null;
        var parts = Array.from(box.children);
        if (parts.indexOf(label) < parts.indexOf(radio)) return null;
        if (!said(label) || said(box) !== said(label)) return null;
        return all('input[type="radio"]', box).length === 1 ? { radio: radio, label: label, box: box } : null;
    }

    function dressRow(row) {
        var hasName = false;
        var hasLogo = false;
        // A theme may wrap the label's parts once more.
        var parts = row.label;
        while (parts.children.length === 1 && parts.children[0].children.length > 0
            && said(parts.children[0]) === said(parts)) {
            parts = parts.children[0];
            parts.classList.add('travel-pay-row__pass');
        }
        Array.prototype.forEach.call(parts.children, function (part) {
            if (said(part)) {
                part.classList.add(hasName ? 'travel-pay-row__line' : 'travel-pay-row__name');
                hasName = true;
            } else if (part.matches('img, svg') || part.querySelector('img, svg')) {
                part.classList.add('travel-pay-row__logo');
                hasLogo = true;
            }
        });
        row.radio.classList.add('travel-pay-row__radio');
        row.label.classList.add('travel-pay-row__face');
        row.box.classList.add('travel-pay-row');
        row.box.classList.toggle('travel-pay-row--logo', hasLogo);
    }

    function shortenPayments() {
        var radios = all(PAYMENT).filter(function (radio) {
            var label = labelOf(radio);
            return label && isShown(label);
        });
        var rows = radios.map(readRow);
        if (!rows.length || rows.indexOf(null) !== -1) return;
        var list = rows[0].box.parentElement;
        if (!list || rows.some(function (row) { return row.box.parentElement !== list; })) return;
        list.classList.add('travel-pay-list');
        rows.forEach(dressRow);
    }

    // ── Together ───────────────────────────────────────────────────────
    function apply() {
        var page = currentPage();
        if (!page) return;
        placeSteps(page);
        nameTheStay(page);
        shortenPayments();
        fillContact(page);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', apply);
    } else {
        apply();
    }
    if (window.jQuery && jQuery.ceEvent) {
        jQuery.ceEvent('on', 'ce.commoninit', apply);
    }
})();
