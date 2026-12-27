import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * A Novoton booking form that opens with its guests filled in: those of the
 * booking being changed (booking_form.php, fn_travel_core_booking_change_guests).
 * On another stay a child may be a year older than the age searched, and the
 * date of birth is what the server prices and books. The first price check
 * must ask for the age the date gives, with the child's card saying so.
 *
 * Both REAL scripts, in the page's order: the shared one reads the dates and
 * writes the card, Novoton's asks for the price.
 */
beforeAll(async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 25, 12));
    document.body.innerHTML = '<form id="novoton-booking-form"></form>';
    await import('../../addon-travel-core/js/addons/travel_core/booking-form-validation.js');
    await import('../../addon-novoton-holidays/js/addons/novoton_holidays/booking-form.js');
});

/** One child's card, as components/booking_guest_room_body.tpl writes it for Novoton. */
function childCard(room, child, searchedAge, dob) {
    const id = `r${room}_c${child}`;

    return `
        <div class="guest-entry guest-entry-child" data-original-age="${searchedAge}" data-age-change="reprice">
            <div class="travel-guest-label travel-guest-label--child">Copil ${child}
                <span class="travel-guest-age-note" id="child_age_display_${id}"> (${searchedAge} ani la check-in)</span>
            </div>
            <div class="travel-guest-field">
                <input type="hidden" name="guests[room${room}_child_${child}][age]" id="child_age_${id}" value="${searchedAge}">
            </div>
            <div class="travel-guest-field travel-guest-field--dob">
                <input type="tel" id="dob_${id}" name="guests[room${room}_child_${child}][dob]" value="${dob}"
                       class="ty-input-text dob-masked-input js-dob-basics" maxlength="10" required>
            </div>
            <div class="travel-child-age-notice js-child-age-notice" id="child_age_notice_${id}" role="status"></div>
            <p class="travel-guest-dob-hint" id="dob_hint_${id}">Vârsta la check-in</p>
        </div>`;
}

/** Opens the page: the guest cards, the sidebar's price and the page's config. */
function open(checkIn, cards, rooms = []) {
    document.getElementById('novoton-booking-form').innerHTML = `
        <input type="hidden" name="check_in" value="${checkIn}">
        <input type="hidden" name="total_price" value="1123">${cards}`;
    document.querySelector('#sidebar')?.remove();
    document.body.insertAdjacentHTML('beforeend', `
        <div id="sidebar"><span class="price-total">1.123 €</span>
            <div id="price-error-message" style="display:none"></div>
            <button type="submit" id="booking-submit-btn">Rezervă</button></div>`);
    window.bookingData = {
        checkIn, hotelId: '476', roomId: 'DBL 2+1 DELUXE', boardId: 'ULTRA ALL INCL', extBoardId: '',
        packageName: 'ADMIRAL ***** ULTRA ALL INCL', nights: 6, adults: 2, currentPrice: 1123,
        numRooms: rooms.length || 1, roomsData: rooms, ajaxRecalculateUrl: '/recalc',
    };
    document.dispatchEvent(new Event('DOMContentLoaded'));
    vi.runAllTimers();
}

const text = (id) => document.getElementById(id).textContent.trim();

describe('a new booking whose guests are filled in', () => {
    let asked;

    beforeEach(() => {
        window.NovotonTranslations = { currency: '€', currencyCoeff: 1, roundPrices: true };
        asked = [];
        vi.stubGlobal('fetch', vi.fn((url, request) => {
            asked.push(JSON.parse(request.body));
            return new Promise(() => {});
        }));
    });

    afterEach(() => vi.unstubAllGlobals());

    it('asks for the price of the age the date of birth gives on the new dates', () => {
        // 7 on the booked stay (7 June), 8 a week later
        open('2027-06-14', childCard(1, 1, 7, '10/06/2019'));

        expect(asked.map((r) => r.children_ages)).toEqual([[8]]);
        expect(document.getElementById('child_age_r1_c1').value).toBe('8');
        expect(text('child_age_display_r1_c1')).toBe('(8 ani la check-in)');
        expect(text('child_age_notice_r1_c1')).toBe('Conform datei nașterii, copilul va avea 8 ani la check-in. Tariful va fi actualizat.');
        expect(document.getElementById('dob_hint_r1_c1').hidden).toBe(true);
    });

    it('leaves the card alone when the date gives the age searched', () => {
        open('2027-06-07', childCard(1, 1, 7, '10/06/2019'));

        expect(asked.map((r) => r.children_ages)).toEqual([[7]]);
        expect(text('child_age_display_r1_c1')).toBe('(7 ani la check-in)');
        expect(text('child_age_notice_r1_c1')).toBe('');
    });

    it('goes by the age searched where no date, or no real one, is filled in', () => {
        open('2027-06-14', childCard(1, 1, 7, '') + childCard(1, 2, 12, '10/06'));

        expect(asked.map((r) => r.children_ages)).toEqual([[7, 12]]);
        expect(document.querySelectorAll('.is-age-changed')).toHaveLength(0);
    });

    it('goes back to the age searched when the guest clears the date', () => {
        open('2027-06-14', childCard(1, 1, 7, '10/06/2019'));
        const dob = document.getElementById('dob_r1_c1');
        dob.value = '';
        dob.dispatchEvent(new Event('focusout', { bubbles: true }));
        window.validateAndCheckAge('r1_c1', 7);
        vi.runAllTimers();

        expect(asked.map((r) => r.children_ages)).toEqual([[8], [7]]);
        expect(text('child_age_display_r1_c1')).toBe('(7 ani la check-in)');
        expect(text('child_age_notice_r1_c1')).toBe('');
    });

    it('asks for no price while a child is 18 or older by check-in', () => {
        open('2027-06-14', childCard(1, 1, 17, '10/06/2009'));

        expect(asked).toEqual([]);
        expect(document.getElementById('dob_r1_c1').getAttribute('aria-invalid')).toBe('true');
        expect(document.querySelector('.js-dob-basics-msg').textContent).toContain('18');
        expect(document.getElementById('price-error-message').style.display).toBe('block');
        expect(document.getElementById('booking-submit-btn').disabled).toBe(true);

        // Another child's date: the room is priced, the page free again
        document.getElementById('dob_r1_c1').value = '20/06/2011';
        window.validateAndCheckAge('r1_c1', 17);
        vi.runAllTimers();
        expect(asked.map((r) => r.children_ages)).toEqual([[15]]);
        expect(document.getElementById('booking-submit-btn').disabled).toBe(false);
    });

    it('prices each room for its own children', () => {
        const rooms = [
            { room_id: 'DBL 2+1 DELUXE', board_id: 'ULTRA ALL INCL', adults: 2, price: 1123 },
            { room_id: 'FAM 2+2', board_id: 'ULTRA ALL INCL', adults: 2, price: 1500 },
        ];
        open('2027-06-14', childCard(1, 1, 7, '10/06/2019') + childCard(2, 1, 4, '01/02/2023'), rooms);
        expect(asked.map((r) => [r.room_num, r.children_ages])).toEqual([[1, [8]], [2, [4]]]);

        // A room with a child who is 18 by then waits; the other one does not
        asked = [];
        open('2027-06-14', childCard(1, 1, 17, '10/06/2009') + childCard(2, 1, 4, '01/02/2023'), rooms);
        expect(asked.map((r) => [r.room_num, r.children_ages])).toEqual([[2, [4]]]);
    });
});
