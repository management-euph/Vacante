import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioural tests for the admin booking page's technical details
 * (addon-travel-core/js/addons/travel_core/booking-technical.js, markup of
 * components/booking_technical.tpl): the head folds the panel, the
 * exchange's steps are tabs (click and keyboard), a viewer wraps its lines;
 * and the head's copy button keeps its icon (order-booking-card.js).
 */

let copied = [];

function page() {
    document.body.innerHTML = `
        <section class="travel-bv__tech">
            <div class="travel-bv__tech-head">
                <h3><button type="button" id="toggle" aria-expanded="false" aria-controls="travel_bv_tech_body" data-ca-travel-bv-toggle><svg class="travel-fold-chevron" aria-hidden="true"></svg><span>Detalii tehnice</span></button></h3>
                <button type="button" id="copy-all" data-ca-travel-copy="Booking #1" data-ca-travel-copied="Copiat"><svg class="icon"></svg><span data-ca-travel-copy-label>Copiază tot pentru suport</span></button>
            </div>
            <div id="travel_bv_tech_body" hidden>
                <div role="tablist">
                    <button type="button" role="tab" id="s1_tab" aria-selected="true" aria-controls="s1" tabindex="0" data-ca-travel-bv-tab><span>Datele rezervării</span></button>
                    <button type="button" role="tab" id="s2_tab" aria-selected="false" aria-controls="s2" tabindex="-1" data-ca-travel-bv-tab><span>Cererea pregătită</span></button>
                    <button type="button" role="tab" id="s3_tab" aria-selected="false" aria-controls="s3" tabindex="-1" data-ca-travel-bv-tab><span>Răspunsul Novoton</span></button>
                </div>
                <div class="travel-bv__viewer" role="tabpanel" id="s1"><label><input type="checkbox" id="wrap1" data-ca-travel-bv-wrap> Încadrează rândurile</label></div>
                <div class="travel-bv__viewer" role="tabpanel" id="s2" hidden></div>
                <div class="travel-bv__viewer" role="tabpanel" id="s3" hidden></div>
            </div>
        </section>`;
}

function selected() {
    return Array.from(document.querySelectorAll('[role="tab"]'))
        .filter((tab) => tab.getAttribute('aria-selected') === 'true')
        .map((tab) => tab.id);
}

function shown() {
    return Array.from(document.querySelectorAll('[role="tabpanel"]')).filter((panel) => !panel.hidden).map((panel) => panel.id);
}

function key(target, name) {
    target.dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true }));
}

beforeAll(async () => {
    Object.defineProperty(window, 'isSecureContext', { value: true, writable: true, configurable: true });
    Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: (text) => { copied.push(text); return Promise.resolve(); } },
        writable: true,
        configurable: true,
    });
    await import('../../addon-travel-core/js/addons/travel_core/booking-technical.js');
    await import('../../addon-travel-core/js/addons/travel_core/order-booking-card.js');
});

beforeEach(() => {
    copied = [];
    page();
});

describe('booking page technical details', () => {
    it('opens and folds the panel from its head', () => {
        const toggle = document.getElementById('toggle');
        const body = document.getElementById('travel_bv_tech_body');

        toggle.querySelector('span').click();
        expect(toggle.getAttribute('aria-expanded')).toBe('true');
        expect(body.hidden).toBe(false);

        toggle.click();
        expect(toggle.getAttribute('aria-expanded')).toBe('false');
        expect(body.hidden).toBe(true);
    });

    it('shows the step that is clicked, and only that one', () => {
        document.querySelector('#s3_tab span').click();

        expect(selected()).toEqual(['s3_tab']);
        expect(shown()).toEqual(['s3']);
        expect(document.getElementById('s3_tab').tabIndex).toBe(0);
        expect(document.getElementById('s1_tab').tabIndex).toBe(-1);
    });

    it('moves between steps with the arrow keys, Home and End, wrapping around', () => {
        const first = document.getElementById('s1_tab');

        key(first, 'ArrowRight');
        expect(selected()).toEqual(['s2_tab']);
        expect(document.activeElement.id).toBe('s2_tab');

        key(document.getElementById('s2_tab'), 'End');
        expect(shown()).toEqual(['s3']);

        key(document.getElementById('s3_tab'), 'ArrowRight');
        expect(selected()).toEqual(['s1_tab']);

        key(first, 'ArrowLeft');
        expect(selected()).toEqual(['s3_tab']);

        key(document.getElementById('s3_tab'), 'Home');
        expect(selected()).toEqual(['s1_tab']);
    });

    it('wraps a viewer\'s lines while its box is ticked', () => {
        const box = document.getElementById('wrap1');
        const viewer = document.getElementById('s1');

        box.click();
        expect(viewer.classList.contains('travel-bv__viewer--wrap')).toBe(true);

        box.click();
        expect(viewer.classList.contains('travel-bv__viewer--wrap')).toBe(false);
    });

    it('copies everything for support and says so without losing the icon', async () => {
        const button = document.getElementById('copy-all');

        button.querySelector('span').click();
        await Promise.resolve();

        expect(copied).toEqual(['Booking #1']);
        expect(button.querySelector('[data-ca-travel-copy-label]').textContent).toBe('Copiat');
        expect(button.querySelector('svg.icon')).not.toBeNull();
    });
});
