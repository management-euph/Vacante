import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioural tests for the feature group bar on Feature Mappings › Hotels,
 * Circuits and Packages (addon-travel-core/js/addons/travel_core/feature-group-bar.js,
 * markup of components/feature_group_bar.tpl and components/feature_select.tpl):
 * as the group or a row's feature changes, before Save, the check beside the
 * group, each row's tag and the lists' order follow; "Not saved yet" shows
 * while the form differs from what was loaded; "Use …" and Undo.
 */

/** The store's groups by name, as FeatureGroupChoice::optgroups() orders them with none chosen */
const GROUPS = [
    { id: 30, name: 'Circuit', sort: 0, features: [[9, 'Transport']] },
    { id: 10, name: 'Hotel', sort: 1, features: [[1, 'Meal plan'], [2, 'Stars']] },
    { id: 20, name: 'Package', sort: 2, features: [[7, 'Nights']] },
    { id: 0, name: '', sort: 3, features: [[5, 'City']] },
];

function optgroups(selected, groupId) {
    const order = GROUPS.filter((group) => group.id === groupId).concat(GROUPS.filter((group) => group.id !== groupId));

    return order.map((group) => {
        const plain = group.id ? group.name : 'Features in no group';
        const chosen = group.id ? `${group.name} (this tab's group)` : plain;
        const options = group.features.map(([id, name]) => `<option value="${id}"${id === selected ? ' selected="selected"' : ''}>${name} #${id}</option>`).join('');

        return `<optgroup label="${group.id === groupId ? chosen : plain}" data-travel-fg-group="${group.id}" data-travel-fg-sort="${group.sort}" data-travel-fg-name="${group.id ? group.name : ''}" data-travel-fg-plain="${plain}" data-travel-fg-chosen="${chosen}">${options}</optgroup>`;
    }).join('');
}

/** A row as the server writes it for the saved group (Hotel), with its tag. */
function row(key, selected, { note = '', warn = false, missing = false } = {}) {
    const names = { 1: ['Hotel', 'is-in'], 2: ['Hotel', 'is-in'] };
    const tag = names[selected] ? `<span class="travel-fg-tag is-in">In Hotel</span>` : '';
    const flag = missing ? `<div class="travel-fm-flag" id="${key}_missing" data-travel-fg-saved-note><span class="travel-fm-bad">Feature #66 no longer exists</span></div>` : '';

    return `
        <div class="travel-fg-field${!missing && selected <= 0 ? ' is-unset' : ''}" id="${key}_field" data-travel-fg-field data-travel-fg-mark-unset${missing ? ' data-travel-fg-missing' : ''}>
            <select name="hotel_features[features][${key}]" id="${key}" data-travel-fg-feature>
                <option value="0">Not mapped</option>${optgroups(selected, 10)}
            </select>
            <div class="travel-fg-meta">
                ${note ? `<span class="travel-fg-meta__note${warn ? ' is-warn' : ''}" id="${key}_note" data-travel-fg-saved-note>${note}</span>` : ''}
                <span class="travel-fg-meta__tag" id="${key}_tag" data-travel-fg-tag>${tag}</span>
            </div>
            ${flag}
        </div>`;
}

/** The Hotels tab saved with Hotel as its group: stars and board chosen, city not yet. */
function page({ missing = false } = {}) {
    document.body.innerHTML = `
        <form name="hotel_features_form" id="form">
            <input type="hidden" name="security_hash" value="abc">
            <div class="travel-fg-bar" id="bar" data-travel-fg-bar
                 data-travel-fg-any="No group chosen: every feature is listed alike, none is marked"
                 data-travel-fg-empty="No feature chosen yet"
                 data-travel-fg-all-in="All [count] chosen features are in [group]"
                 data-travel-fg-one-in="The chosen feature is in [group]"
                 data-travel-fg-out="[count] of [total] chosen features are not in [group]"
                 data-travel-fg-out-one="1 of [total] chosen features is not in [group]"
                 data-travel-fg-one-out="The chosen feature is not in [group]"
                 data-travel-fg-home-all="They are all in [group]."
                 data-travel-fg-home-one="It is in [group]."
                 data-travel-fg-use-text="Use [group]"
                 data-travel-fg-tag-in="In [group]"
                 data-travel-fg-tag-out="In [current], not [group]"
                 data-travel-fg-tag-out-none="In no group, not [group]"
                 data-travel-fg-tag-none="In no group"
                 data-travel-fg-change="Change its group"
                 data-travel-fg-change-title="Change its group in Products › Features"
                 data-travel-fg-change-url="admin.php?dispatch=product_features.update&amp;feature_id=0">
                <div class="travel-fg-bar__row">
                    <label for="group">Feature group for hotels</label>
                    <select id="group" name="hotel_features[group_id]" data-travel-fg-group-select>
                        <option value="0">Any group (nothing marked)</option>
                        <option value="30">Circuit</option>
                        <option value="10" selected="selected">Hotel</option>
                        <option value="20">Package</option>
                        <option value="40">Empty group</option>
                    </select>
                    <div class="travel-fg-check">
                        <span class="travel-fg-check__chip is-in" id="chip" role="status" data-travel-fg-chip>All 2 chosen features are in Hotel</span>
                        <span class="travel-fg-check__home" id="home" data-travel-fg-home hidden>
                            <span id="home_text" data-travel-fg-home-text></span>
                            <button type="button" id="use" data-travel-fg-use="0"></button>
                        </span>
                    </div>
                    <div class="travel-fg-bar__unsaved" id="bar_unsaved" data-travel-fg-unsaved hidden>
                        <span>Not saved yet</span>
                        <button type="button" id="undo" data-travel-fg-undo>Undo</button>
                        <button type="submit">Save</button>
                    </div>
                </div>
            </div>
            ${row('stars', 2, { note: 'Number' })}
            ${row('board', 1)}
            ${row('city', 0, { note: 'Not written until chosen', warn: true })}
            ${missing ? row('room_type', 0, { missing: true }) : ''}
            <div class="buttons-container">
                <span class="travel-fg-unsaved" id="foot_unsaved" data-travel-fg-unsaved hidden>Not saved yet</span>
                <button type="submit">Save</button>
            </div>
        </form>`;
}

const $ = (id) => document.getElementById(id);

function choose(id, value) {
    const select = $(id);
    select.value = String(value);
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

/** A list's groups in order, the chosen one with its label */
function lists(id) {
    return Array.from($(id).getElementsByTagName('optgroup')).map((list) => `${list.getAttribute('data-travel-fg-group')}:${list.label}`);
}

function tag(key) {
    const slot = $(`${key}_tag`);
    const span = slot.querySelector('.travel-fg-tag');

    return span ? { text: span.textContent, state: span.className.replace('travel-fg-tag', '').trim(), link: slot.querySelector('a') } : null;
}

function unsaved() {
    return [!$('bar_unsaved').hidden, !$('foot_unsaved').hidden];
}

function tick() {
    return new Promise((resolve) => setTimeout(resolve, 0));
}

beforeAll(async () => {
    await import('../../addon-travel-core/js/addons/travel_core/feature-group-bar.js');
});

beforeEach(() => {
    page();
});

describe('choosing another group, before Save', () => {
    it('says how many chosen features are not in it, and offers the group they all sit in', () => {
        choose('group', 20);

        expect($('chip').textContent).toBe('2 of 2 chosen features are not in Package');
        expect($('chip').className).toBe('travel-fg-check__chip is-out');
        expect($('home').hidden).toBe(false);
        expect($('home_text').textContent).toBe('They are all in Hotel.');
        expect($('use').textContent).toBe('Use Hotel');
        expect($('use').getAttribute('data-travel-fg-use')).toBe('10');
    });

    it('tags each row outside it, with a link to change its group in a new tab', () => {
        choose('group', 20);

        const stars = tag('stars');
        expect(stars.text).toBe('In Hotel, not Package');
        expect(stars.state).toBe('is-out');
        expect(stars.link.getAttribute('href')).toBe('admin.php?dispatch=product_features.update&feature_id=2');
        expect(stars.link.target).toBe('_blank');
        expect(stars.link.rel).toBe('noopener noreferrer');
        expect(stars.link.title).toBe('Change its group in Products › Features');
        expect(stars.link.textContent).toBe('Change its group \u2197');
        expect(tag('board').link.getAttribute('href')).toBe('admin.php?dispatch=product_features.update&feature_id=1');
        expect(tag('city')).toBeNull();
    });

    it('lists it first in every row, labelled as this tab\'s group, the others back in their place', () => {
        choose('group', 20);

        for (const key of ['stars', 'board', 'city']) {
            expect(lists(key)).toEqual(['20:Package (this tab\'s group)', '30:Circuit', '10:Hotel', '0:Features in no group']);
        }
        expect([$('stars').value, $('board').value, $('city').value]).toEqual(['2', '1', '0']);
    });

    it('shows "Not saved yet" in the bar and beside Save', () => {
        expect(unsaved()).toEqual([false, false]);
        choose('group', 20);
        expect(unsaved()).toEqual([true, true]);
        choose('group', 10);
        expect(unsaved()).toEqual([false, false]);
    });

    it('"Use Hotel" chooses the group they sit in, and keeps the focus on the choice', () => {
        choose('group', 20);
        $('use').click();

        expect($('group').value).toBe('10');
        expect($('chip').textContent).toBe('All 2 chosen features are in Hotel');
        expect($('chip').className).toBe('travel-fg-check__chip is-in');
        expect($('home').hidden).toBe(true);
        expect(tag('stars')).toMatchObject({ text: 'In Hotel', state: 'is-in', link: null });
        expect(lists('stars')[0]).toBe('10:Hotel (this tab\'s group)');
        expect(unsaved()).toEqual([false, false]);
        expect(document.activeElement).toBe($('group'));
    });

    it('a group with no features puts no list first: every chosen feature is outside it', () => {
        choose('group', 40);

        expect($('chip').textContent).toBe('2 of 2 chosen features are not in Empty group');
        expect(lists('stars')).toEqual(['30:Circuit', '10:Hotel', '20:Package', '0:Features in no group']);
    });
});

describe('no group chosen', () => {
    it('marks nothing: each tag just names the feature\'s own group', () => {
        choose('stars', 9);
        choose('city', 5);
        choose('group', 0);

        expect($('chip').textContent).toBe('No group chosen: every feature is listed alike, none is marked');
        expect($('chip').className).toBe('travel-fg-check__chip is-none');
        expect($('home').hidden).toBe(true);
        expect(tag('stars')).toMatchObject({ text: 'In Circuit', state: '', link: null });
        expect(tag('board')).toMatchObject({ text: 'In Hotel', state: '', link: null });
        expect(tag('city')).toMatchObject({ text: 'In no group', state: '', link: null });
        expect(lists('board')).toEqual(['30:Circuit', '10:Hotel', '20:Package', '0:Features in no group']);
    });
});

describe('choosing a row\'s feature, before Save', () => {
    it('counts it in the check and tags it; one in no group is not offered as a group', () => {
        choose('city', 5);

        expect($('chip').textContent).toBe('1 of 3 chosen features is not in Hotel');
        expect($('home').hidden).toBe(true);
        expect(tag('city')).toMatchObject({ text: 'In no group, not Hotel', state: 'is-out' });
        expect(tag('city').link.getAttribute('href')).toBe('admin.php?dispatch=product_features.update&feature_id=5');
        expect(unsaved()).toEqual([true, true]);
    });

    it('a chosen row is no longer outlined, and its note about the saved feature hides', () => {
        expect($('city_field').classList.contains('is-unset')).toBe(true);
        choose('city', 1);

        expect($('city_field').classList.contains('is-unset')).toBe(false);
        expect($('city_note').hidden).toBe(true);
        expect(tag('city')).toMatchObject({ text: 'In Hotel', state: 'is-in' });
        expect($('chip').textContent).toBe('All 3 chosen features are in Hotel');

        choose('city', 0);
        expect($('city_field').classList.contains('is-unset')).toBe(true);
        expect($('city_note').hidden).toBe(false);
        expect(tag('city')).toBeNull();
    });

    it('a row set to "Not mapped" loses its tag and is outlined', () => {
        choose('stars', 0);

        expect(tag('stars')).toBeNull();
        expect($('stars_field').classList.contains('is-unset')).toBe(true);
        expect($('stars_note').hidden).toBe(true);
        expect($('chip').textContent).toBe('The chosen feature is in Hotel');
    });

    it('one chosen feature, outside the group: says so, and offers its group', () => {
        choose('stars', 0);
        choose('group', 30);

        expect($('chip').textContent).toBe('The chosen feature is not in Circuit');
        expect($('home_text').textContent).toBe('It is in Hotel.');
        expect($('use').textContent).toBe('Use Hotel');
    });

    it('none chosen', () => {
        choose('stars', 0);
        choose('board', 0);

        expect($('chip').textContent).toBe('No feature chosen yet');
        expect($('chip').className).toBe('travel-fg-check__chip is-none');
    });
});

describe('Undo', () => {
    it('puts back the group, every row, the check, the tags and the lists, and keeps the focus on the choice', async () => {
        choose('group', 20);
        choose('city', 7);
        choose('stars', 9);
        expect(unsaved()).toEqual([true, true]);

        $('undo').click();
        await tick();

        expect([$('group').value, $('stars').value, $('board').value, $('city').value]).toEqual(['10', '2', '1', '0']);
        expect($('chip').textContent).toBe('All 2 chosen features are in Hotel');
        expect(tag('stars')).toMatchObject({ text: 'In Hotel', state: 'is-in', link: null });
        expect(tag('city')).toBeNull();
        expect($('city_field').classList.contains('is-unset')).toBe(true);
        expect($('stars_note').hidden).toBe(false);
        expect(lists('city')[0]).toBe('10:Hotel (this tab\'s group)');
        expect(unsaved()).toEqual([false, false]);
        expect(document.activeElement).toBe($('group'));
    });
});

describe('a row whose saved feature no longer exists', () => {
    beforeEach(() => {
        page({ missing: true });
    });

    it('keeps its flag until another feature is chosen, and is not outlined as unset', () => {
        expect($('room_type').value).toBe('0');
        choose('group', 20);
        expect($('room_type_missing').hidden).toBe(false);
        expect($('room_type_field').classList.contains('is-unset')).toBe(false);

        choose('room_type', 7);
        expect($('room_type_missing').hidden).toBe(true);
        expect(tag('room_type')).toMatchObject({ text: 'In Package', state: 'is-in' });

        choose('room_type', 0);
        expect($('room_type_missing').hidden).toBe(false);
        expect($('room_type_field').classList.contains('is-unset')).toBe(false);
    });
});

describe('texts', () => {
    it('a group\'s name is shown as text', () => {
        $('group').options[1].text = 'R&D <b>x</b>';
        choose('group', 30);

        expect($('chip').textContent).toBe('2 of 2 chosen features are not in R&D <b>x</b>');
        expect($('chip').querySelector('b')).toBeNull();
        expect(tag('stars').text).toBe('In Hotel, not R&D <b>x</b>');
    });

    it('a form without the bar is left alone', () => {
        document.body.innerHTML = '<form><select id="other" data-travel-fg-feature><option value="0">-</option><option value="1">One</option></select></form>';

        expect(() => choose('other', 1)).not.toThrow();
    });
});
