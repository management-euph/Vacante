import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Behavioral tests for the novoton booking-form module
 * (addon-novoton-holidays/js/addons/novoton_holidays/booking-form.js) — the
 * REAL file the storefront loads, extracted from booking_form.tpl. Covers
 * the nvtLabel raw-lang-key guard, HTML escaping, the children-ages
 * collector the initial-load recalc depends on, and the submit validation.
 */
beforeAll(async () => {
    document.body.innerHTML = '<form id="novoton-booking-form"></form>';
    window.bookingData = {
        checkIn: '2026-08-10',
        numRooms: 1,
        ajaxRecalculateUrl: 'index.php?dispatch=novoton_booking.ajax_recalculate_price',
    };
    window.NovotonBookingI18n = {
        fillAllFields: 'Completați câmpurile',
        available: '_novoton_holidays.available', // raw key — guard must swap the fallback in
    };
    await import('../../addon-novoton-holidays/js/addons/novoton_holidays/booking-form.js');
});

describe('nvtLabel (raw-lang-key guard)', () => {
    it('returns the config label when it is a real translation', () => {
        expect(window.nvtLabel ?? nvtLabelFrom()).toBeTypeOf('function');
        expect(nvtLabelFrom()('fillAllFields', 'fb')).toBe('Completați câmpurile');
    });

    it('falls back for raw "_"-prefixed and missing values', () => {
        const t = nvtLabelFrom();
        expect(t('available', 'Disponibil')).toBe('Disponibil');
        expect(t('nonexistent', 'fb')).toBe('fb');
    });

    function nvtLabelFrom() {
        // Classic-script top-level functions become window globals.
        return window.nvtLabel;
    }
});

describe('escapeHtml', () => {
    it('escapes markup-significant characters', () => {
        expect(window.escapeHtml('<b>&"</b>')).toContain('&lt;b&gt;');
        expect(window.escapeHtml('')).toBe('');
    });
});

describe('collectChildrenAges', () => {
    beforeEach(() => {
        document.querySelectorAll('input').forEach((el) => el.remove());
    });

    it('collects valid child ages from the single-room inputs', () => {
        document.body.insertAdjacentHTML('beforeend', `
            <input id="child_age_r1_c1" value="4">
            <input id="child_age_r1_c2" value="17">
            <input id="child_age_r1_c3" value="">
        `);
        expect(window.collectChildrenAges(1)).toEqual([4, 17]);
    });

    it('drops adult-range and non-numeric values', () => {
        document.body.insertAdjacentHTML('beforeend', `
            <input id="child_age_r1_c1" value="18">
            <input id="child_age_r1_c2" value="abc">
            <input id="child_age_r1_c3" value="7">
        `);
        expect(window.collectChildrenAges(1)).toEqual([7]);
    });
});

describe('formatDisplayPrice (round setting + currency symbol)', () => {
    it('rounds to a whole number WITH the symbol when roundPrices is on', () => {
        window.NovotonTranslations = { currency: '£', currencyCoeff: 0.9994, roundPrices: true };
        // 453 EUR × 0.9994 = 452.7282 → rounded 453, symbol always present
        expect(window.formatDisplayPrice(453)).toBe('453 £');
    });

    it('keeps two decimals WITH the symbol when roundPrices is off', () => {
        window.NovotonTranslations = { currency: '£', currencyCoeff: 0.9994, roundPrices: false };
        expect(window.formatDisplayPrice(453)).toBe('452.73 £');
    });
});

describe('applyRecalculatedPrice price display', () => {
    beforeEach(() => {
        document.querySelectorAll('.price-total, input[name="total_price"]').forEach((el) => el.remove());
        document.body.insertAdjacentHTML('beforeend', `
            <div class="price-total">453 £</div>
            <input type="hidden" name="total_price" value="453">`);
        window.NovotonTranslations = { currency: '£', currencyCoeff: 0.9994, roundPrices: true };
        window.bookingData.numRooms = 1;
        window.bookingData.currentPrice = 453;
    });

    it('uses the SERVER-formatted price (rounding + symbol) when provided', () => {
        window.applyRecalculatedPrice(
            { new_price: 452.9, formatted_price: '453 £' },
            1, false, true,
        );
        expect(document.querySelector('.price-total').innerHTML).toBe('453 £');
    });

    it('falls back to the client formatter — never a bare number', () => {
        window.applyRecalculatedPrice({ new_price: 452.9 }, 1, false, true);
        const shown = document.querySelector('.price-total').textContent;
        expect(shown).toBe('453 £');
        expect(shown).toContain('£');
    });
});

describe('the "was" price after a re-price (shared sidebar hooks)', () => {
    function card(oldHtml, label) {
        document.querySelectorAll('#offer-card').forEach((el) => el.remove());
        document.body.insertAdjacentHTML('beforeend', `<div id="offer-card">
            <div id="travel-price-deal-row" class="${label ? '' : 'travel-is-hidden'}"><span id="travel-price-deal">${label}</span></div>
            <div id="travel-price-old-row" class="${oldHtml ? '' : 'travel-is-hidden'}"><span id="travel-price-old">${oldHtml}</span></div>
            <div class="price-total"></div><input type="hidden" name="total_price" value="0"></div>`);
    }
    const hidden = (id) => document.getElementById(id).classList.contains('travel-is-hidden');

    beforeEach(() => {
        window.NovotonTranslations = { currency: '€', currencyCoeff: 1, roundPrices: true };
        window.bookingData.numRooms = 1;
        window.bookingData.roomsData = [];
    });

    it('shows the quote\'s own offer on a single room', () => {
        card('', '');
        window.applyRecalculatedPrice({
            new_price: 900, formatted_price: '900 €', old_price: 1000,
            formatted_old_price: '1.000 €', discount_label: '-10% Early Booking',
        }, 1, false, true);

        expect(hidden('travel-price-old-row')).toBe(false);
        expect(document.getElementById('travel-price-old').innerHTML).toBe('1.000 €');
        expect(document.getElementById('travel-price-deal').textContent).toBe('-10% Early Booking');
    });

    it('hides a search-time offer the quote no longer has', () => {
        card('1.000 €', '-10% Early Booking');
        window.applyRecalculatedPrice({
            new_price: 950, formatted_price: '950 €', old_price: 0, formatted_old_price: '', discount_label: '',
        }, 1, false, true);

        expect(hidden('travel-price-old-row')).toBe(true);
        expect(hidden('travel-price-deal-row')).toBe(true);
    });

    it('keeps what the page rendered when the quote says nothing about the offer', () => {
        card('1.000 €', 'Book 7 nights, pay for 6');
        window.applyRecalculatedPrice({ new_price: 900, formatted_price: '900 €' }, 1, false, true);

        expect(hidden('travel-price-old-row')).toBe(false);
        expect(document.getElementById('travel-price-deal').textContent).toBe('Book 7 nights, pay for 6');
    });

    it('re-sums the booking figure over every room', () => {
        card('', '');
        window.bookingData.numRooms = 2;
        window.bookingData.currentPrice = 1500;
        window.bookingData.roomsData = [
            { price: 600, old_price: 700, discount_label: 'Book 7 nights, pay for 6' },
            { price: 900, old_price: 0, discount_label: '' },
        ];
        window.applyRecalculatedPrice({
            new_price: 900, old_price: 1000, formatted_old_price: '1.000 €', discount_label: '-10% Early Booking',
        }, 2, true, true);

        // 700 + 1000 was vs 600 + 900 now
        expect(document.getElementById('travel-price-old').innerHTML).toBe('1700 €');
        expect(document.getElementById('travel-price-deal').textContent)
            .toBe('Book 7 nights, pay for 6 · -10% Early Booking');
    });
});

describe('the price re-check asks for the booked offer', () => {
    it('sends the board supplement with the board it belongs to', () => {
        const saved = { ...window.bookingData };
        const fetchSpy = vi.fn(() => new Promise(() => {}));
        vi.stubGlobal('fetch', fetchSpy);
        Object.assign(window.bookingData, {
            hotelId: '476', roomId: 'DBL 2+0 DELUXE NO BALCONY', boardId: 'BB', extBoardId: 'HB',
            packageName: 'ADMIRAL ***** BB/HB [STAY 22.09 - 19.12]', nights: 4, adults: 2,
            numRooms: 1, roomsData: [], currentPrice: 588.5,
        });

        window.triggerPriceRecalculationInline([], 1, true);
        // Admiral's half board: "BB" + "HB", priced apart from "BB" alone
        expect(JSON.parse(fetchSpy.mock.calls[0][1].body)).toMatchObject({ board_id: 'BB', ext_board_id: 'HB' });

        Object.assign(window.bookingData, {
            numRooms: 2,
            roomsData: [
                { room_id: 'DBL', board_id: 'BB', ext_board_id: 'HB', adults: 2 },
                { room_id: 'FAM', board_id: 'AI', adults: 2 },
            ],
        });
        window.triggerPriceRecalculationInline([], 2, true);
        // Room 2's own board, without room 1's supplement
        expect(JSON.parse(fetchSpy.mock.calls[1][1].body)).toMatchObject({ room_id: 'FAM', board_id: 'AI', ext_board_id: '' });

        vi.unstubAllGlobals();
        window.bookingData = saved;
    });
});

describe('a child\'s age after its birth date changes', () => {
    function childRow() {
        document.body.insertAdjacentHTML('beforeend', `
            <div id="nvt-age-row">
                <span class="travel-guest-age-note" id="child_age_display_r1_c1"> (13 ani)</span>
                <input type="hidden" id="child_age_r1_c1" value="13">
                <input type="tel" id="dob_r1_c1" value="">
            </div>
        `);
    }

    let savedBookingData;

    beforeEach(() => {
        // Only this child on the page: one room, the inputs earlier tests left gone
        document.querySelectorAll('[id^="child_age_"], [id^="dob_r"]').forEach((el) => el.remove());
        savedBookingData = window.bookingData;
        window.bookingData = { ...savedBookingData, numRooms: 1, roomsData: [], checkIn: '2026-08-10' };
        vi.useFakeTimers();
        // booking-form-validation.js, which the page loads first
        window.parseDobMasked = (value) => {
            const [day, month, year] = value.split('/').map((part) => parseInt(part, 10));
            return { day, month, year };
        };
        window.calculateAgeAtDate = (birth, at) => {
            let age = at.getFullYear() - birth.getFullYear();
            if (at < new Date(at.getFullYear(), birth.getMonth(), birth.getDate())) age--;
            return age;
        };
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        document.getElementById('nvt-age-row')?.remove();
        window.bookingData = savedBookingData;
    });

    it('goes back to the age searched, and its price, when the date is cleared', () => {
        const fetchSpy = vi.fn(() => new Promise(() => {}));
        vi.stubGlobal('fetch', fetchSpy);
        childRow();
        const dob = document.getElementById('dob_r1_c1');

        // 17 on the 2026-08-10 check-in: the label, the hidden age and the price follow
        dob.value = '01/02/2009';
        window.validateAndCheckAge('r1_c1', 13);
        expect(document.getElementById('child_age_display_r1_c1').textContent).toBe('(17 ani)');
        expect(document.getElementById('child_age_r1_c1').value).toBe('17');
        vi.runAllTimers();
        expect(JSON.parse(fetchSpy.mock.calls[0][1].body).children_ages).toEqual([17]);

        dob.value = '';
        window.validateAndCheckAge('r1_c1', 13);
        expect(document.getElementById('child_age_display_r1_c1').textContent).toBe(' (13 ani)');
        expect(document.getElementById('child_age_r1_c1').value).toBe('13');
        vi.runAllTimers();
        expect(JSON.parse(fetchSpy.mock.calls[1][1].body).children_ages).toEqual([13]);
    });

    it('does not ask for a price again when the age never changed', () => {
        const fetchSpy = vi.fn(() => new Promise(() => {}));
        vi.stubGlobal('fetch', fetchSpy);
        childRow();
        const dob = document.getElementById('dob_r1_c1');

        dob.value = '01/02';
        window.validateAndCheckAge('r1_c1', 13);
        vi.runAllTimers();
        expect(document.getElementById('child_age_display_r1_c1').textContent).toBe(' (13 ani)');
        expect(fetchSpy).not.toHaveBeenCalled();
    });
});

describe('submit validation', () => {
    it('blocks submit and shows an inline message on the empty field (no alert)', () => {
        const form = document.getElementById('novoton-booking-form');
        form.innerHTML = '<div class="travel-guest-field"><input required value=""></div>';
        const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
        const ev = new Event('submit', { cancelable: true });
        form.dispatchEvent(ev);
        expect(ev.defaultPrevented).toBe(true);
        expect(alertSpy).not.toHaveBeenCalled();
        const input = form.querySelector('input');
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(form.querySelector('.travel-guest-field .js-required-msg').textContent).toBe('Completați câmpurile');
        alertSpy.mockRestore();
    });

    it('treats an unchecked required radio group as missing', () => {
        const form = document.getElementById('novoton-booking-form');
        form.innerHTML = '<div class="travel-guest-field"><label><input type="radio" name="g" value="B" required></label>'
            + '<label><input type="radio" name="g" value="F" required></label></div>';
        const ev = new Event('submit', { cancelable: true });
        form.dispatchEvent(ev);
        expect(ev.defaultPrevented).toBe(true);

        // Picking one clears the group's message and red state on the next try.
        form.querySelector('input[value="F"]').checked = true;
        const ok = new Event('submit', { cancelable: true });
        form.dispatchEvent(ok);
        expect(ok.defaultPrevented).toBe(false);
        expect(form.querySelector('.js-required-msg')).toBeNull();
        expect(form.querySelector('[aria-invalid="true"]')).toBeNull();
    });

    it('re-judges a DOB before blocking — a flag left from a cleared value does not block', () => {
        const form = document.getElementById('novoton-booking-form');
        form.innerHTML = '<div class="travel-guest-field"><input class="js-dob-basics" value="" aria-invalid="true">'
            + '<span class="travel-field-error-message js-dob-basics-msg">Format invalid</span></div>';
        // The shared validator clears its own message for an empty optional DOB.
        window.TravelBooking = window.TravelBooking || {};
        const prev = window.TravelBooking.validateDobBasics;
        window.TravelBooking.validateDobBasics = (el) => {
            el.parentElement.querySelector('.js-dob-basics-msg')?.remove();
            el.removeAttribute('aria-invalid');
            return true;
        };
        const ev = new Event('submit', { cancelable: true });
        form.dispatchEvent(ev);
        window.TravelBooking.validateDobBasics = prev;

        expect(ev.defaultPrevented).toBe(false);
    });
});
