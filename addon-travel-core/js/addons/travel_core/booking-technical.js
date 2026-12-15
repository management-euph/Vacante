/**
 * Travel Core — the technical details of the admin booking page
 * (components/booking_technical.tpl):
 *
 *  - its head's button folds the panel open and shut;
 *  - the exchange's steps are tabs: a click, or the arrow keys, Home and End
 *    on a focused step, shows that step's text in the viewer;
 *  - each viewer's checkbox wraps its long lines.
 *
 * The copy buttons are order-booking-card.js's. One listener per event on
 * the document: a page that arrives later (admin AJAX navigation) works
 * without re-initialising.
 */
(function () {
    'use strict';

    if (window.__travelBookingTechnical) {
        return;
    }
    window.__travelBookingTechnical = true;

    function toggle(button) {
        var body = document.getElementById(button.getAttribute('aria-controls') || '');
        var open = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (body) {
            body.hidden = !open;
        }
    }

    function tabsOf(tab) {
        var list = tab.closest('[role="tablist"]');

        return list ? Array.prototype.slice.call(list.querySelectorAll('[data-ca-travel-bv-tab]')) : [tab];
    }

    function select(tab, focus) {
        tabsOf(tab).forEach(function (other) {
            var on = other === tab;
            other.setAttribute('aria-selected', on ? 'true' : 'false');
            other.tabIndex = on ? 0 : -1;
            var panel = document.getElementById(other.getAttribute('aria-controls') || '');
            if (panel) {
                panel.hidden = !on;
            }
        });
        if (focus) {
            tab.focus();
        }
    }

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        var button = target.closest('[data-ca-travel-bv-toggle]');
        if (button) {
            toggle(button);

            return;
        }
        var tab = target.closest('[data-ca-travel-bv-tab]');
        if (tab) {
            select(tab, false);
        }
    });

    document.addEventListener('keydown', function (event) {
        var tab = event.target instanceof Element ? event.target.closest('[data-ca-travel-bv-tab]') : null;
        if (!tab) {
            return;
        }
        var tabs = tabsOf(tab);
        var at = tabs.indexOf(tab);
        var next = {
            ArrowRight: tabs[(at + 1) % tabs.length],
            ArrowDown: tabs[(at + 1) % tabs.length],
            ArrowLeft: tabs[(at - 1 + tabs.length) % tabs.length],
            ArrowUp: tabs[(at - 1 + tabs.length) % tabs.length],
            Home: tabs[0],
            End: tabs[tabs.length - 1],
        }[event.key];
        if (next) {
            event.preventDefault();
            select(next, true);
        }
    });

    document.addEventListener('change', function (event) {
        var box = event.target instanceof Element ? event.target.closest('[data-ca-travel-bv-wrap]') : null;
        var viewer = box ? box.closest('.travel-bv__viewer') : null;
        if (viewer) {
            viewer.classList.toggle('travel-bv__viewer--wrap', box.checked);
        }
    });
}());
