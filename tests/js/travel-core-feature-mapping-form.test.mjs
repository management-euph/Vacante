import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioural tests for the forms that choose a CS-Cart feature: Feature
 * Mappings › Hotels, Circuits and Packages, and a hotel value's Edit page
 * (addon-travel-core/js/addons/travel_core/feature-mapping-form.js, markup of
 * components/feature_select.tpl, feature_form_foot.tpl, feature_form_texts.tpl
 * and feature_apply_check.tpl). As a row's feature changes, before Save: the
 * lists say what each feature is used for, the lines under a list describe
 * the feature it holds, "Not saved yet" and Undo show beside Save, and Apply
 * waits.
 */

/** The features by CS-Cart group, as FeatureOptgroups::build() orders them: id, name, style. */
const GROUPS = [
    { label: 'Circuit', in: 'In Circuit', features: [[9, 'Transport', 'S'], [14, 'Group size', 'O']] },
    { label: 'Hotel', in: 'In Hotel', features: [[1, 'Meal plan', 'M'], [2, 'Stars', 'M']] },
    { label: 'R&amp;D &lt;b&gt;x&lt;/b&gt;', in: 'In R&amp;D &lt;b&gt;x&lt;/b&gt;', features: [[12, 'Nights', 'N']] },
    { label: 'Ungrouped features', in: 'In no group', features: [[5, 'City', 'M'], [7, 'Spa', 'odd']] },
];

/**
 * What the page's rows do not say themselves: the text the server writes on
 * the option. Another tab's use closes it; on a hotel value's Edit page the
 * other hotel details' uses, which don't, are written there too (#7).
 */
const USED = {
    9: { text: 'Circuits › Transport', count: 1, blocked: true },
    7: { text: 'Hotel facilities: Spa', count: 1, blocked: false },
};

const STYLES = { S: 'List, one value', N: 'Number list', E: 'Brand', M: 'Checkboxes, several values', O: 'Number', T: 'Text', C: 'Single checkbox (yes/no)', D: 'Date', other: 'Other style' };

const LISTS = (selected, uses) => GROUPS.map((group) => {
    const options = group.features.map(([id, name, type]) => {
        const used = uses[id];
        const state = id === selected ? ' selected="selected"' : (used?.blocked ? ' disabled="disabled"' : '');

        return `<option value="${id}" data-travel-fg-type="${type in STYLES ? type : 'other'}"${used ? ` data-travel-fg-used="${used.text}" data-travel-fg-uses="${used.count}"` : ''}${state}>${name} #${id}</option>`;
    }).join('');

    return `<optgroup label="${group.label}" data-travel-fg-in="${group.in}">${options}</optgroup>`;
}).join('');

/** A row as the server writes it: the saved feature, its style and group, and what is wrong with it. */
function row(key, selected, { name = key, uses = USED, fits = 'S E M', values = null, facility = false, unset = true, gone = false, savedNote = false, also = '' } = {}) {
    const group = GROUPS.find(({ features }) => features.some(([id]) => id === selected));
    const style = group?.features.find(([id]) => id === selected)[2];

    return `
        <div class="travel-fg-field${unset && !gone && selected <= 0 ? ' is-unset' : ''}" id="${key}_field" data-travel-fg-field data-travel-fg-name="${name}" data-travel-fg-fits="${fits}"${values ? ` data-travel-fg-values="${JSON.stringify(values).replaceAll('"', '&quot;')}"` : ''}${facility ? ' data-travel-fg-facility' : ''}${gone ? ' data-travel-fg-gone' : ''}>
            <select name="hotel_features[features][${key}]" id="${key}" aria-label="${name}" data-travel-fg-feature>
                <option value="0">Not mapped</option>${LISTS(selected, uses)}
            </select>
            <div class="travel-fg-meta">
                ${unset ? `<span class="travel-fg-meta__note is-warn" id="${key}_unset" data-travel-fg-unset${selected > 0 ? ' hidden' : ''}>Not written until chosen</span>` : ''}
                <span class="travel-fg-meta__group" id="${key}_group" data-travel-fg-group${group ? '' : ' hidden'}>
                    <span class="travel-fg-meta__note" data-travel-fg-type-name>${group ? STYLES[style] : ''}</span>
                    <span class="travel-fg-tag" data-travel-fg-group-text>${group ? group.in : ''}</span>
                    <a class="travel-fg-edit" href="admin.php?dispatch=product_features.update&amp;feature_id=${selected}" target="_blank" rel="noopener noreferrer">Edit</a>
                </span>
            </div>
            <div class="travel-fg-flags" aria-live="polite">
                <div class="travel-fm-flag" id="${key}_also" data-travel-fg-also${also ? '' : ' hidden'}><span class="travel-fm-bad">${also}</span></div>
                <div class="travel-fm-flag" id="${key}_misfit" data-travel-fg-misfit${group && !fits.split(' ').includes(style) ? '' : ' hidden'}><span class="travel-fm-bad">Cannot hold this detail</span></div>
                ${savedNote ? `<div class="travel-fm-flag" id="${key}_saved_note" data-travel-fg-saved-note>A note about the saved feature</div>` : ''}
                ${gone ? `<div class="travel-fm-flag" id="${key}_gone" data-travel-fg-saved-note>Feature #${selected} no longer exists</div>` : ''}
            </div>
        </div>`;
}

const TEXTS = `
    <span hidden data-travel-fg-texts data-travel-fg-used-by="used by [use]"
          data-travel-fg-also-one="Also used by [use]. Change one of the two."
          data-travel-fg-also-many="Also used by [use]. Each detail needs a feature of its own."
          ${Object.entries(STYLES).map(([style, name]) => `data-travel-fg-type-${style.toLowerCase()}="${name}"`).join(' ')}></span>`;

const FOOT = `
    <div id="foot">
        <span id="unsaved" data-travel-fg-unsaved hidden>Not saved yet <button type="button" id="undo" data-travel-fg-undo>Undo</button></span>
        <button type="submit" id="save">Save</button>
        ${TEXTS}
    </div>`;

/** The "Apply" form of the Circuits and Packages tabs: how many details it writes. */
const APPLY = (count) => `
    <form id="apply_form" data-travel-fg-apply="${count}">
        <div><span id="save_first" data-travel-fg-save-first hidden>Save first</span></div>
        <button type="submit" id="apply"${count > 0 ? '' : ' disabled="disabled"'}>Apply</button>
    </form>`;

/** The tab as saved: stars and board chosen, city not yet, transport linked to a value. */
function page(rows = '', apply = '') {
    document.body.innerHTML = `
        <form id="form">
            <input type="hidden" name="security_hash" value="abc">
            ${row('stars', 2, { savedNote: true })}
            ${row('board', 1)}
            ${row('city', 0)}
            ${rows}
            <select id="flight" name="circuit_features[values][transport][flight]">
                <option value="0">Not linked</option>
                <option value="81" selected="selected">By plane</option>
                <option value="82">By coach</option>
            </select>
            ${FOOT}
        </form>
        ${apply}`;
    loaded();
}

/** The page opens: the script reads it on DOMContentLoaded and on pageshow. */
function loaded() {
    window.dispatchEvent(new Event('pageshow'));
}

const $ = (id) => document.getElementById(id);

function choose(id, value) {
    const select = $(id);
    select.value = String(value);
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

/** What the row's line shows: the style, the group and the feature Edit opens, or null while it is hidden. */
function line(key) {
    const group = $(`${key}_group`);

    return group.hidden ? null : [
        group.querySelector('[data-travel-fg-type-name]').textContent,
        group.querySelector('.travel-fg-tag').textContent,
        group.querySelector('a').getAttribute('href').replace(/^.*\?/, ''),
    ];
}

/** How a feature reads in a row's list. */
function option(key, id) {
    return $(key).querySelector(`option[value="${id}"]`).textContent;
}

/** The red line of a row that another detail shares its feature with, or null. */
function also(key) {
    return $(`${key}_also`).hidden ? null : $(`${key}_also`).textContent;
}

beforeAll(async () => {
    await import('../../addon-travel-core/js/addons/travel_core/feature-mapping-form.js');
});

beforeEach(() => {
    page();
});

describe('choosing a row\'s feature, before Save', () => {
    it('names its style and the group it is in, and Edit opens that feature', () => {
        expect(line('stars')).toEqual(['Checkboxes, several values', 'In Hotel', 'dispatch=product_features.update&feature_id=2']);

        choose('stars', 12);
        expect(line('stars')).toEqual(['Number list', 'In R&D <b>x</b>', 'dispatch=product_features.update&feature_id=12']);
        expect($('stars_group').querySelector('b')).toBeNull();
        choose('stars', 7);
        expect(line('stars')).toEqual(['Other style', 'In no group', 'dispatch=product_features.update&feature_id=7']);

        choose('city', 5);
        expect(line('city')).toEqual(['Checkboxes, several values', 'In no group', 'dispatch=product_features.update&feature_id=5']);
        expect(line('board')).toEqual(['Checkboxes, several values', 'In Hotel', 'dispatch=product_features.update&feature_id=1']);
    });

    it('"Not mapped" has no style, no group and nothing to edit', () => {
        expect(line('city')).toBeNull();

        choose('stars', 0);
        expect(line('stars')).toBeNull();
    });

    it('the note about the saved feature hides while the row holds another choice', () => {
        choose('stars', 5);
        expect($('stars_saved_note').hidden).toBe(true);
        choose('stars', 2);
        expect($('stars_saved_note').hidden).toBe(false);
    });

    it('only an unset row is outlined, where the tab marks them', () => {
        page(row('nights', 12, { unset: false }));
        choose('city', 5);
        choose('stars', 0);
        choose('nights', 0);

        expect($('city_field').classList.contains('is-unset')).toBe(false);
        expect($('city_unset').hidden).toBe(true);
        expect($('stars_field').classList.contains('is-unset')).toBe(true);
        expect($('stars_unset').hidden).toBe(false);
        expect($('nights_field').classList.contains('is-unset')).toBe(false);
    });

    it('says when the feature\'s style cannot hold the detail', () => {
        page(row('available', 0, { fits: 'C' }) + row('nights', 14, { fits: 'O T S N E M' }));
        expect([$('available_misfit').hidden, $('nights_misfit').hidden]).toEqual([true, true]);

        choose('available', 5);
        choose('city', 14);
        choose('nights', 12);
        expect($('available_misfit').hidden).toBe(false);
        expect($('city_misfit').hidden).toBe(false);
        expect($('nights_misfit').hidden).toBe(true);

        choose('city', 0);
        expect($('city_misfit').hidden).toBe(true);
    });
});

describe('a row whose saved feature no longer exists', () => {
    it('keeps its flag until another feature is chosen, and is not outlined as unset', () => {
        page(row('room_type', 66, { gone: true }));
        choose('stars', 5);

        expect($('room_type').value).toBe('0');
        expect(line('room_type')).toBeNull();
        expect($('room_type_gone').hidden).toBe(false);
        expect($('room_type_field').classList.contains('is-unset')).toBe(false);

        choose('room_type', 7);
        expect($('room_type_gone').hidden).toBe(true);
        expect(line('room_type')[2]).toBe('dispatch=product_features.update&feature_id=7');

        choose('room_type', 0);
        expect($('room_type_gone').hidden).toBe(false);
        expect($('room_type_field').classList.contains('is-unset')).toBe(false);
    });
});

describe('what a feature is used for already', () => {
    it('is said in every list, beside its name, from the page as saved', () => {
        expect(option('city', 9)).toBe('Transport #9 · used by Circuits › Transport');
        expect(option('city', 2)).toBe('Stars #2 · used by stars');
        expect(option('city', 1)).toBe('Meal plan #1 · used by board');
        expect(option('city', 7)).toBe('Spa #7 · used by Hotel facilities: Spa');
        expect(option('city', 5)).toBe('City #5');
        expect(option('stars', 2)).toBe('Stars #2');
        expect($('city').querySelector('option[value="9"]').disabled).toBe(true);
        expect($('city').querySelector('option[value="2"]').disabled).toBe(false);
    });

    it('follows the rows as they change', () => {
        choose('stars', 5);
        expect(option('board', 5)).toBe('City #5 · used by stars');
        expect(option('board', 2)).toBe('Stars #2');
        expect(option('stars', 5)).toBe('City #5');

        choose('stars', 0);
        expect(option('board', 5)).toBe('City #5');
    });

    it('two rows on one feature are both told, until one changes', () => {
        choose('city', 2);
        expect(also('city')).toBe('Also used by stars. Change one of the two.');
        expect(also('stars')).toBe('Also used by city. Change one of the two.');
        expect(also('board')).toBeNull();

        choose('stars', 5);
        expect(also('city')).toBeNull();
        expect(also('stars')).toBeNull();
    });

    it('two rows can swap their features', () => {
        choose('stars', 1);
        choose('board', 2);

        expect([also('stars'), also('board')]).toEqual([null, null]);
        expect([$('stars').value, $('board').value]).toEqual(['1', '2']);
    });

    it('what the server wrote on an option counts with the rows', () => {
        choose('stars', 7);
        expect(also('stars')).toBe('Also used by Hotel facilities: Spa. Change one of the two.');

        choose('board', 7);
        expect(also('stars')).toBe('Also used by board, Hotel facilities: Spa. Each detail needs a feature of its own.');
    });

    it('a detail\'s hotel values keep their feature when its row gets another', () => {
        page(row('property_type', 14, { values: { 14: 'property_type (5 values)' } }));
        expect(option('city', 14)).toBe('Group size #14 · used by property_type');

        choose('property_type', 12);
        expect(option('city', 14)).toBe('Group size #14 · used by property_type (5 values)');
        expect(option('city', 12)).toBe('Nights #12 · used by property_type');
        choose('city', 14);
        expect(also('city')).toBe('Also used by property_type (5 values). Change one of the two.');
        expect(also('property_type')).toBeNull();

        choose('property_type', 14);
        expect(also('city')).toBe('Also used by property_type. Change one of the two.');
        expect(also('property_type')).toBe('Also used by city. Change one of the two.');
        expect(option('property_type', 14)).toBe('Group size #14');
    });

    it('names each other row once: the rows that hold the feature, then those with values on it', () => {
        page(row('hotel_facility', 14, { name: 'Hotel facilities', facility: true, values: { 14: 'Hotel facilities (85 values)', 12: 'Hotel facilities: <i>Spa</i>' } })
            + row('beach_access', 12, { name: 'Beach access', facility: true, values: { 12: 'Beach access: Sand' } }));

        expect(option('city', 12)).toBe('Nights #12 · used by Beach access, Hotel facilities: <i>Spa</i>');
        choose('city', 12);
        expect(also('city')).toBe('Also used by Beach access, Hotel facilities: <i>Spa</i>. Each detail needs a feature of its own.');
        expect($('city_also').querySelector('i')).toBeNull();
        expect(also('beach_access')).toBe('Also used by city. Change one of the two.');
        expect(option('beach_access', 14)).toBe('Group size #14');
    });

    it('the facility details may share one', () => {
        page(row('hotel_facility', 5, { name: 'Hotel facilities', facility: true }) + row('room_facility', 5, { name: 'Room facilities', facility: true }));

        expect([also('hotel_facility'), also('room_facility')]).toEqual([null, null]);
        expect(option('city', 5)).toBe('City #5 · used by Hotel facilities, Room facilities');

        choose('city', 5);
        expect(also('city')).toBe('Also used by Hotel facilities, Room facilities. Each detail needs a feature of its own.');
        expect(also('room_facility')).toBe('Also used by city. Change one of the two.');
    });

    it('the feature saved in a row stays chosen though another tab uses it too', () => {
        page(row('transport', 9, { also: 'Also used by Circuits › Transport. Change one of the two.' }));

        expect($('transport').value).toBe('9');
        expect($('transport').querySelector('option[value="9"]').disabled).toBe(false);
        expect(new FormData($('form')).get('hotel_features[features][transport]')).toBe('9');
        expect(also('transport')).toBe('Also used by Circuits › Transport. Change one of the two.');
        expect(option('transport', 9)).toBe('Transport #9');

        choose('transport', 5);
        expect(also('transport')).toBeNull();
        expect(option('transport', 9)).toBe('Transport #9 · used by Circuits › Transport');
    });
});

describe('"Not saved yet"', () => {
    it('shows beside Save while a feature or a value differs from what was loaded', () => {
        expect($('unsaved').hidden).toBe(true);

        choose('stars', 5);
        expect($('unsaved').hidden).toBe(false);
        choose('stars', 2);
        expect($('unsaved').hidden).toBe(true);

        choose('flight', 82);
        expect($('unsaved').hidden).toBe(false);
        choose('flight', 81);
        expect($('unsaved').hidden).toBe(true);
    });

    it('Undo puts every list and line back, and keeps the focus beside Save, where Enter saves nothing', () => {
        choose('stars', 5);
        choose('city', 5);
        choose('flight', 0);
        $('undo').focus();
        $('undo').click();

        expect(['stars', 'board', 'city', 'flight'].map((id) => $(id).value)).toEqual(['2', '1', '0', '81']);
        expect(line('stars')).toEqual(['Checkboxes, several values', 'In Hotel', 'dispatch=product_features.update&feature_id=2']);
        expect(line('city')).toBeNull();
        expect([also('stars'), also('city'), option('board', 5)]).toEqual([null, null, 'City #5']);
        expect($('stars_saved_note').hidden).toBe(false);
        expect($('city_field').classList.contains('is-unset')).toBe(true);
        expect($('unsaved').hidden).toBe(true);
        expect(document.activeElement).toBe($('foot'));
    });

    it('shows for choices the browser restored on Back or reload', () => {
        $('stars').value = '5';
        window.dispatchEvent(new Event('pageshow'));

        expect($('unsaved').hidden).toBe(false);
        expect(line('stars')[1]).toBe('In no group');
        expect(option('board', 5)).toBe('City #5 · used by stars');
    });
});

describe('Apply, which writes the saved choices', () => {
    it('waits while a choice is not saved', () => {
        page('', APPLY(2));
        expect([$('apply').disabled, $('save_first').hidden]).toEqual([false, true]);

        choose('flight', 82);
        expect([$('apply').disabled, $('save_first').hidden]).toEqual([true, false]);

        $('undo').click();
        expect([$('apply').disabled, $('save_first').hidden]).toEqual([false, true]);
    });

    it('stays off while the saved choices write nothing, and says to save the new ones', () => {
        page('', APPLY(0));
        expect([$('apply').disabled, $('save_first').hidden]).toEqual([true, true]);

        choose('city', 5);
        expect([$('apply').disabled, $('save_first').hidden]).toEqual([true, false]);

        choose('city', 0);
        expect([$('apply').disabled, $('save_first').hidden]).toEqual([true, true]);
    });
});

it('a hotel value\'s Edit page: one list, with no "Not saved yet"', () => {
    const uses = { ...USED, 2: { text: 'stars', count: 1, blocked: false } };
    document.body.innerHTML = `<form id="form"><input id="display_name_en" value="Spa">${row('value', 7, { uses: { 9: USED[9], 2: uses[2] }, unset: false })}<button type="submit">Save</button>${TEXTS}</form>`;
    loaded();

    expect(option('value', 2)).toBe('Stars #2 · used by stars');
    choose('value', 2);
    expect(also('value')).toBe('Also used by stars. Change one of the two.');
    expect(line('value')[1]).toBe('In Hotel');

    $('display_name_en').value = 'Wellness';
    expect(() => $('display_name_en').dispatchEvent(new Event('change', { bubbles: true }))).not.toThrow();
});

it('leaves every other form alone', () => {
    document.body.innerHTML = '<form><select id="other"><option value="0">-</option><option value="1">One</option></select></form>';

    expect(() => choose('other', 1)).not.toThrow();
    expect(() => window.dispatchEvent(new Event('pageshow'))).not.toThrow();
});
