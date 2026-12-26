import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Behavioral tests for the shared booking-form module
 * (addon-travel-core/js/addons/travel_core/booking-form-validation.js):
 * DOB input masking, masked-value parsing, age-at-date math, and the price
 * display update path the AJAX recalculation drives.
 */
beforeAll(async () => {
    window.TravelBooking = window.TravelBooking || {};
    window.TravelTranslations = { currency: 'RON', priceUpdated: 'Pretul a fost actualizat' };
    await import('../../addon-travel-core/js/addons/travel_core/booking-form-validation.js');
});

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('applyDobMask', () => {
    function maskedValueFor(typedDigits) {
        document.body.innerHTML = '<input type="text" id="dob">';
        const input = document.getElementById('dob');
        input.value = typedDigits;
        input.setSelectionRange(typedDigits.length, typedDigits.length);
        window.TravelBooking.applyDobMask(input);
        return input.value;
    }

    it('masks bare digits into DD/MM/YYYY progressively', () => {
        expect(maskedValueFor('2')).toBe('2');
        expect(maskedValueFor('24')).toBe('24/');
        expect(maskedValueFor('2407')).toBe('24/07/');
        expect(maskedValueFor('24071990')).toBe('24/07/1990');
    });

    it('strips non-digits before masking', () => {
        expect(maskedValueFor('24a07x1990')).toBe('24/07/1990');
    });

    it('does not force trailing slashes right after Backspace', () => {
        document.body.innerHTML = '<input type="text" id="dob">';
        const input = document.getElementById('dob');
        // Simulate: value was 24/, user hits Backspace leaving "24"
        window.TravelBooking.handleDobKeydown({ key: 'Backspace' });
        input.value = '24';
        input.setSelectionRange(2, 2);
        window.TravelBooking.applyDobMask(input);
        expect(input.value).toBe('24');
    });
});

describe('parseDobMasked', () => {
    it('parses a complete masked value', () => {
        expect(window.TravelBooking.parseDobMasked('24/07/1990')).toEqual({ day: 24, month: 7, year: 1990 });
    });

    it('rejects incomplete or malformed values', () => {
        expect(window.TravelBooking.parseDobMasked('24/07/199')).toBeNull();
        expect(window.TravelBooking.parseDobMasked('24-07-1990')).toBeNull();
        expect(window.TravelBooking.parseDobMasked('')).toBeNull();
    });
});

describe('calculateAgeAtDate', () => {
    it('computes age at the target date with birthday boundaries', () => {
        expect(window.TravelBooking.calculateAgeAtDate(new Date(2019, 6, 25), new Date(2026, 6, 24))).toBe(6);
        expect(window.TravelBooking.calculateAgeAtDate(new Date(2019, 6, 24), new Date(2026, 6, 24))).toBe(7);
    });
});

describe('a child\'s age from its date of birth (shared guest cards)', () => {
    // As booking_guest_room_body.tpl renders a child: "reprice" (Novoton) or
    // "search" (Sphinx, Eurosite: fixed prices, data-expected-age).
    function card({ room = 1, child = 1, age = 13, mode = 'reprice' } = {}) {
        const modeAttr = mode ? ` data-age-change="${mode}"` : '';
        const guard = mode === 'search' ? ` data-expected-age="${age}"` : '';
        return `
            <div class="guest-entry guest-entry-child" data-original-age="${age}"${modeAttr}>
                <div class="travel-guest-label travel-guest-label--child">Copil ${child}
                    <span class="travel-guest-age-note" id="child_age_display_r${room}_c${child}"> (${age} ani la check-in)</span>
                </div>
                <div class="travel-guest-grid">
                    <div class="travel-guest-field travel-guest-field--dob">
                        <input type="tel" id="dob_r${room}_c${child}" name="guests[room${room}_child_${child}][dob]"
                               class="dob-masked-input js-dob-basics" maxlength="10"${guard}>
                    </div>
                </div>
                ${mode ? `<div class="travel-child-age-notice js-child-age-notice" id="child_age_notice_r${room}_c${child}" role="status"></div>` : ''}
                <p class="travel-guest-dob-hint" id="dob_hint_r${room}_c${child}">Dacă din data nașterii rezultă altă vârstă…</p>
            </div>`;
    }

    // The sidebar's "change selection": the hotel page with the stay.
    function hotelPage(rooms) {
        const q = new URLSearchParams({
            dispatch: 'products.view', product_id: '12', check_in: '2026-07-24', check_out: '2026-07-31',
            adults: '2', children: '1', children_ages: rooms.flatMap((r) => r.childrenAges).join(','),
            rooms: String(rooms.length), rooms_data: JSON.stringify(rooms),
        });
        return 'https://shop.test/index.php?' + q.toString();
    }

    function renderForm(cards, { changeUrl = '' } = {}) {
        document.body.innerHTML = `
            ${changeUrl ? `<a class="travel-bsidebar-change" href="${changeUrl}">Schimbă selecția</a>` : ''}
            <form id="booking-form" action="#">
                <input type="hidden" name="check_in" value="2026-07-24">
                ${cards.join('')}
                <button type="submit">Rezervă</button>
            </form>`;
    }

    function type(id, value) {
        const input = document.getElementById(id);
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        return input;
    }

    function submitPrevented() {
        let prevented = null;
        const listener = (e) => { prevented = e.defaultPrevented; e.preventDefault(); };
        // Registered AFTER the module's listener: sees its preventDefault.
        document.addEventListener('submit', listener);
        document.getElementById('booking-form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        document.removeEventListener('submit', listener);
        return prevented;
    }

    const $ = (sel) => document.querySelector(sel);

    beforeEach(() => {
        Object.assign(window.TravelTranslations, {
            yearOld: 'an',
            yearsOld: 'ani',
            childAgeAtCheckIn: '[age] la check-in',
            childAgeNoticeReprice: 'Conform datei nașterii, copilul va avea [age] la check-in. Tariful va fi actualizat.',
            childAgeNoticeSearch: 'Conform datei nașterii, copilul va avea [age] la check-in, dar oferta a fost calculată pentru [searched].',
            childAgeSearchAgain: 'Caută din nou cu vârsta corectă',
        });
    });

    it('a re-priced card says the new age under the row and then gives it in its label', () => {
        renderForm([card({ age: 13, mode: 'reprice' })]);

        // Born 10/03/2012: 14 on the 2026-07-24 check-in
        type('dob_r1_c1', '10/03/2012');
        expect($('#child_age_display_r1_c1').textContent).toBe(' (14 ani la check-in)');
        expect($('#child_age_notice_r1_c1').textContent)
            .toBe('Conform datei nașterii, copilul va avea 14 ani la check-in. Tariful va fi actualizat.');
        expect($('.guest-entry-child').classList.contains('is-age-changed')).toBe(true);
        expect($('#dob_hint_r1_c1').hidden).toBe(true);
        // The price follows (Novoton re-prices): nothing to hold back
        expect(submitPrevented()).toBe(false);

        // A digit taken away: the card as it was
        type('dob_r1_c1', '10/03/201');
        expect($('#child_age_display_r1_c1').textContent).toBe(' (13 ani la check-in)');
        expect($('#child_age_notice_r1_c1').textContent).toBe('');
        expect($('.guest-entry-child').classList.contains('is-age-changed')).toBe(false);
        expect($('#dob_hint_r1_c1').hidden).toBe(false);
    });

    it('says it when the form opens with the dates filled in, before anybody types', async () => {
        renderForm([card({ child: 1, age: 13, mode: 'search' }), card({ child: 2, age: 13, mode: 'search' }), card({ child: 3, age: 5, mode: 'search' })]);
        document.getElementById('dob_r1_c1').value = '10/03/2012'; // 14 by check-in
        document.getElementById('dob_r1_c2').value = '24/07/2013'; // 13, as searched
        await import('../../addon-travel-core/js/addons/travel_core/booking-form-validation.js?opened-filled-in');

        expect($('#child_age_notice_r1_c1').textContent).toContain('copilul va avea 14 ani la check-in');
        expect($('#child_age_notice_r1_c2').textContent).toBe('');
        expect($('#child_age_notice_r1_c3').textContent).toBe('');
    });

    it('stays white and quiet while the date gives the age searched', () => {
        renderForm([card({ age: 13, mode: 'reprice' })]);

        // Born 24/07/2013: exactly 13 at check-in
        type('dob_r1_c1', '24/07/2013');
        expect($('#child_age_display_r1_c1').textContent).toBe(' (13 ani la check-in)');
        expect($('#child_age_notice_r1_c1').textContent).toBe('');
        expect($('.guest-entry-child').classList.contains('is-age-changed')).toBe(false);
    });

    it('a fixed-price card keeps the offer\'s age, links a new search and holds the form back', () => {
        renderForm([card({ age: 13, mode: 'search' })], {
            changeUrl: hotelPage([{ adults: 2, children: 1, childrenAges: [13] }]),
        });

        const dob = type('dob_r1_c1', '10/03/2012');
        expect($('#child_age_display_r1_c1').textContent).toBe(' (13 ani la check-in)');
        expect($('#child_age_notice_r1_c1').textContent).toBe(
            'Conform datei nașterii, copilul va avea 14 ani la check-in, dar oferta a fost calculată pentru 13 ani. '
            + 'Caută din nou cu vârsta corectă'
        );
        expect($('.guest-entry-child').classList.contains('is-age-changed')).toBe(true);
        // The date is right, the offer is not: no red field
        expect(dob.getAttribute('aria-invalid')).toBeNull();

        const url = new URL($('#child_age_notice_r1_c1 a.js-child-age-search-again').href);
        expect(url.searchParams.get('product_id')).toBe('12');
        expect(JSON.parse(url.searchParams.get('rooms_data'))).toEqual([{ adults: 2, children: 1, childrenAges: [14] }]);
        expect(url.searchParams.get('children_ages')).toBe('14');

        expect(submitPrevented()).toBe(true);

        // Corrected: the offer is for this child after all
        type('dob_r1_c1', '24/07/2013');
        expect($('#child_age_notice_r1_c1').textContent).toBe('');
        expect(submitPrevented()).toBe(false);
    });

    it('every child\'s link searches again with every child\'s age', () => {
        renderForm([
            card({ room: 1, child: 1, age: 13, mode: 'search' }),
            card({ room: 2, child: 1, age: 5, mode: 'search' }),
        ], {
            changeUrl: hotelPage([
                { adults: 2, children: 1, childrenAges: [13] },
                { adults: 1, children: 1, childrenAges: [5] },
            ]),
        });

        type('dob_r1_c1', '10/03/2012'); // 14
        type('dob_r2_c1', '01/01/2020'); // 6

        for (const link of document.querySelectorAll('a.js-child-age-search-again')) {
            const url = new URL(link.href);
            expect(JSON.parse(url.searchParams.get('rooms_data'))).toEqual([
                { adults: 2, children: 1, childrenAges: [14] },
                { adults: 1, children: 1, childrenAges: [6] },
            ]);
            expect(url.searchParams.get('children_ages')).toBe('14,6');
        }
        expect(document.querySelectorAll('a.js-child-age-search-again')).toHaveLength(2);
    });

    it('says what to do when there is no page to link to', () => {
        renderForm([card({ age: 13, mode: 'search' })]);

        type('dob_r1_c1', '10/03/2012');
        expect($('#child_age_notice_r1_c1 a')).toBeNull();
        expect($('#child_age_notice_r1_c1 span').textContent).toBe('Caută din nou cu vârsta corectă');
    });

    it('leaves to the other checks a date that is not a child\'s or not a date', () => {
        renderForm([card({ age: 13, mode: 'search' })]);

        // 18 at check-in: validateDobBasics says it is not a child
        type('dob_r1_c1', '01/01/2008');
        expect($('#child_age_notice_r1_c1').textContent).toBe('');
        // 31 February
        type('dob_r1_c1', '31/02/2013');
        expect($('#child_age_notice_r1_c1').textContent).toBe('');
        // In the future
        type('dob_r1_c1', '01/01/2099');
        expect($('#child_age_notice_r1_c1').textContent).toBe('');
        expect($('.guest-entry-child').classList.contains('is-age-changed')).toBe(false);
    });

    it('changes nothing on a card that asks no age of its date', () => {
        renderForm([card({ age: 13, mode: '' })]);

        type('dob_r1_c1', '10/03/2012');
        expect($('#child_age_display_r1_c1').textContent).toBe(' (13 ani la check-in)');
        expect($('.guest-entry-child').classList.contains('is-age-changed')).toBe(false);
        expect(submitPrevented()).toBe(false);
    });

    it('still holds back a guarded date outside a card (validateExpectedAge)', () => {
        document.body.innerHTML = `
            <form id="booking-form" action="#">
                <input type="hidden" name="check_in" value="2026-07-24">
                <div class="travel-guest-field"><input type="text" id="child-dob" data-expected-age="7" maxlength="10"></div>
            </form>`;
        const input = document.getElementById('child-dob');

        input.value = '25/07/2019'; // still 6 on 2026-07-24
        expect(window.TravelBooking.validateExpectedAge(input)).toBe(false);
        expect(submitPrevented()).toBe(true);

        input.value = '24/07/2019'; // exactly 7
        expect(window.TravelBooking.validateExpectedAge(input)).toBe(true);
        expect(submitPrevented()).toBe(false);
    });
});

describe('updatePriceDisplay (the AJAX recalc UI path)', () => {
    it('writes the server-formatted price into every price element', () => {
        document.body.innerHTML = `
            <div class="booking-price-box"><div class="price-total">100.00 RON</div></div>
            <div class="guest-names-section"><h3>Guests</h3></div>
        `;

        window.TravelBooking.updatePriceDisplay(123.45, '123<sup>45</sup> RON', 0);

        expect(document.querySelector('.price-total').innerHTML).toBe('123<sup>45</sup> RON');
        // No difference → no change notification injected
        expect(document.getElementById('price-change-notification')).toBeNull();
    });

    it('falls back to translations currency and shows the change notification', () => {
        document.body.innerHTML = `
            <div class="booking-price-box"><div class="price-total">100.00 RON</div></div>
            <div class="guest-names-section"><h3>Guests</h3></div>
        `;

        window.TravelBooking.updatePriceDisplay(123.4, '', 23.4);

        expect(document.querySelector('.price-total').textContent).toBe('123.40 RON');
        const notif = document.getElementById('price-change-notification');
        expect(notif).not.toBeNull();
        expect(notif.textContent).toContain('+23.40');
    });
});

describe('basic DOB validation (shared guest cards / js-dob-basics)', () => {
    function makeInput(dobValue, { child = true, checkIn = '2026-08-17' } = {}) {
        const name = child ? 'guests[room1_child_1][dob]' : 'guests[room1_adult_1][dob]';
        document.body.innerHTML = `
            <form>
                <input name="check_in" value="${checkIn}">
                <div class="travel-guest-field">
                    <input class="dob-masked-input js-dob-basics" name="${name}" value="${dobValue}">
                </div>
            </form>`;
        return document.querySelector('.js-dob-basics');
    }
    const msgOf = (input) => input.parentElement.querySelector('.js-dob-basics-msg');

    it('flags an incomplete mask with the ZZ/LL/AAAA format message', () => {
        const input = makeInput('24/07');
        expect(window.TravelBooking.validateDobBasics(input)).toBe(false);
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(msgOf(input).textContent).toContain('Format invalid');
    });

    it('flags an impossible calendar date (31/02) that Date would roll over', () => {
        const input = makeInput('31/02/2020');
        expect(window.TravelBooking.validateDobBasics(input)).toBe(false);
        expect(msgOf(input).textContent).toContain('Format invalid');
    });

    it('flags a birth date in the future', () => {
        // Tomorrow, computed dynamically so the outcome is date-independent;
        // on Dec 31 the year-range rule fires instead — both are failures.
        const t = new Date(Date.now() + 86400000);
        const dd = String(t.getDate()).padStart(2, '0');
        const mm = String(t.getMonth() + 1).padStart(2, '0');
        const input = makeInput(`${dd}/${mm}/${t.getFullYear()}`);
        expect(window.TravelBooking.validateDobBasics(input)).toBe(false);
        expect(input.getAttribute('aria-invalid')).toBe('true');
    });

    it('rejects a child who is 18 or older at check-in (novoton rule)', () => {
        const input = makeInput('24/07/2000', { checkIn: '2026-08-17' });
        expect(window.TravelBooking.validateDobBasics(input)).toBe(false);
        expect(msgOf(input).textContent).toContain('sub 18');
    });

    it('accepts a valid child DOB and clears a previous flag', () => {
        const input = makeInput('24/07');
        window.TravelBooking.validateDobBasics(input);
        expect(input.getAttribute('aria-invalid')).toBe('true');

        input.value = '24/07/2020';
        expect(window.TravelBooking.validateDobBasics(input)).toBe(true);
        expect(input.getAttribute('aria-invalid')).toBeNull();
        expect(msgOf(input)).toBeNull();
    });

    it('does not apply the under-18 rule to adult DOB inputs', () => {
        const input = makeInput('24/07/1990', { child: false });
        expect(window.TravelBooking.validateDobBasics(input)).toBe(true);
        expect(msgOf(input)).toBeNull();
    });

    it('rejects an adult who is under 18 at check-in, naming the age', () => {
        const input = makeInput('18/08/2008', { child: false, checkIn: '2026-08-17' });
        expect(window.TravelBooking.validateDobBasics(input)).toBe(false);
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(msgOf(input).textContent).toContain('17');
        expect(msgOf(input).textContent).toContain('18');
    });

    it('says "1 an", not "1 ani", for an adult row given a one-year-old\'s date', () => {
        const input = makeInput('17/08/2025', { child: false, checkIn: '2026-08-17' });
        expect(window.TravelBooking.validateDobBasics(input)).toBe(false);
        expect(msgOf(input).textContent).toContain('1 an:');
        expect(msgOf(input).textContent).not.toContain('1 ani');
    });

    it('accepts an adult who turns 18 on the check-in day', () => {
        const input = makeInput('17/08/2008', { child: false, checkIn: '2026-08-17' });
        expect(window.TravelBooking.validateDobBasics(input)).toBe(true);
        expect(msgOf(input)).toBeNull();
    });

    it('leaves empty values to the required attribute', () => {
        const input = makeInput('');
        expect(window.TravelBooking.validateDobBasics(input)).toBe(true);
        expect(msgOf(input)).toBeNull();
    });

    it('stays inert on focusout for inputs without the marker class (novoton path)', () => {
        document.body.innerHTML = `
            <form>
                <div class="travel-guest-field">
                    <input class="dob-masked-input" name="guests[room1_child_1][dob]" value="99/99/9999">
                </div>
            </form>`;
        const input = document.querySelector('.dob-masked-input');
        input.dispatchEvent(new Event('focusout', { bubbles: true }));
        expect(input.getAttribute('aria-invalid')).toBeNull();
        expect(document.querySelector('.js-dob-basics-msg')).toBeNull();
    });
});

describe('goBackToSearch (the room-change notice)', () => {
    it('follows the form\'s own way back to the offers, the hotel page', () => {
        document.body.innerHTML = '<div class="travel-form-actions travel-form-actions--cta">'
            + '<a href="index.php?dispatch=products.view&product_id=11&check_in=2027-05-17" class="travel-btn-back">Back</a></div>';
        const back = document.querySelector('a.travel-btn-back');
        const clicked = vi.fn((event) => event.preventDefault());
        back.addEventListener('click', clicked);
        const history = vi.spyOn(window.history, 'back').mockImplementation(() => {});

        window.TravelBooking.goBackToSearch();

        expect(clicked).toHaveBeenCalledTimes(1);
        expect(history).not.toHaveBeenCalled();
        history.mockRestore();
    });

    it('never takes an edited booking\'s way back to the cart for it', () => {
        document.body.innerHTML = '<div class="travel-form-actions travel-form-actions--cta travel-form-actions--edit">'
            + '<a href="index.php?dispatch=checkout.cart" class="travel-btn-back">Back to the booking</a></div>';
        const clicked = vi.fn((event) => event.preventDefault());
        document.querySelector('a.travel-btn-back').addEventListener('click', clicked);
        const history = vi.spyOn(window.history, 'back').mockImplementation(() => {});

        window.TravelBooking.goBackToSearch();

        expect(clicked).not.toHaveBeenCalled();
        expect(history).toHaveBeenCalledTimes(1);
        history.mockRestore();
    });
});
