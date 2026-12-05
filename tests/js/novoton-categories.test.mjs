import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioral tests for Novoton → Categories
 * (addon-novoton-holidays/js/addons/novoton_holidays/categories.js), driven
 * through the markup views/novoton_categories/manage.tpl renders.
 *
 * What must hold: changing the root category or "Country names per
 * language" lists the change, shows the save bar and asks before leaving;
 * Undo puts the saved values back; the pattern follows the chosen root; the
 * search opens the country of a resort it finds; the filters show only the
 * countries (and resorts) they name.
 */

const WORDS = {
    pending: '[n] change not saved|[n] changes not saved',
    clean: 'All changes saved',
    showing: 'Showing [shown] of [total]',
    root_change: 'Root category: [from] → [to]',
    root_removed: 'Root category removed: Novoton stops adding hotels as products',
    names_on: 'Country names per language: on',
    names_off: 'Country names per language: off',
    none: 'none',
};

function resort(search, { state = 'remembered', warn = 0, toMove = 0 } = {}) {
    return `<tr data-search="${search}" data-state="${state}" data-warn="${warn}" data-to-move="${toMove}"><td>${search.toUpperCase()}</td></tr>`;
}

function country(i, key, name, rows, { isNew = 0, warn = 0, toMove = 0 } = {}) {
    return `
        <tbody class="nvt-cat-country" data-nvt-cat-country="nvt-cat-r-${i}" data-key="${key}" data-search="${name.toLowerCase()} ${key.toLowerCase()}"
               data-new="${isNew}" data-warn="${warn}" data-to-move="${toMove}">
            <tr><td><button type="button" class="nvt-cat-toggle" aria-expanded="false" aria-controls="nvt-cat-r-${i}" data-nvt-cat-toggle>
                <span class="nvt-cat-toggle__arrow" aria-hidden="true">▶</span><strong>${name}</strong></button></td></tr>
        </tbody>
        <tbody class="nvt-cat-resorts" id="nvt-cat-r-${i}" hidden>${rows}</tbody>`;
}

beforeAll(async () => {
    document.body.innerHTML = `
        <div class="travel-dest nvt-cat" id="nvt-cat" data-nvt-cat data-nvt-cat-words='${JSON.stringify(WORDS)}'>
            <a href="#nvt-cat-root" id="choose">Choose a root category</a>
            <button type="button" data-nvt-cat-show="warn" id="show-warn">Show them</button>
            <form action="admin.php?dispatch=novoton_categories.save" method="post" id="nvt-cat-form" data-nvt-cat-form>
                <select id="nvt-cat-root" name="hotels_category_id" data-nvt-cat-root>
                    <option value="0">— Choose a category —</option>
                    <option value="12">Catalog</option>
                    <option value="500" selected>Catalog / Hotel</option>
                    <option value="401">Circuits</option>
                </select>
                <div data-nvt-cat-noroot hidden>No root category.</div>
                <input type="hidden" name="country_names_per_language" value="N">
                <input type="checkbox" name="country_names_per_language" value="Y" checked data-nvt-cat-names>
                <code><span data-nvt-cat-pattern-root data-placeholder="{root category}">Hotel</span> › {country} › {resort}</code><span data-nvt-cat-pattern-wait hidden>, once you choose one</span>
                <p data-nvt-cat-stale hidden>For the saved root.</p>
            </form>
            <input type="search" id="nvt-cat-search" data-nvt-cat-search>
            <button type="button" data-nvt-cat-filter="all" aria-pressed="true">All</button>
            <button type="button" data-nvt-cat-filter="new" aria-pressed="false">Not created yet</button>
            <button type="button" data-nvt-cat-filter="warn" aria-pressed="false">Needs a look</button>
            <button type="button" data-nvt-cat-filter="to_move" aria-pressed="false">To move</button>
            <span data-nvt-cat-count></span>
            <table data-nvt-cat-table>
                ${country(0, 'BULGARIA', 'Bulgaria', resort('sunny beach', { toMove: 3 }) + resort('kranevo', { state: 'new' }), { isNew: 1, toMove: 3 })}
                ${country(1, 'GREECE', 'Grecia', resort('halkidiki') + resort('thassos', { warn: 1 }), { warn: 1 })}
            </table>
            <div data-nvt-cat-none hidden>No country or resort matches.</div>
            <ul data-nvt-cat-pending-list></ul>
            <div class="travel-dest__pending is-clean" data-nvt-cat-pending></div>
            <div data-nvt-cat-savebar hidden><span data-nvt-cat-pending></span><button type="button" data-nvt-cat-undo id="undo">Undo</button></div>
        </div>`;
    // jsdom cannot navigate: keep a submit on the page.
    document.getElementById('nvt-cat-form').addEventListener('submit', (e) => e.preventDefault());
    await import('../../addon-novoton-holidays/js/addons/novoton_holidays/categories.js');
});

const $ = (sel) => document.querySelector(sel);
const root = () => $('#nvt-cat-root');
const names = () => $('[data-nvt-cat-names]');
const pending = () => Array.from(document.querySelectorAll('[data-nvt-cat-pending-list] li')).map((li) => li.textContent);
const shownCountries = () => Array.from(document.querySelectorAll('[data-nvt-cat-country]')).filter((c) => !c.hidden).map((c) => c.getAttribute('data-key'));
const shownRows = (i) => Array.from(document.querySelectorAll(`#nvt-cat-r-${i} tr[data-search]`)).filter((r) => !r.hidden).map((r) => r.getAttribute('data-search'));
const choose = (value) => {
    root().value = value;
    root().dispatchEvent(new Event('change', { bubbles: true }));
};
const leaving = () => {
    const e = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(e);
    return e.defaultPrevented;
};
const search = (q) => {
    $('#nvt-cat-search').value = q;
    $('#nvt-cat-search').dispatchEvent(new Event('input', { bubbles: true }));
};

beforeEach(() => {
    $('#undo').click();
    search('');
    $('[data-nvt-cat-filter="all"]').click();
    document.querySelectorAll('[data-nvt-cat-toggle][aria-expanded="true"]').forEach((b) => b.click());
});

describe('the settings', () => {
    it('starts saved: no bar, no changes, the saved root in the pattern', () => {
        expect($('[data-nvt-cat-savebar]').hidden).toBe(true);
        expect(pending()).toEqual([]);
        expect($('.travel-dest__pending').textContent).toBe('All changes saved');
        expect($('[data-nvt-cat-pattern-root]').textContent).toBe('Hotel');
        expect(leaving()).toBe(false);
    });

    it('lists a new root, shows the save bar and asks before leaving', () => {
        choose('401');

        expect(pending()).toEqual(['Root category: Hotel → Circuits']);
        expect($('[data-nvt-cat-savebar]').hidden).toBe(false);
        expect($('[data-nvt-cat-savebar] [data-nvt-cat-pending]').textContent).toBe('1 change not saved');
        expect($('[data-nvt-cat-pattern-root]').textContent).toBe('Circuits');
        expect($('[data-nvt-cat-stale]').hidden).toBe(false);
        expect(leaving()).toBe(true);
    });

    it('warns when no root is chosen: no hotel is added', () => {
        choose('0');

        expect(pending()).toEqual(['Root category removed: Novoton stops adding hotels as products']);
        expect($('[data-nvt-cat-noroot]').hidden).toBe(false);
        expect($('[data-nvt-cat-pattern-root]').textContent).toBe('{root category}');
        expect($('[data-nvt-cat-pattern-wait]').hidden).toBe(false);
    });

    it('counts both changes, and Undo puts the saved values back', () => {
        choose('12');
        names().checked = false;
        names().dispatchEvent(new Event('change', { bubbles: true }));

        expect(pending()).toEqual(['Root category: Hotel → Catalog', 'Country names per language: off']);
        expect($('.travel-dest__pending').textContent).toBe('2 changes not saved');

        $('#undo').click();
        expect(root().value).toBe('500');
        expect(names().checked).toBe(true);
        expect(pending()).toEqual([]);
        expect($('[data-nvt-cat-savebar]').hidden).toBe(true);
        expect($('[data-nvt-cat-stale]').hidden).toBe(true);
        expect($('[data-nvt-cat-noroot]').hidden).toBe(true);
    });

    it('does not ask before leaving once Save is pressed', () => {
        choose('401');
        $('#nvt-cat-form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

        expect(leaving()).toBe(false);
    });
});

describe('the destinations', () => {
    it('opens a country to show its resorts', () => {
        const toggle = $('[data-nvt-cat-country="nvt-cat-r-0"] [data-nvt-cat-toggle]');
        toggle.click();

        expect(toggle.getAttribute('aria-expanded')).toBe('true');
        expect($('#nvt-cat-r-0').hidden).toBe(false);
        expect(toggle.querySelector('.nvt-cat-toggle__arrow').textContent).toBe('▼');

        toggle.click();
        expect($('#nvt-cat-r-0').hidden).toBe(true);
    });

    it('finds a resort, opens its country, and closes it when the search is cleared', () => {
        search('thass');

        expect(shownCountries()).toEqual(['GREECE']);
        expect(shownRows(1)).toEqual(['thassos']);
        expect($('#nvt-cat-r-1').hidden).toBe(false);
        expect($('[data-nvt-cat-count]').textContent).toBe('Showing 1 of 2');

        search('');
        expect(shownCountries()).toEqual(['BULGARIA', 'GREECE']);
        expect($('#nvt-cat-r-1').hidden).toBe(true);
        expect($('[data-nvt-cat-count]').textContent).toBe('');
    });

    it('finds a country by its name or its Novoton name, with all its resorts', () => {
        search('greece');

        expect(shownCountries()).toEqual(['GREECE']);
        expect(shownRows(1)).toEqual(['halkidiki', 'thassos']);
        expect($('#nvt-cat-r-1').hidden).toBe(true);
    });

    it('says so when nothing matches', () => {
        search('zzz');

        expect(shownCountries()).toEqual([]);
        expect($('[data-nvt-cat-none]').hidden).toBe(false);
    });

    it('filters countries and their resorts', () => {
        $('[data-nvt-cat-filter="warn"]').click();
        expect(shownCountries()).toEqual(['GREECE']);
        expect(shownRows(1)).toEqual(['thassos']);
        expect($('[data-nvt-cat-filter="warn"]').getAttribute('aria-pressed')).toBe('true');

        $('[data-nvt-cat-filter="new"]').click();
        expect(shownCountries()).toEqual(['BULGARIA']);
        expect(shownRows(0)).toEqual(['kranevo']);

        $('[data-nvt-cat-filter="to_move"]').click();
        expect(shownCountries()).toEqual(['BULGARIA']);
        expect(shownRows(0)).toEqual(['sunny beach']);
    });

    it('"Show them" shows the categories that need a look', () => {
        $('#show-warn').click();

        expect(shownCountries()).toEqual(['GREECE']);
        expect($('[data-nvt-cat-filter="warn"]').getAttribute('aria-pressed')).toBe('true');
    });

    it('"Choose a root category" moves to the select', () => {
        $('#choose').click();

        expect(document.activeElement).toBe(root());
    });
});
