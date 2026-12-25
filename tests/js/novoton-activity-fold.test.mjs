import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Novoton's "Recent sync activity" (components/activity.tpl) folds as "Cron
 * commands" does, with the same fold (Travel Core's cron-jobs.js,
 * data-travel-cron-fold): folded on load, remembered once unfolded, opened
 * by a link to it. It hides two parts, the filters and the list, and the
 * page renders it unfolded for a list the admin just filtered.
 */

const SCRIPT = '../../addon-travel-core/js/addons/travel_core/cron-jobs.js';
const STORE = 'travelCronCommandsOpen:novoton-activity';

const page = (open) => `
    <a href="#novoton-activity" id="link">Activitate</a>
    <section id="novoton-activity" aria-labelledby="novoton-activity-title" data-travel-cron-fold>
        <h3>
            <button type="button" id="toggle" aria-expanded="${open}" aria-controls="novoton-activity-tools novoton-activity-list" data-travel-cron-fold-toggle>
                <span id="novoton-activity-title">Activitate recentă de sincronizare</span> <span>Rulări: 214 · eșuate: 3</span>
            </button>
        </h3>
        <div id="novoton-activity-tools" data-travel-cron-fold-part${open ? '' : ' hidden'}><a href="?activity=failed#novoton-activity">Eșuate (3)</a></div>
        <div id="novoton-activity-list" data-travel-cron-fold-part${open ? '' : ' hidden'}><table></table></div>
    </section>
    <section id="novoton-crontab" data-travel-cron-commands data-key="">
        <button type="button" id="commands" aria-expanded="false" data-travel-cron-commands-toggle>Comenzi cron</button>
        <div id="novoton-crontab-body" data-travel-cron-commands-body hidden></div>
    </section>
`;

const $ = (sel) => document.querySelector(sel);

/** What the card shows: 'folded', 'unfolded', or a mix, which is wrong. */
function state() {
    const hidden = [$('#novoton-activity-tools').hidden, $('#novoton-activity-list').hidden];
    const says = $('#toggle').getAttribute('aria-expanded');
    if (hidden.every(Boolean) && says === 'false') { return 'folded'; }
    if (!hidden.some(Boolean) && says === 'true') { return 'unfolded'; }
    return `mixed: ${hidden} ${says}`;
}

async function load({ hash = '', open = false } = {}) {
    history.replaceState(null, '', '/admin.php' + hash);
    document.body.innerHTML = page(open);
    vi.resetModules();
    await import(SCRIPT);
}

beforeEach(() => localStorage.clear());

describe('Recent sync activity, folded', () => {
    it('is folded on load; its heading unfolds the filters and the list together, and folds them again', async () => {
        await load();
        expect(state()).toBe('folded');

        $('#toggle').click();
        expect(state()).toBe('unfolded');
        $('#toggle').click();
        expect(state()).toBe('folded');
    });

    it('is remembered by the browser, apart from Cron commands', async () => {
        await load();
        $('#toggle').click();
        expect(localStorage.getItem(STORE)).toBe('1');

        await load();
        expect(state()).toBe('unfolded');
        expect($('#novoton-crontab-body').hidden).toBe(true);

        $('#toggle').click();
        await load();
        expect(state()).toBe('folded');
    });

    it('opens for a filtered list, a link to it and the page opened at it, without remembering', async () => {
        await load({ open: true });
        expect(state()).toBe('unfolded');
        $('#commands').click();
        expect(state()).toBe('unfolded');  // each card on its own

        await load({ hash: '#novoton-activity' });
        expect(state()).toBe('unfolded');

        await load();
        $('#link').click();
        expect(state()).toBe('unfolded');
        expect(localStorage.getItem(STORE)).toBeNull();
    });

    it('after admin AJAX navigation runs the script again, one click still folds once', async () => {
        await load();
        vi.resetModules();
        await import(SCRIPT);

        $('#toggle').click();
        expect(state()).toBe('unfolded');
    });
});
