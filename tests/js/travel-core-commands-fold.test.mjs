import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * "All commands" is folded on load (Travel Core's components/commands_card.tpl,
 * driven by addon-travel-core/js/addons/travel_core/cron-jobs.js, on the
 * Novoton, Sphinx and Eurosite dashboards).
 *
 * The commands are needed once, when the cron is set up, and they made the
 * tallest card on the page. Folded, the card is one line: its heading (a
 * button) with how many commands there are, the CLI / URL switch and Copy
 * all, which still copies the real text without unfolding anything.
 *
 *  - a click on the heading unfolds it, and the browser remembers that;
 *  - a link to the card ("Copy the commands again" in Needs attention), or
 *    the page opened at its #id, unfolds it without remembering;
 *  - with storage off, it starts folded and still unfolds.
 */

const SCRIPT = '../../addon-travel-core/js/addons/travel_core/cron-jobs.js';
const KEY = 'realKEY123';
const STORE = 'travelCronCommandsOpen:novoton-crontab';
const CLI = `# Novoton Holidays: scheduled jobs, in the order they run\n0 1 * * 0  php /var/www/html/app/addons/novoton_holidays/cron.php access_key=${KEY} mode=resort_list`;
const URL_FORM = `# URLs for a cron service: add each one at the time shown\n# 0 1 * * 0\nhttp://shop.example/index.php?dispatch=novoton_cron.run&access_key=${KEY}&mode=resort_list`;
const PLANS = {
    full: { cli: `# the catalogs in one nightly run\n0 1 * * *  php cron.php access_key=${KEY} mode=full`, url: `# 0 1 * * *\nhttp://shop.example/?access_key=${KEY}&cron_mode=full` },
    per: { cli: `# each job on its own line\n0 1 1 * *  php cron.php access_key=${KEY} mode=countries`, url: `# 0 1 1 * *\nhttp://shop.example/?access_key=${KEY}&cron_mode=countries` },
};

/** As Smarty's escape:html puts a text into an attribute. */
const attr = (text) => text.replace(/&/g, '&amp;').replace(/\n/g, '&#10;');

// As commands_card.tpl renders: folded, the switch and Copy all outside the body.
const PAGE = `
    <p>
        <a href="#novoton-crontab" id="link">Copiază din nou comenzile</a>
        <a href="#elsewhere" id="other-link">Altceva</a>
    </p>
    <div id="elsewhere"></div>

    <section id="novoton-crontab" class="travel-cron-card travel-cron-commands" aria-labelledby="novoton-crontab-title"
             data-travel-cron-commands
             data-crontab-cli="${attr(CLI)}" data-crontab-url="${attr(URL_FORM)}"
             data-key="${KEY}" data-txt-copied="Copiat" data-txt-copy-failed="Copierea a eșuat">
        <div class="travel-cron-card__head travel-cron-commands__head">
            <h3 class="travel-cron-commands__heading">
                <button type="button" class="travel-cron-commands__toggle" id="toggle" aria-expanded="false"
                        aria-controls="novoton-crontab-body" data-travel-cron-commands-toggle>
                    <span id="novoton-crontab-title">Toate comenzile</span>
                    <span class="travel-cron-commands__summary">17 comenzi · pentru crontab sau un serviciu cron</span>
                </button>
            </h3>
            <div class="travel-cron-commands__tools">
                <button type="button" data-travel-cron-format="cli" aria-pressed="true" id="cli">CLI (php)</button>
                <button type="button" data-travel-cron-format="url" aria-pressed="false" id="url">URL</button>
                <button type="button" data-travel-cron-copy-all id="copy-all">Copiază tot</button>
            </div>
        </div>
        <div id="novoton-crontab-body" class="travel-cron-commands__body" data-travel-cron-commands-body hidden>
            <p>CLI (php): lipește în crontab-ul serverului…</p>
            <pre data-travel-cron-text id="text">server-rendered masked text</pre>
        </div>
    </section>

    <section id="eurosite-crontab" data-travel-cron-commands data-plan="full"
             data-crontab-full-cli="${attr(PLANS.full.cli)}" data-crontab-full-url="${attr(PLANS.full.url)}"
             data-crontab-per-cli="${attr(PLANS.per.cli)}" data-crontab-per-url="${attr(PLANS.per.url)}"
             data-key="${KEY}" data-txt-copied="Copied" data-txt-copy-failed="Copy failed">
        <h3>
            <button type="button" id="plans-toggle" aria-expanded="false" aria-controls="eurosite-crontab-body" data-travel-cron-commands-toggle>
                <span>All commands</span>
                <span><span data-travel-cron-plan-count="full" id="count-full">3 commands · </span><span data-travel-cron-plan-count="per" id="count-per" hidden>9 commands · </span>for a crontab or a cron service</span>
            </button>
        </h3>
        <button type="button" data-travel-cron-format="cli" aria-pressed="true">CLI (php)</button>
        <button type="button" data-travel-cron-format="url" aria-pressed="false">URL</button>
        <button type="button" data-travel-cron-copy-all id="plans-copy-all">Copy all</button>
        <div id="eurosite-crontab-body" data-travel-cron-commands-body hidden>
            <button type="button" data-travel-cron-plan="full" aria-pressed="true" id="plan-full">Catalogs in one nightly run</button>
            <button type="button" data-travel-cron-plan="per" aria-pressed="false" id="plan-per">Each job on its own line</button>
            <pre data-travel-cron-text id="plans-text">server-rendered masked text</pre>
        </div>
    </section>
`;

const $ = (sel) => document.querySelector(sel);
const flush = () => new Promise((r) => setTimeout(r, 0));
const folded = () => $('#novoton-crontab-body').hidden;

let copied = [];

/** A page load: fresh markup at the given address, then the script, as CS-Cart runs it. */
async function load({ hash = '' } = {}) {
    history.replaceState(null, '', '/admin.php' + hash);
    document.body.innerHTML = PAGE;
    vi.resetModules();
    await import(SCRIPT);
}

beforeEach(() => {
    copied = [];
    localStorage.clear();
    Object.defineProperty(window, 'isSecureContext', { value: true, configurable: true });
    Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: (text) => { copied.push(text); return Promise.resolve(); } },
        configurable: true,
    });
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('All commands, folded', () => {
    it('is folded on load, saying so, with how many commands there are on its one line', async () => {
        await load();

        expect(folded()).toBe(true);
        expect($('#toggle').getAttribute('aria-expanded')).toBe('false');
        expect($('#toggle').textContent).toContain('17 comenzi');
        expect($('#novoton-crontab').getAttribute('aria-labelledby')).toBe('novoton-crontab-title');
    });

    it('copies the real commands while folded, in the form chosen, and stays folded', async () => {
        await load();

        $('#copy-all').click();
        await flush();
        $('#url').click();
        $('#copy-all').click();
        await flush();

        expect(copied).toEqual([CLI, URL_FORM]);
        expect(copied[1]).toContain(`access_key=${KEY}`);
        expect($('#text').textContent).toContain('access_key=••••••••');
        expect(folded()).toBe(true);
    });

    it('unfolds and folds again from its heading, saying which', async () => {
        await load();

        $('#toggle').click();
        expect(folded()).toBe(false);
        expect($('#toggle').getAttribute('aria-expanded')).toBe('true');

        $('#toggle').click();
        expect(folded()).toBe(true);
        expect($('#toggle').getAttribute('aria-expanded')).toBe('false');
    });

    it('is remembered unfolded by the browser, and folded again once folded', async () => {
        await load();
        $('#toggle').click();
        expect(localStorage.getItem(STORE)).toBe('1');

        await load();
        expect(folded()).toBe(false);
        expect($('#toggle').getAttribute('aria-expanded')).toBe('true');
        expect($('#eurosite-crontab-body').hidden).toBe(true);  // each card on its own

        $('#toggle').click();
        expect(localStorage.getItem(STORE)).toBeNull();
        await load();
        expect(folded()).toBe(true);
    });

    it('a link to the card unfolds it, without remembering; a link elsewhere does nothing', async () => {
        await load();

        $('#other-link').click();
        expect(folded()).toBe(true);

        $('#link').click();
        expect(folded()).toBe(false);
        expect($('#toggle').getAttribute('aria-expanded')).toBe('true');
        expect($('#eurosite-crontab-body').hidden).toBe(true);
        expect(localStorage.getItem(STORE)).toBeNull();
    });

    it('the page opened at the card unfolds it, without remembering', async () => {
        await load({ hash: '#novoton-crontab' });

        expect(folded()).toBe(false);
        expect(localStorage.getItem(STORE)).toBeNull();
        expect($('#eurosite-crontab-body').hidden).toBe(true);
    });

    it('with storage off, starts folded and still unfolds', async () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError'); });
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError'); });
        await load();

        expect(folded()).toBe(true);
        expect(() => $('#toggle').click()).not.toThrow();
        expect(folded()).toBe(false);
    });

    it('a card with plans says the count of the plan shown', async () => {
        await load();
        expect($('#count-full').hidden).toBe(false);
        expect($('#count-per').hidden).toBe(true);

        $('#plans-toggle').click();
        $('#plan-per').click();
        expect($('#count-per').hidden).toBe(false);
        expect($('#count-full').hidden).toBe(true);

        $('#plans-copy-all').click();
        await flush();
        expect(copied).toEqual([PLANS.per.cli]);
    });

    it('after admin AJAX navigation, a heading click still toggles once, and a link still unfolds', async () => {
        await load();
        vi.resetModules();
        await import(SCRIPT);  // the same page's script run again

        $('#toggle').click();
        expect(folded()).toBe(false);

        await load();  // a new page's markup
        $('#link').click();
        expect(folded()).toBe(false);
    });
});
