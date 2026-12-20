import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/*
 * The activity card's "Delete logs…" (addon-novoton-holidays/js/addons/
 * novoton_holidays/sync-log-clear.js, driving components/activity.tpl).
 *
 * The rule: the dialog shows, for the choice made, the number of rows the
 * delete will take, and the button says the same; the words come from the
 * page (Services\SyncLogClearView worked them out with the delete's own
 * rule), so nothing is counted here. With nothing to delete, nothing is sent.
 */

const words = (n, line, button) => ({ n, line, button });
const CHOICES = {
    older_7: { keep_failed: words(5, 'Rânduri de șters: 5 din 40.', 'Șterge 5 rânduri'), with_failed: words(6, 'Rânduri de șters: 6 din 40.', 'Șterge 6 rânduri') },
    older_14: { keep_failed: words(1, 'Rânduri de șters: 1 din 40.', 'Șterge 1 rând'), with_failed: words(1, 'Rânduri de șters: 1 din 40.', 'Șterge 1 rând') },
    older_30: { keep_failed: words(0, 'Nimic de șters cu aceste opțiuni.', 'Șterge'), with_failed: words(0, 'Nimic de șters cu aceste opțiuni.', 'Șterge') },
    all: { keep_failed: words(25, 'Rânduri de șters: 25 din 40.', 'Șterge 25 de rânduri'), with_failed: words(31, 'Rânduri de șters: 31 din 40.', 'Șterge 31 de rânduri') },
};

/** As Smarty's json_encode|escape:html puts it into the attribute. */
const attr = (value) => JSON.stringify(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;');

const SCRIPT = '../../addon-novoton-holidays/js/addons/novoton_holidays/sync-log-clear.js';

const $ = (sel) => document.querySelector(sel);
const dialog = () => $('#novoton-logs-clear');
const line = () => $('[data-novoton-logs-clear-line]');
const submit = () => $('[data-novoton-logs-clear-submit]');

function choose(name, value) {
    const form = dialog().querySelector('form');
    if (name === 'scope') {
        form.querySelector(`input[name="scope"][value="${value}"]`).checked = true;
        form.querySelector(`input[name="scope"][value="${value}"]`).dispatchEvent(new Event('change', { bubbles: true }));
        return;
    }
    const field = form.elements[name];
    if (field.type === 'checkbox') {
        field.checked = value;
    } else {
        field.value = value;
    }
    field.dispatchEvent(new Event('change', { bubbles: true }));
}

let shown;
let closed;

beforeAll(async () => {
    // jsdom has the element but not its methods; a browser's do this.
    HTMLDialogElement.prototype.showModal = function () { shown++; this.open = true; };
    HTMLDialogElement.prototype.close = function () {
        if (!this.open) { return; }
        closed++;
        this.open = false;
        this.dispatchEvent(new Event('close'));
    };

    document.body.innerHTML = `
        <section class="travel-cron-card novoton-activity">
            <div class="novoton-activity__tools">
                <button type="button" class="btn novoton-activity__clear" aria-haspopup="dialog" aria-controls="novoton-logs-clear" data-novoton-logs-clear-open>Șterge jurnalele…</button>
            </div>
            <dialog id="novoton-logs-clear" class="novoton-logs-clear" aria-labelledby="novoton-logs-clear-title" data-novoton-logs-clear data-choices="${attr(CHOICES)}">
                <form action="admin.php" method="post" class="novoton-logs-clear__form">
                    <input type="hidden" name="dispatch" value="novoton_holidays.delete_logs" />
                    <input type="hidden" name="security_hash" value="abc" />
                    <h2 id="novoton-logs-clear-title">Șterge jurnalele de sincronizare</h2>
                    <fieldset>
                        <legend>Ce se șterge</legend>
                        <label id="older-label"><input type="radio" name="scope" value="older" checked /> Rândurile mai vechi de
                            <select name="days" aria-label="Vechime">
                                <option value="7" selected>7 zile</option><option value="14">14 zile</option><option value="30">30 de zile</option>
                            </select></label>
                        <label><input type="radio" name="scope" value="all" /> Toate, în afară de ultima rulare a fiecărui job</label>
                        <label><input type="checkbox" name="keep_failed" value="Y" checked /> Păstrează rulările eșuate</label>
                    </fieldset>
                    <p data-novoton-logs-clear-line aria-live="polite">Rânduri de șters: 5 din 40.</p>
                    <button type="button" class="btn" data-novoton-logs-clear-cancel>Anulează</button>
                    <button type="submit" class="btn btn-danger" data-novoton-logs-clear-submit>Șterge 5 rânduri</button>
                </form>
            </dialog>
        </section>
    `;

    await import(SCRIPT);
});

beforeEach(() => {
    shown = 0;
    closed = 0;
});

afterEach(() => {
    dialog().close();
});

describe('opening the dialog', () => {
    it('opens it modal, on its own defaults: a week, failed runs kept', () => {
        choose('scope', 'all');
        $('[data-novoton-logs-clear-open]').click();

        expect(shown).toBe(1);
        expect(dialog().open).toBe(true);
        expect(dialog().querySelector('input[value="older"]').checked).toBe(true);
        expect(dialog().querySelector('select[name="days"]').value).toBe('7');
        expect(dialog().querySelector('input[name="keep_failed"]').checked).toBe(true);
        expect(line().textContent).toBe('Rânduri de șters: 5 din 40.');
        expect(submit().textContent).toBe('Șterge 5 rânduri');
        expect(submit().disabled).toBe(false);
    });
});

describe('the count follows the choice', () => {
    beforeEach(() => {
        $('[data-novoton-logs-clear-open]').click();
    });

    it('picking an age picks "older than" and says how many rows that is', () => {
        choose('scope', 'all');
        choose('days', '14');

        expect(dialog().querySelector('input[value="older"]').checked).toBe(true);
        expect(line().textContent).toBe('Rânduri de șters: 1 din 40.');
        expect(submit().textContent).toBe('Șterge 1 rând');
    });

    it('all of them, the failed runs too', () => {
        choose('scope', 'all');
        expect(submit().textContent).toBe('Șterge 25 de rânduri');

        choose('keep_failed', false);
        expect(line().textContent).toBe('Rânduri de șters: 31 din 40.');
        expect(submit().textContent).toBe('Șterge 31 de rânduri');
    });

    it('with nothing to delete it says so and the button is off', () => {
        choose('days', '30');

        expect(line().textContent).toBe('Nimic de șters cu aceste opțiuni.');
        expect(submit().textContent).toBe('Șterge');
        expect(submit().disabled).toBe(true);

        choose('days', '7');
        expect(submit().disabled).toBe(false);
    });

    it('a choice the page does not carry leaves the words as they were', () => {
        const select = dialog().querySelector('select[name="days"]');
        select.insertAdjacentHTML('beforeend', '<option value="90">90 de zile</option>');
        choose('days', '90');

        expect(line().textContent).toBe('Rânduri de șters: 5 din 40.');
        select.querySelector('option[value="90"]').remove();
    });
});

describe('sending', () => {
    beforeEach(() => {
        $('[data-novoton-logs-clear-open]').click();
    });

    const send = () => {
        const event = new Event('submit', { bubbles: true, cancelable: true });
        dialog().querySelector('form').dispatchEvent(event);
        return event;
    };

    it('posts the form as it is when there is something to delete', () => {
        expect(send().defaultPrevented).toBe(false);
    });

    it('sends nothing when there is nothing to delete (Enter included)', () => {
        choose('days', '30');
        expect(send().defaultPrevented).toBe(true);
    });
});

describe('closing', () => {
    beforeEach(() => {
        $('[data-novoton-logs-clear-open]').click();
    });

    it('Cancel closes it and puts focus back on the button that opened it', () => {
        $('[data-novoton-logs-clear-cancel]').click();

        expect(closed).toBe(1);
        expect(dialog().open).toBe(false);
        expect(document.activeElement).toBe($('[data-novoton-logs-clear-open]'));
    });

    it('a click on the dimmed page around it closes it, a click inside does not', () => {
        $('#older-label').click();
        expect(dialog().open).toBe(true);

        dialog().dispatchEvent(new MouseEvent('click', { bubbles: true }));
        expect(dialog().open).toBe(false);
    });
});

describe('after admin AJAX navigation runs the script again', () => {
    it('one click still opens it once', async () => {
        vi.resetModules();
        await import(SCRIPT);

        $('[data-novoton-logs-clear-open]').click();
        expect(shown).toBe(1);
    });
});
