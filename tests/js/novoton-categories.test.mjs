import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioral tests for Novoton → Categories
 * (addon-novoton-holidays/js/addons/novoton_holidays/categories.js), driven
 * through the markup views/novoton_categories/manage.tpl renders.
 *
 * What must hold: changing the root category or "Country names per
 * language" lists the change, shows the save bar and asks before leaving;
 * Undo puts the saved values back; the pattern follows the chosen root, and
 * a note says the examples and what needs a look are for the saved one;
 * "Choose a root category" moves to the select.
 */

const WORDS = {
    pending: '[n] change not saved|[n] changes not saved',
    clean: 'All changes saved',
    root_change: 'Root category: [from] → [to]',
    root_removed: 'Root category removed: Novoton stops adding hotels as products',
    names_on: 'Country names per language: on',
    names_off: 'Country names per language: off',
    none: 'none',
};

beforeAll(async () => {
    document.body.innerHTML = `
        <div class="travel-dest nvt-cat" id="nvt-cat" data-nvt-cat data-nvt-cat-words='${JSON.stringify(WORDS)}'>
            <a href="#nvt-cat-root" id="choose">Choose a root category</a>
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
const choose = (value) => {
    root().value = value;
    root().dispatchEvent(new Event('change', { bubbles: true }));
};
const leaving = () => {
    const e = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(e);
    return e.defaultPrevented;
};

beforeEach(() => {
    $('#undo').click();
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

describe('the root alert', () => {
    it('"Choose a root category" moves to the select', () => {
        $('#choose').click();

        expect(document.activeElement).toBe(root());
    });
});
