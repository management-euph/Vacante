import { beforeAll, beforeEach, describe, expect, it } from 'vitest';

/**
 * Behavioural tests for Feature Mappings › one hotel detail's values
 * (addon-travel-core/js/addons/travel_core/feature-mappings.js, markup of
 * views/travel_feature_mappings/manage.tpl): the selection bar, "every value
 * the filters match", the delete dialog, a row's status menu, and what each
 * action posts to travel_feature_mappings.bulk_update.
 */

let posted = [];

/**
 * A list that grows from what providers send (Hotel facilities) of 40
 * values, 3 on this page: one that is linked, one not linked yet and a
 * disabled one not linked yet. Over every page, 12 can be linked. A fixed
 * list ({ fixed: true }) has no Delete: neither the button nor its dialog.
 */
function page({ total = 40, fixed = false } = {}) {
    const remove = fixed ? '' : '<button type="button" id="delete" data-ca-fm-delete hidden><svg></svg>Delete</button>';
    const dialog = fixed ? '' : `
            <dialog id="dialog" data-ca-fm-dialog data-ca-fm-t-more="+ [count] more">
                <h3 id="title" data-ca-fm-one="Delete 1 value from [type]?" data-ca-fm-many="Delete [count] values from [type]?"></h3>
                <p id="values" data-ca-fm-values></p>
                <ul>
                    <li id="aliases" data-ca-fm-aliases data-ca-fm-one="1 provider value is deleted too: [providers]."
                        data-ca-fm-many="[count] provider values are deleted too: [providers]." data-ca-fm-every="Their provider values are deleted too."></li>
                    <li id="grows" data-ca-fm-one="[type] grows from what providers send: a provider still sending it adds it back."
                        data-ca-fm-many="[type] grows from what providers send: a provider still sending them adds them back."></li>
                </ul>
                <span id="tip" data-ca-fm-one="Disable it instead." data-ca-fm-many="Disable them instead."></span>
                <button type="button" id="cancel" data-ca-fm-cancel>Cancel</button>
                <button type="button" id="instead" data-ca-fm-instead>Disable instead</button>
                <button type="button" id="confirm" data-ca-fm-confirm data-ca-fm-one="Delete 1 value" data-ca-fm-many="Delete [count] values"></button>
            </dialog>`;
    document.body.innerHTML = `
        <form action="admin.php?dispatch=travel_feature_mappings.bulk_update" method="post" class="travel-fm-list"
              data-ca-fm-list data-ca-fm-type="${fixed ? 'Stars / classification' : 'Hotel facilities'}" data-ca-fm-total="${total}" data-ca-fm-linkable="12"
              data-ca-fm-t-none="Select all" data-ca-fm-t-selected="[count] of [total] selected"
              data-ca-fm-t-page="Select all [count] on this page" data-ca-fm-t-page-done="All [count] values on this page are selected."
              data-ca-fm-t-every="Select all [total] values" data-ca-fm-t-every-done="All [total] values are selected."
              data-ca-fm-t-every-clear="Clear selection" data-ca-fm-t-link="Link variants ([count])">
            <input type="hidden" name="security_hash" value="hash">
            <input type="hidden" name="feature_type" value="${fixed ? 'stars' : 'hotel_facility'}">
            <input type="hidden" name="page" value="2">
            <div class="travel-fm-bar" data-ca-fm-bar>
                <label><input type="checkbox" id="all" data-ca-fm-all><span id="label" data-ca-fm-label>Select all</span></label>
                <span id="idle" data-ca-fm-idle>Tick values to activate, disable or delete several at once.</span>
                <div id="actions" data-ca-fm-actions hidden>
                    <button type="button" id="page" data-ca-fm-page hidden></button>
                    <button type="button" id="clear" data-ca-fm-clear>Clear</button>
                    <button type="button" id="activate" data-ca-fm-do="activate">Activate</button>
                    <button type="button" id="disable" data-ca-fm-do="deactivate">Disable</button>
                    <button type="button" id="link" data-ca-fm-do="link" hidden><svg></svg><span data-ca-fm-link-label></span></button>
                    ${remove}
                </div>
            </div>
            <div id="strip" data-ca-fm-strip hidden>
                <span id="strip-text" data-ca-fm-strip-text></span>
                <button type="button" id="strip-button" data-ca-fm-strip-button></button>
            </div>
            <table><tbody>
                <tr id="r5" data-ca-fm-row data-ca-fm-status="A" data-ca-fm-linkable="N" data-ca-fm-name="Pool">
                    <td><input type="checkbox" name="map_ids[]" value="5" data-ca-fm-check></td>
                    <td><div data-ca-fm-provider="Novoton" data-ca-fm-count="2"></div><div data-ca-fm-provider="Sphinx" data-ca-fm-count="1"></div></td>
                    <td><select id="status5" data-ca-fm-status><option value="A" selected>Active</option><option value="D">Disabled</option></select></td>
                </tr>
                <tr id="r7" data-ca-fm-row data-ca-fm-status="A" data-ca-fm-linkable="Y" data-ca-fm-name="Spa">
                    <td><input type="checkbox" name="map_ids[]" value="7" data-ca-fm-check></td>
                    <td><div data-ca-fm-provider="Novoton" data-ca-fm-count="3"></div><div data-ca-fm-provider="Sphinx" data-ca-fm-count="1"></div></td>
                    <td><select id="status7" data-ca-fm-status><option value="A" selected>Active</option><option value="D">Disabled</option></select></td>
                </tr>
                <tr id="r9" data-ca-fm-row data-ca-fm-status="D" data-ca-fm-linkable="Y" data-ca-fm-name="Sauna">
                    <td><input type="checkbox" name="map_ids[]" value="9" data-ca-fm-check></td>
                    <td></td>
                    <td><select id="status9" data-ca-fm-status><option value="A">Active</option><option value="D" selected>Disabled</option></select></td>
                </tr>
            </tbody></table>${dialog}
        </form>`;
    // As the browser does once the page is shown (feature-mappings.js renderAll)
    window.dispatchEvent(new Event('pageshow'));
}

const $ = (id) => document.getElementById(id);

function tick(...ids) {
    ids.forEach((id) => {
        const box = document.querySelector(`#r${id} [data-ca-fm-check]`);
        box.checked = true;
        box.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

function shown(id) {
    return !$(id).hidden;
}

/** The last post: its address and its fields, map_ids[] as a list. */
function lastPost() {
    expect(posted.length).toBeGreaterThan(0);

    return posted[posted.length - 1];
}

beforeAll(async () => {
    HTMLFormElement.prototype.submit = function submit() {
        const fields = {};
        new FormData(this).forEach((value, name) => {
            if (name.endsWith('[]')) {
                (fields[name] = fields[name] || []).push(value);
            } else {
                fields[name] = value;
            }
        });
        posted.push({ action: this.getAttribute('action'), method: this.method, fields });
    };
    await import('../../addon-travel-core/js/addons/travel_core/feature-mappings.js');
});

beforeEach(() => {
    posted = [];
    page();
});

describe('the selection bar', () => {
    it('is a hint until a value is ticked', () => {
        expect(shown('idle')).toBe(true);
        expect(shown('actions')).toBe(false);
        expect($('label').textContent).toBe('Select all');
    });

    it('offers what the ticked values allow', () => {
        tick(5);

        expect(shown('idle')).toBe(false);
        expect(shown('actions')).toBe(true);
        expect($('label').textContent).toBe('1 of 40 selected');
        expect($('all').indeterminate).toBe(true);
        expect($('page').textContent).toBe('Select all 3 on this page');
        expect(shown('page')).toBe(true);
        expect($('activate').disabled).toBe(true);
        expect($('disable').disabled).toBe(false);
        expect(shown('link')).toBe(false);
        expect(shown('delete')).toBe(true);
        expect($('r5').classList.contains('is-selected')).toBe(true);
    });

    it('links only the ticked values with no CS-Cart variant', () => {
        tick(5, 9);
        expect($('activate').disabled).toBe(false);
        expect($('link').textContent).toBe('Link variants (1)');

        tick(7);
        expect($('link').textContent).toBe('Link variants (2)');
    });

    it('offers no Delete on a fixed list', () => {
        page({ fixed: true });
        tick(5, 7);

        expect(shown('actions')).toBe(true);
        expect(document.querySelector('[data-ca-fm-delete]')).toBeNull();
        expect($('disable').disabled).toBe(false);
        expect($('link').textContent).toBe('Link variants (1)');

        $('all').click();
        $('strip-button').click();
        expect($('label').textContent).toBe('40 of 40 selected');
        $('disable').click();

        expect(lastPost().fields).toEqual({ security_hash: 'hash', feature_type: 'stars', page: '2', bulk_action: 'deactivate', select_all: 'Y' });
    });

    it('selects the whole page, then every value the filters match', () => {
        $('all').click();

        expect($('label').textContent).toBe('3 of 40 selected');
        expect($('all').checked).toBe(true);
        expect(shown('page')).toBe(false);
        expect(shown('strip')).toBe(true);
        expect($('strip-text').textContent).toBe('All 3 values on this page are selected.');
        expect($('strip-button').textContent).toBe('Select all 40 values');

        $('strip-button').click();

        expect($('label').textContent).toBe('40 of 40 selected');
        expect($('strip-text').textContent).toBe('All 40 values are selected.');
        expect($('strip-button').textContent).toBe('Clear selection');
        expect($('link').textContent).toBe('Link variants (12)');
        expect(shown('delete')).toBe(true);
        expect($('activate').disabled).toBe(false);

        $('strip-button').click();

        expect(shown('actions')).toBe(false);
        expect(document.querySelectorAll('[data-ca-fm-check]:checked')).toHaveLength(0);
    });

    it('offers no other pages on a list of one page', () => {
        page({ total: 3 });
        $('all').click();

        expect(shown('strip')).toBe(false);
        expect($('label').textContent).toBe('3 of 3 selected');
    });

    it('unticking a value leaves every value', () => {
        $('all').click();
        $('strip-button').click();
        const box = document.querySelector('#r7 [data-ca-fm-check]');
        box.checked = false;
        box.dispatchEvent(new Event('change', { bubbles: true }));

        expect($('label').textContent).toBe('2 of 40 selected');
        expect(shown('strip')).toBe(false);
        expect(shown('page')).toBe(true);
    });

    it('clears the selection', () => {
        tick(5, 7);
        $('clear').click();

        expect(shown('actions')).toBe(false);
        expect(shown('delete')).toBe(false);
        expect($('all').checked).toBe(false);
        expect($('all').indeterminate).toBe(false);
    });
});

describe('what an action posts', () => {
    it('posts the ticked values with the list\'s own fields', () => {
        tick(5, 7);
        $('disable').click();

        expect(lastPost()).toEqual({
            action: 'admin.php?dispatch=travel_feature_mappings.bulk_update',
            method: 'post',
            fields: { security_hash: 'hash', feature_type: 'hotel_facility', page: '2', bulk_action: 'deactivate', 'map_ids[]': ['5', '7'] },
        });
    });

    it('posts select_all for every value the filters match', () => {
        $('all').click();
        $('strip-button').click();
        $('link').click();

        expect(lastPost().fields).toEqual({ security_hash: 'hash', feature_type: 'hotel_facility', page: '2', bulk_action: 'link', select_all: 'Y' });
    });

    it('posts once', () => {
        tick(9);
        $('activate').click();
        $('activate').click();

        expect(posted).toHaveLength(1);
        expect(document.querySelector('[data-ca-fm-list]').getAttribute('aria-busy')).toBe('true');
    });

    it('changes one value from its status menu, whatever else is ticked', () => {
        tick(5, 7);
        $('status9').value = 'A';
        $('status9').dispatchEvent(new Event('change', { bubbles: true }));

        expect(lastPost().fields).toEqual({ security_hash: 'hash', feature_type: 'hotel_facility', page: '2', bulk_action: 'activate', 'map_ids[]': ['9'] });
    });

    it('lets the page be used again when the browser brings it back', () => {
        tick(9);
        $('activate').click();
        $('status5').value = 'D';

        window.dispatchEvent(new Event('pageshow'));

        expect(document.querySelector('[data-ca-fm-list]').hasAttribute('aria-busy')).toBe(false);
        expect($('status5').value).toBe('A');
        $('activate').click();
        expect(posted).toHaveLength(2);
    });
});

describe('the delete dialog', () => {
    it('says what goes with the values', () => {
        tick(5, 7);
        $('delete').click();

        expect($('dialog').hasAttribute('open')).toBe(true);
        expect($('title').textContent).toBe('Delete 2 values from Hotel facilities?');
        expect($('values').textContent).toBe('Pool, Spa');
        expect($('aliases').textContent).toBe('7 provider values are deleted too: Novoton 5 · Sphinx 2.');
        expect($('grows').textContent).toBe('Hotel facilities grows from what providers send: a provider still sending them adds them back.');
        expect($('tip').textContent).toBe('Disable them instead.');
        expect($('confirm').textContent).toBe('Delete 2 values');
    });

    it('speaks of one value as one', () => {
        tick(7);
        $('delete').click();

        expect($('title').textContent).toBe('Delete 1 value from Hotel facilities?');
        expect($('values').textContent).toBe('Spa');
        expect($('aliases').textContent).toBe('4 provider values are deleted too: Novoton 3 · Sphinx 1.');
        expect($('grows').textContent).toBe('Hotel facilities grows from what providers send: a provider still sending it adds it back.');
        expect($('tip').textContent).toBe('Disable it instead.');
        expect($('confirm').textContent).toBe('Delete 1 value');
    });

    it('lists a few names and counts the rest', () => {
        const body = document.querySelector('tbody');
        for (let id = 20; id < 28; id++) {
            body.insertAdjacentHTML('beforeend', `<tr id="r${id}" data-ca-fm-row data-ca-fm-status="A" data-ca-fm-linkable="N" data-ca-fm-name="Value ${id}">
                <td><input type="checkbox" name="map_ids[]" value="${id}" data-ca-fm-check></td></tr>`);
        }
        tick(20, 21, 22, 23, 24, 25, 26, 27);
        $('delete').click();

        expect($('title').textContent).toBe('Delete 8 values from Hotel facilities?');
        expect($('values').textContent).toBe('Value 20, Value 21, Value 22, Value 23, Value 24, Value 25, + 2 more');
        expect(shown('aliases')).toBe(false);
    });

    it('speaks of every value when every value is selected', () => {
        $('all').click();
        $('strip-button').click();
        $('delete').click();

        expect($('title').textContent).toBe('Delete 40 values from Hotel facilities?');
        expect(shown('values')).toBe(false);
        expect($('aliases').textContent).toBe('Their provider values are deleted too.');
        expect($('confirm').textContent).toBe('Delete 40 values');
    });

    it('deletes once confirmed', () => {
        tick(5, 7);
        $('delete').click();
        expect(posted).toHaveLength(0);

        $('confirm').click();

        expect(lastPost().fields).toEqual({ security_hash: 'hash', feature_type: 'hotel_facility', page: '2', bulk_action: 'delete', 'map_ids[]': ['5', '7'] });
    });

    it('disables the ticked values instead', () => {
        tick(5, 7);
        $('delete').click();
        $('instead').click();

        expect(lastPost().fields).toEqual({ security_hash: 'hash', feature_type: 'hotel_facility', page: '2', bulk_action: 'deactivate', 'map_ids[]': ['5', '7'] });
    });

    it('disables instead every value the filters match', () => {
        $('all').click();
        $('strip-button').click();
        $('delete').click();
        $('instead').click();

        expect(lastPost().fields).toEqual({ security_hash: 'hash', feature_type: 'hotel_facility', page: '2', bulk_action: 'deactivate', select_all: 'Y' });
    });

    it('closes on Cancel and on Escape, back to Delete', () => {
        tick(7);
        $('delete').focus();
        $('delete').click();
        $('cancel').focus();
        $('cancel').click();

        expect($('dialog').hasAttribute('open')).toBe(false);
        expect(document.activeElement).toBe($('delete'));
        expect(posted).toHaveLength(0);

        $('delete').click();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));

        expect($('dialog').hasAttribute('open')).toBe(false);
    });
});
