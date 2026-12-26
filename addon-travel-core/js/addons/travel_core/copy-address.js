/**
 * A hotel's address that a click copies (components/copy_address.tpl): the
 * hotel page, the booking pages and the checkout card.
 *
 * One listener for the whole page, so an address that arrives later (the
 * checkout re-renders its summary over AJAX) works at once. .travel-copy-on
 * on <html> tells the stylesheet that the buttons work.
 *
 * The clipboard API needs https (or localhost) and may be refused; the text
 * is then copied the old way. When neither works, the address is selected,
 * ready for Ctrl+C, and nothing says it was copied.
 */
(function () {
    'use strict';

    var ANSWER_MS = 2000;
    var DONE = 'travel-copy--done';
    /** By .travel-copy: the tip's own words and the timer that brings them back. */
    var answers = new WeakMap();

    function copyTheOldWay(text) {
        var field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.setAttribute('aria-hidden', 'true');
        field.style.cssText = 'position:fixed;top:0;left:-9999px;opacity:0';
        document.body.appendChild(field);
        field.focus();
        field.select();
        try {
            return document.execCommand('copy');
        } catch {
            return false;
        } finally {
            field.remove();
        }
    }

    function copy(text) {
        if (!navigator.clipboard || !navigator.clipboard.writeText) {
            return Promise.resolve(copyTheOldWay(text));
        }
        return navigator.clipboard.writeText(text).then(
            function () { return true; },
            function () { return copyTheOldWay(text); }
        );
    }

    function selectAddress(box) {
        var shown = box.querySelector('.travel-copy__text');
        var selection = window.getSelection ? window.getSelection() : null;
        if (!shown || !selection) return;
        var range = document.createRange();
        range.selectNodeContents(shown);
        selection.removeAllRanges();
        selection.addRange(range);
    }

    /** "Address copied" and the green tick for two seconds; a new click starts them again. */
    function answer(box, words) {
        var tip = box.querySelector('.travel-copy__tip');
        var said = box.querySelector('.travel-copy__said');
        var open = answers.get(box);
        if (open) clearTimeout(open.timer);
        var before = open ? open.tip : (tip ? tip.textContent : '');
        if (tip) tip.textContent = words;
        if (said) said.textContent = words;
        box.classList.add(DONE);
        answers.set(box, {
            tip: before,
            timer: setTimeout(function () {
                if (tip) tip.textContent = before;
                if (said) said.textContent = '';
                box.classList.remove(DONE);
                answers.delete(box);
            }, ANSWER_MS)
        });
    }

    document.addEventListener('click', function (event) {
        var button = event.target instanceof Element ? event.target.closest('[data-travel-copy]') : null;
        if (!button) return;
        var box = button.closest('.travel-copy');
        var text = button.getAttribute('data-travel-copy');
        if (!box || !text) return;
        event.preventDefault();
        // The old way takes the focus to its own field: give it back.
        var focused = document.activeElement;
        copy(text).then(function (copied) {
            if (focused instanceof HTMLElement && document.activeElement !== focused) focused.focus();
            if (copied) answer(box, button.getAttribute('data-travel-copied') || '');
            else selectAddress(box);
        });
    });

    document.documentElement.classList.add('travel-copy-on');
})();
