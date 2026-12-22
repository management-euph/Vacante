import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioural tests for the forms on Feature Mappings › Hotels, Circuits and
 * Packages (addon-travel-core/js/addons/travel_core/feature-mapping-form.js,
 * markup of components/feature_select.tpl and components/feature_form_foot.tpl):
 * as a row's feature changes, before Save, the line under its list names the
 * group it is in and Edit opens it; "Not saved yet" and Undo show beside Save
 * while the form differs from what was loaded.
 */

/** The features by CS-Cart group, as FeatureOptgroups::build() orders them */
const GROUPS = [
    { label: 'Circuit', in: 'In Circuit', features: [[9, 'Transport']] },
    { label: 'Hotel', in: 'In Hotel', features: [[1, 'Meal plan'], [2, 'Stars']] },
    { label: 'R&amp;D &lt;b&gt;x&lt;/b&gt;', in: 'In R&amp;D &lt;b&gt;x&lt;/b&gt;', features: [[12, 'Nights']] },
    { label: 'Ungrouped features', in: 'In no group', features: [[5, 'City']] },
];

const LISTS = (selected) => GROUPS.map((group) => {
    const options = group.features.map(([id, name]) => `<option value="${id}"${id === selected ? ' selected="selected"' : ''}>${name} #${id}</option>`).join('');

    return `<optgroup label="${group.label}" data-travel-fg-in="${group.in}">${options}</optgroup>`;
}).join('');

/** A row as the server writes it: the saved feature, the group it is in, its note or its flag. */
function row(key, selected, { note = '', markUnset = true, missing = false } = {}) {
    const group = GROUPS.find(({ features }) => features.some(([id]) => id === selected));

    return `
        <div class="travel-fg-field${markUnset && !missing && selected <= 0 ? ' is-unset' : ''}" id="${key}_field" data-travel-fg-field${markUnset ? ' data-travel-fg-mark-unset' : ''}${missing ? ' data-travel-fg-missing' : ''}>
            <select name="hotel_features[features][${key}]" id="${key}" data-travel-fg-feature>
                <option value="0">Not mapped</option>${LISTS(selected)}
            </select>
            <div class="travel-fg-meta">
                ${note ? `<span class="travel-fg-meta__note" id="${key}_note" data-travel-fg-saved-note>${note}</span>` : ''}
                <span class="travel-fg-meta__group" id="${key}_group" data-travel-fg-group${group ? '' : ' hidden'}>
                    <span class="travel-fg-tag" data-travel-fg-group-text>${group ? group.in : ''}</span>
                    <a class="travel-fg-edit" href="admin.php?dispatch=product_features.update&amp;feature_id=${selected}" target="_blank" rel="noopener noreferrer">Edit</a>
                </span>
            </div>
            ${missing ? `<div class="travel-fm-flag" id="${key}_missing" data-travel-fg-saved-note>Feature #${selected} no longer exists</div>` : ''}
        </div>`;
}

/** The form as saved: stars and board chosen, city not yet, transport linked to a value. */
function page(rows = '') {
    document.body.innerHTML = `
        <form id="form">
            <input type="hidden" name="security_hash" value="abc">
            ${row('stars', 2, { note: 'Number' })}
            ${row('board', 1)}
            ${row('city', 0, { note: 'Not written until chosen' })}
            ${rows}
            <select id="flight" name="circuit_features[values][transport][flight]">
                <option value="0">Not linked</option>
                <option value="81" selected="selected">By plane</option>
                <option value="82">By coach</option>
            </select>
            <div id="foot">
                <span id="unsaved" data-travel-fg-unsaved hidden>Not saved yet <button type="button" id="undo" data-travel-fg-undo>Undo</button></span>
                <button type="submit" id="save">Save</button>
            </div>
        </form>`;
}

const $ = (id) => document.getElementById(id);

function choose(id, value) {
    const select = $(id);
    select.value = String(value);
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

/** What the row's line shows: the group and the feature Edit opens, or null while it is hidden. */
function line(key) {
    const group = $(`${key}_group`);

    return group.hidden ? null : [group.querySelector('.travel-fg-tag').textContent, group.querySelector('a').getAttribute('href').replace(/^.*\?/, '')];
}

beforeAll(async () => {
    await import('../../addon-travel-core/js/addons/travel_core/feature-mapping-form.js');
});

beforeEach(() => {
    page();
});

describe('choosing a row\'s feature, before Save', () => {
    it('names the group it is in, and Edit opens that feature', () => {
        expect(line('stars')).toEqual(['In Hotel', 'dispatch=product_features.update&feature_id=2']);

        choose('stars', 9);
        expect(line('stars')).toEqual(['In Circuit', 'dispatch=product_features.update&feature_id=9']);
        choose('stars', 12);
        expect(line('stars')).toEqual(['In R&D <b>x</b>', 'dispatch=product_features.update&feature_id=12']);
        expect($('stars_group').querySelector('b')).toBeNull();

        choose('city', 5);
        expect(line('city')).toEqual(['In no group', 'dispatch=product_features.update&feature_id=5']);
        expect(line('board')).toEqual(['In Hotel', 'dispatch=product_features.update&feature_id=1']);
    });

    it('"Not mapped" has no group and nothing to edit', () => {
        expect(line('city')).toBeNull();

        choose('stars', 0);
        expect(line('stars')).toBeNull();
    });

    it('the note about the saved feature hides while the row holds another choice', () => {
        choose('stars', 1);
        expect($('stars_note').hidden).toBe(true);
        choose('stars', 2);
        expect($('stars_note').hidden).toBe(false);

        choose('city', 5);
        expect($('city_note').hidden).toBe(true);
        expect($('stars_note').hidden).toBe(false);
    });

    it('only an unset row is outlined, where the tab marks them', () => {
        page(row('nights', 12, { markUnset: false }));
        choose('city', 5);
        choose('stars', 0);
        choose('nights', 0);

        expect($('city_field').classList.contains('is-unset')).toBe(false);
        expect($('stars_field').classList.contains('is-unset')).toBe(true);
        expect($('nights_field').classList.contains('is-unset')).toBe(false);
    });
});

describe('a row whose saved feature no longer exists', () => {
    it('keeps its flag until another feature is chosen, and is not outlined as unset', () => {
        page(row('room_type', 66, { missing: true }));
        choose('stars', 1);

        expect($('room_type').value).toBe('0');
        expect(line('room_type')).toBeNull();
        expect($('room_type_missing').hidden).toBe(false);
        expect($('room_type_field').classList.contains('is-unset')).toBe(false);

        choose('room_type', 5);
        expect($('room_type_missing').hidden).toBe(true);
        expect(line('room_type')).toEqual(['In no group', 'dispatch=product_features.update&feature_id=5']);

        choose('room_type', 0);
        expect($('room_type_missing').hidden).toBe(false);
        expect($('room_type_field').classList.contains('is-unset')).toBe(false);
    });
});

describe('"Not saved yet"', () => {
    it('shows beside Save while a feature or a value differs from what was loaded', () => {
        expect($('unsaved').hidden).toBe(true);

        choose('stars', 9);
        expect($('unsaved').hidden).toBe(false);
        choose('stars', 2);
        expect($('unsaved').hidden).toBe(true);

        choose('flight', 82);
        expect($('unsaved').hidden).toBe(false);
        choose('flight', 81);
        expect($('unsaved').hidden).toBe(true);
    });

    it('Undo puts every list and line back, and keeps the focus beside Save, where Enter saves nothing', () => {
        choose('stars', 9);
        choose('city', 5);
        choose('flight', 0);
        $('undo').focus();
        $('undo').click();

        expect(['stars', 'board', 'city', 'flight'].map((id) => $(id).value)).toEqual(['2', '1', '0', '81']);
        expect(line('stars')).toEqual(['In Hotel', 'dispatch=product_features.update&feature_id=2']);
        expect(line('city')).toBeNull();
        expect($('stars_note').hidden).toBe(false);
        expect($('city_field').classList.contains('is-unset')).toBe(true);
        expect($('unsaved').hidden).toBe(true);
        expect(document.activeElement).toBe($('foot'));
    });

    it('shows for choices the browser restored on Back or reload', () => {
        $('stars').value = '9';
        window.dispatchEvent(new Event('pageshow'));

        expect($('unsaved').hidden).toBe(false);
        expect(line('stars')).toEqual(['In Circuit', 'dispatch=product_features.update&feature_id=9']);
    });
});

it('leaves every other form alone', () => {
    document.body.innerHTML = '<form><select id="other"><option value="0">-</option><option value="1">One</option></select></form>';

    expect(() => choose('other', 1)).not.toThrow();
    expect(() => window.dispatchEvent(new Event('pageshow'))).not.toThrow();
});
