import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Sphinx on the hotel page (addon-sphinx-holidays/js/addons/sphinx_holidays/
 * search-results.js, the real file the storefront loads): the room cards
 * come from the server, a search still running fills them from its polls
 * (travel_core pdp-design-a.js), and at the end travel:live-done says
 * whether any room was shown. None: this shows Sphinx's no-results block
 * with the nearby dates the last poll found, each a link to the hotel page
 * with those dates.
 */
beforeAll(async () => {
    await import('../../addon-sphinx-holidays/js/addons/sphinx_holidays/search-results.js');
});

beforeEach(() => {
    window.history.replaceState(null, '', '/index.php?dispatch=products.view&product_id=112&check_in=2027-07-10&check_out=2027-07-17&adults=2');
});

function page() {
    document.body.innerHTML = `
        <div class="travel-search-results-page sphinx-search-results">
            <div class="travel-search-form-wrapper"></div>
            <div class="travel-pdpa-live" data-travel-live></div>
            <div class="travel-no-results sphinx-no-results" id="sphinx-no-results" hidden
                 data-alt-heading="Încercați date apropiate:" data-alt-from="de la" data-unfinished="Căutarea nu s-a putut finaliza.">
                <p id="sphinx-no-results-text">Nu există disponibilitate.</p>
                <div id="sphinx-alt-dates" class="travel-alt-dates" hidden></div>
            </div>
        </div>`;
    return document.querySelector('[data-travel-live]');
}

function done(live, detail) {
    live.dispatchEvent(new CustomEvent('travel:live-done', { bubbles: true, detail }));
}

const noResults = () => document.getElementById('sphinx-no-results');
const altDates = () => document.getElementById('sphinx-alt-dates');

describe('a live search that ended', () => {
    it('with rooms shown leaves the no-results block hidden', () => {
        done(page(), { shown: true, data: { alternatives: [{ check_in: '2027-07-11', check_out: '2027-07-18', price: 900, currency: 'EUR' }] } });

        expect(noResults().hidden).toBe(true);
        expect(altDates().hidden).toBe(true);
    });

    it('with no room shows the no-results block', () => {
        done(page(), { shown: false, data: { alternatives: [] } });

        expect(noResults().hidden).toBe(false);
        // No nearby dates found: none offered.
        expect(altDates().hidden).toBe(true);
        expect(altDates().children).toHaveLength(0);
    });

    it('with no answer at all still shows the no-results block', () => {
        done(page(), { shown: false });

        expect(noResults().hidden).toBe(false);
        expect(altDates().hidden).toBe(true);
        expect(noResults().textContent).toContain('Căutarea nu s-a putut finaliza.');
    });

    it('says it could not finish, not that there is no room, when Sphinx gave no answer', () => {
        done(page(), { shown: false, data: { status: 'error', done: true, html: '' } });
        expect(noResults().querySelector('p').textContent).toBe('Căutarea nu s-a putut finaliza.');

        done(page(), { shown: false, data: { status: 'completed', done: true, html: '' } });
        expect(noResults().querySelector('p').textContent).toBe('Nu există disponibilitate.');
    });

    it('offers the nearby dates as links to the hotel page with those dates', () => {
        done(page(), { shown: false, data: { alternatives: [
            { check_in: '2027-07-11', check_out: '2027-07-18', price: 912.4, currency: 'EUR' },
            { check_in: '2027-07-12', check_out: '2027-07-19', price: 0, currency: 'EUR' },
            { check_in: '', check_out: '2027-07-19' },
            null,
        ] } });

        expect(altDates().hidden).toBe(false);
        expect(altDates().querySelector('strong').textContent).toBe('Încercați date apropiate:');
        const chips = [...altDates().querySelectorAll('.travel-alt-date-list > a.travel-alt-date-chip')];
        expect(chips.map((a) => a.textContent)).toEqual(['11.07 – 18.07 · de la 912 €', '12.07 – 19.07']);

        const url = new URL(chips[0].href);
        expect(url.pathname).toBe('/index.php');
        expect(url.searchParams.get('dispatch')).toBe('products.view');
        expect(url.searchParams.get('product_id')).toBe('112');
        expect(url.searchParams.get('adults')).toBe('2');
        expect([url.searchParams.get('check_in'), url.searchParams.get('check_out')]).toEqual(['2027-07-11', '2027-07-18']);
    });

    it('writes the dates as text, never as markup', () => {
        done(page(), { shown: false, data: { alternatives: [{ check_in: '2027-07-11', check_out: '<img src=x onerror=alert(1)>', price: 0 }] } });

        expect(altDates().querySelector('img')).toBeNull();
        expect(altDates().querySelector('a').textContent).toContain('<img src=x');
    });

    it('replaces the dates an earlier search found', () => {
        const live = page();
        done(live, { shown: false, data: { alternatives: [{ check_in: '2027-07-11', check_out: '2027-07-18', price: 0 }] } });
        done(live, { shown: false, data: { alternatives: [{ check_in: '2027-08-01', check_out: '2027-08-08', price: 0 }] } });

        expect([...altDates().querySelectorAll('a')].map((a) => a.textContent)).toEqual(['01.08 – 08.08']);
        expect(altDates().querySelectorAll('strong')).toHaveLength(1);
    });

    it('does nothing on a page without the block', () => {
        document.body.innerHTML = '<div data-travel-live></div>';

        expect(() => done(document.querySelector('[data-travel-live]'), { shown: false })).not.toThrow();
    });
});
