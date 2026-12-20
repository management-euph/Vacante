import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';

/**
 * A job's Run outside its row (addon-travel-core/js/addons/travel_core/cron-jobs.js):
 * a "Needs attention" line's (each provider's manage.tpl), a job's in the
 * stopped cron's list (Travel Core's components/cron_stopped.tpl), a tool's
 * (Novoton's Recompute calendar prices, Sphinx's Queue images for a scope).
 *
 * They used to open the job's log in a new window. Now they carry
 * data-travel-cron-show="row", as the row's own Run: the job runs in its
 * row, and beside the button pressed (and every other one of the job) the
 * row's state shows, with its clock, then how the run ended and "View log".
 * A line then reads as the dashboard prints it, or, when the dashboard has
 * no line for the job any more, says its name and its new state.
 */

const SCRIPT = '../../addon-travel-core/js/addons/travel_core/cron-jobs.js';
const NOW = Date.UTC(2026, 11, 20, 15, 0, 0); // the admin's computer
const SERVER_NOW = 1766242800;               // the server's clock in the page

const RUNNING_PILL = '<span class="travel-cron-pill travel-cron-pill--none"><i class="icon-refresh" aria-hidden="true"></i> Rulează<span class="travel-cron-elapsed" data-travel-cron-elapsed hidden> <span aria-hidden="true">·</span> <span role="timer"></span></span></span>';

const CELLS = {
    late: '<td class="travel-cron-job__state" data-travel-cron-state="late"><span class="travel-cron-pill travel-cron-pill--warn"><i class="icon-time" aria-hidden="true"></i> Întârziat <span aria-hidden="true">·</span> acum 15 zile</span><div class="travel-cron-hint">Terminat 12/05/2026, 12:38</div></td>',
    never: '<td class="travel-cron-job__state" data-travel-cron-state="never"><span class="travel-cron-pill travel-cron-pill--none">Niciodată</span></td>',
    ok: '<td class="travel-cron-job__state" data-travel-cron-state="ok"><span class="travel-cron-pill travel-cron-pill--ok"><i class="icon-ok" aria-hidden="true"></i> La timp <span aria-hidden="true">·</span> chiar acum</span><div class="travel-cron-hint">Terminat 12/20/2026, 17:01</div></td>',
    failed: '<td class="travel-cron-job__state" data-travel-cron-state="failed"><span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-remove" aria-hidden="true"></i> Eșuat <span aria-hidden="true">·</span> chiar acum</span><div class="travel-cron-hint">Terminat 12/20/2026, 17:01</div><div class="travel-cron-hint travel-cron-hint--bad">Novoton did not answer</div></td>',
    running: (started) => `<td class="travel-cron-job__state" data-travel-cron-state="running" data-travel-cron-started="${started}">${RUNNING_PILL}<div class="travel-cron-hint">Pornit 12/20/2026, 16:58</div></td>`,
};

const NAMES = {
    resort_list: 'Lista stațiunilor',
    sync_hotels: 'Sincronizare hoteluri',
    sync_prices: 'Sincronizare prețuri',
    recompute_calendar_prices: 'Recalculare prețuri calendar',
    sync_images: 'Imagini în coadă',
};

function form(job, show, button, extra = '') {
    return `<form action="/admin.php" method="post" target="_blank" class="travel-cron-run-form"${show ? ` data-travel-cron-show="${show}"` : ''}${extra}>
        <input type="hidden" name="dispatch" value="novoton_holidays.run_job">
        <input type="hidden" name="security_hash" value="h4sh">
        <input type="hidden" name="job" value="${job}">
        ${button}
    </form>`;
}

function row(job, cell) {
    return `<tr class="travel-cron-job" data-travel-cron-job="${job}">
        <td><strong>${NAMES[job]}</strong><div class="travel-cron-job__desc">…</div><code class="travel-cron-job__mode">${job}</code></td>
        <td>Duminica 01:00</td>
        ${cell}
        <td class="right travel-cron-table__actions"><div class="travel-cron-job__actions">
            ${form(job, 'row', `<button type="submit" class="btn btn-primary" id="run-${job}">Rulează</button>`)}
            <div class="travel-cron-menu-wrap">
                <button type="button" class="btn travel-cron-menu-toggle" id="more-${job}" aria-haspopup="true" aria-expanded="false" aria-controls="travel-cron-menu-${job}">⋯</button>
                <div class="travel-cron-menu" id="travel-cron-menu-${job}" role="menu" hidden>
                    ${form(job, 'log', `<input type="hidden" name="job_action" value="status"><button type="submit" role="menuitem" class="travel-cron-menu__item" id="status-${job}">Verifică starea</button>`)}
                    ${form(job, 'row', `<input type="hidden" name="job_action" value="force_full"><button type="submit" role="menuitem" class="travel-cron-menu__item" id="full-${job}">Forțează sincronizarea completă</button>`)}
                </div>
            </div>
        </div></td>
    </tr>`;
}

/** A Needs attention line for a job (manage.tpl), with its Run. */
function line(job, words) {
    return `<li class="travel-cron-attention__item" data-travel-cron-for="${job}">
        <span class="travel-cron-attention__text">${words}</span>
        ${form(job, 'row', `<button type="submit" class="btn btn-primary" id="attention-${job}">Rulează ${NAMES[job]}</button>`)}
    </li>`;
}

/** A job of the stopped cron's list (cron_stopped.tpl), with its Run. */
function listed(job, pill) {
    return `<li class="travel-cron-stopped__job" data-travel-cron-for="${job}">
        <span class="travel-cron-stopped__what"><strong>${NAMES[job]}</strong> ${pill}</span>
        ${form(job, 'row', `<button type="submit" class="btn" id="listed-${job}">Rulează</button>`)}
    </li>`;
}

function stopped(jobs) {
    return `<li class="travel-cron-attention__item travel-cron-stopped" id="stopped">
        <span class="travel-cron-attention__text"><strong>Cronul pare oprit</strong> 3 joburi au întârziat.</span>
        <a class="btn btn-primary" href="#novoton-crontab">Verifică comenzile</a>
        <details class="travel-cron-stopped__jobs" open><summary class="travel-fold"><svg class="travel-fold-chevron" aria-hidden="true"></svg><span>Arată joburile (${jobs.length})</span></summary>
            <ul class="travel-cron-stopped__list">${jobs.join('')}</ul>
        </details>
    </li>`;
}

const LATE = 'Lista stațiunilor nu a mai rulat din 12/05/2026, 12:38.';
const NEVER_PILL = '<span class="travel-cron-pill travel-cron-pill--none">Niciodată</span>';
const LATE_PILL = '<span class="travel-cron-pill travel-cron-pill--warn"><i class="icon-time" aria-hidden="true"></i> Întârziat</span> <span class="travel-cron-hint">Terminat 12/20/2026, 17:01</span>';

/** The dashboard: Needs attention, the jobs card, the tools. */
function dashboard({ cells = {}, lines = null, now = SERVER_NOW } = {}) {
    const shown = lines === null
        ? [line('resort_list', LATE), stopped([listed('sync_hotels', NEVER_PILL), listed('sync_prices', NEVER_PILL)])]
        : lines;
    return `
        <section class="travel-cron-card travel-cron-attention"><h3 id="attention-title">Necesită atenție (${shown.length})</h3>
            <ul class="travel-cron-attention__list">
                <li class="travel-cron-attention__item" id="destinations"><span class="travel-cron-attention__text">3 destinații noi în Grecia</span><a class="btn" href="/admin.php?dispatch=novoton_destinations.manage">Revizuiește</a></li>
                ${shown.join('')}
            </ul>
        </section>
        <section id="jobs" class="travel-cron-card travel-cron-card--flush travel-cron-jobs"
                 data-txt-copied="Copiat" data-txt-copy-failed="Copierea a eșuat"
                 data-txt-view-log="Vezi jurnalul" data-txt-log-title="Jurnalul rulării: [job]"
                 data-txt-log-copy="Copiază jurnalul" data-txt-log-close="Închide"
                 data-txt-log-empty="Nimic afișat încă."
                 data-txt-not-started="Rularea nu a pornit. Reîncarcă pagina și încearcă din nou."
                 data-txt-lost="Pagina a pierdut legătura cu rularea. Jobul poate rula în continuare: rândul lui se actualizează singur."
                 data-travel-cron-now="${now}">
            <table><tbody>
                ${row('resort_list', cells.resort_list || CELLS.late)}
                ${row('sync_hotels', cells.sync_hotels || CELLS.never)}
                ${row('sync_prices', cells.sync_prices || CELLS.never)}
                ${row('recompute_calendar_prices', cells.recompute_calendar_prices || CELLS.ok)}
                ${row('sync_images', cells.sync_images || CELLS.ok)}
            </tbody></table>
            <template data-travel-cron-running>${RUNNING_PILL}</template>
            <div class="travel-cron-sr" role="status" aria-live="polite" data-travel-cron-live></div>
        </section>
        <section class="travel-cron-card travel-cron-tools">
            <div class="travel-cron-tools__group" id="maintenance">
                <h4>Întreținere</h4>
                ${form('recompute_calendar_prices', 'row', '<button type="submit" class="btn" id="recompute">Recalculează prețurile din calendar</button>', ' data-travel-cron-confirm="Recalculezi acum prețurile din calendar?"')}
                <p class="travel-cron-hint" id="recompute-hint">Din prețurile salvate.</p>
            </div>
            <form action="/admin.php" method="post" target="_blank" class="travel-cron-run-form travel-cron-form" data-travel-cron-show="row" id="scope">
                <input type="hidden" name="dispatch" value="sphinx_holidays.run_job">
                <input type="hidden" name="security_hash" value="h4sh">
                <input type="hidden" name="job" value="sync_images">
                <select name="scope"><option value="all">Toate</option><option value="country" selected>O țară</option></select>
                <input type="number" name="limit" value="25">
                <div class="travel-cron-form__actions"><button type="submit" class="btn btn-primary" id="scope-run">Rulează</button></div>
            </form>
            <p class="travel-cron-hint" id="scope-hint">Programează-l cu comanda copiată.</p>
            ${form('price_check', 'row', '<button type="submit" class="btn" id="no-row">Verifică prețurile</button>')}
        </section>`;
}

/** The dashboard as the server prints it, read again after a run. */
function page(options = {}) {
    return `<!DOCTYPE html><html><body><div id="main">${dashboard(options)}</div></body></html>`;
}

/** A run's answer whose text arrives when the test says. */
function streamed() {
    let controller;
    const encoder = new TextEncoder();
    const body = new ReadableStream({ start(c) { controller = c; } });
    return {
        response: new Response(body, { headers: { 'Content-Type': 'text/plain; charset=utf-8' } }),
        write: (text) => controller.enqueue(encoder.encode(text)),
        end: () => controller.close(),
        cut: () => controller.error(new TypeError('network error')),
    };
}

/** Let the page's promises (fetch, its stream, the page read again) run. */
async function settle(turns = 8) {
    for (let i = 0; i < turns; i++) {
        await new Promise((resolve) => setImmediate(resolve));
    }
}

const $ = (sel) => document.querySelector(sel);
const cell = (job) => $(`tr[data-travel-cron-job="${job}"] .travel-cron-job__state`);
const lineOf = (job, list = false) => $(`${list ? '.travel-cron-stopped__job' : '.travel-cron-attention__item'}[data-travel-cron-for="${job}"]`);
const status = (place) => place.querySelector('[data-travel-cron-status]');
const live = () => $('[data-travel-cron-live]');
const dialog = () => $('dialog.travel-cron-log');
const words = (el) => el.textContent.replace(/\s+/g, ' ').trim();

let runs;    // what each POST answers, in turn
let pages;   // what each reading of the dashboard answers (the last one stays)
let calls;   // every fetch: [url, init]
let pageHandler;

const posts = () => calls.filter(([, init]) => init.method === 'POST');
const reads = () => calls.filter(([, init]) => (init.method || 'GET') === 'GET');

/** A page of its own: the dashboard, then the script, afresh. */
async function load(options = {}) {
    runs = [];
    pages = [page()];
    calls = [];
    vi.setSystemTime(NOW);
    if (dialog()) { dialog().remove(); }
    document.body.innerHTML = dashboard(options);
    window.fetch = vi.fn((url, init = {}) => {
        calls.push([String(url), init]);
        if ((init.method || 'GET') === 'POST') {
            return Promise.resolve(runs.shift());
        }
        const html = pages.length > 1 ? pages.shift() : pages[0];
        return Promise.resolve(new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }));
    });
    // Stands in for CS-Cart's admin handlers, which listen on the document.
    pageHandler = vi.fn();
    document.addEventListener('click', pageHandler);
    document.addEventListener('submit', pageHandler);
    delete window.__travelCronJobs;
    vi.resetModules();
    await import(SCRIPT);
}

beforeAll(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'], now: NOW });
});

afterAll(() => {
    vi.useRealTimers();
});

afterEach(() => {
    document.removeEventListener('click', pageHandler);
    document.removeEventListener('submit', pageHandler);
    vi.clearAllTimers();
    vi.restoreAllMocks();
});

describe('a Needs attention Run', () => {
    it('runs the job in its row, and the line says it is running, with the row\'s clock', async () => {
        await load();
        const open = vi.spyOn(window, 'open');
        const run = streamed();
        runs.push(run.response);

        $('#attention-resort_list').click();

        expect(open).not.toHaveBeenCalled();
        expect(pageHandler).not.toHaveBeenCalled();
        expect(posts()).toHaveLength(1);
        expect(posts()[0][1].body.get('job')).toBe('resort_list');
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('running');
        expect(live().textContent).toBe('Lista stațiunilor: Rulează');

        const slot = status(lineOf('resort_list'));
        expect(slot.parentNode).toBe(lineOf('resort_list'));
        expect(slot.previousElementSibling.tagName).toBe('FORM', 'beside the line\'s Run');
        expect(slot.hidden).toBe(false);
        expect(slot.querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        expect(slot.querySelector('[role="timer"]').textContent).toBe('0:00');
        expect(slot.querySelector('.travel-cron-log-open').textContent).toBe('Vezi jurnalul');
        // The row says it itself: nothing beside its Run, nor in its ⋯ menu.
        expect($('tr[data-travel-cron-job="resort_list"]').querySelector('[data-travel-cron-status]')).toBeNull();
        expect($('#travel-cron-menu-resort_list').querySelector('[data-travel-cron-status]')).toBeNull();
        expect(document.querySelectorAll('[data-travel-cron-status]')).toHaveLength(1);

        await vi.advanceTimersByTimeAsync(65000);
        expect(slot.querySelector('[role="timer"]').textContent).toBe('1:05');
        expect(cell('resort_list').querySelector('[role="timer"]').textContent).toBe('1:05');

        run.write('NOVOTON HOLIDAYS CRON - RESORT_LIST\n');
        await settle();
        slot.querySelector('.travel-cron-log-open').click();
        expect(dialog().querySelector('.travel-cron-log__title').textContent).toBe('Jurnalul rulării: Lista stațiunilor');
        expect(dialog().querySelector('pre').textContent).toBe('NOVOTON HOLIDAYS CRON - RESORT_LIST\n');
        dialog().querySelector('.travel-cron-log__close').click();

        run.end();
        await settle();
    });

    it('every Run of the job is unavailable meanwhile, and none starts a second run', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);

        $('#attention-resort_list').click();
        expect($('#attention-resort_list').getAttribute('aria-disabled')).toBe('true');
        expect($('#run-resort_list').getAttribute('aria-disabled')).toBe('true');
        expect($('#full-resort_list').getAttribute('aria-disabled')).toBe('true');
        expect($('#status-resort_list').hasAttribute('aria-disabled')).toBe(false); // a report runs nothing
        expect($('#listed-sync_hotels').hasAttribute('aria-disabled')).toBe(false);

        $('#attention-resort_list').click();
        $('#run-resort_list').click();
        expect(posts()).toHaveLength(1);

        run.end();
        await settle();
        expect($('#run-resort_list').hasAttribute('aria-disabled')).toBe(false);
    });

    it('when the job ends, the line reads as the dashboard prints it then, its Run ready, View log beside it', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        const failedLine = line('resort_list', 'Lista stațiunilor a eșuat pe 12/20/2026, 17:01. <span class="travel-cron-hint--bad">Novoton did not answer</span>');
        pages = [page({ cells: { resort_list: CELLS.failed }, lines: [failedLine] })];

        $('#attention-resort_list').click();
        const viewLog = status(lineOf('resort_list')).querySelector('.travel-cron-log-open');
        run.write('ERROR: Novoton did not answer\n');
        run.end();
        await settle();

        const item = lineOf('resort_list');
        expect(words(item.querySelector('.travel-cron-attention__text'))).toBe('Lista stațiunilor a eșuat pe 12/20/2026, 17:01. Novoton did not answer');
        const slot = status(item);
        expect(slot.querySelector('.travel-cron-pill')).toBeNull(); // the line's own words say how it ended
        expect(slot.querySelector('.travel-cron-log-open')).toBe(viewLog);
        expect(item.lastElementChild).toBe(slot);
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('failed');
        expect(live().textContent).toBe('Lista stațiunilor: Eșuat, chiar acum');

        viewLog.click();
        expect(dialog().querySelector('pre').textContent).toBe('ERROR: Novoton did not answer\n');
        dialog().querySelector('.travel-cron-log__close').click();

        // The line's Run is the dashboard's again, and works.
        expect($('#attention-resort_list').hasAttribute('aria-disabled')).toBe(false);
        const again = streamed();
        runs.push(again.response);
        $('#attention-resort_list').click();
        expect(posts()).toHaveLength(2);
        expect(status(lineOf('resort_list')).querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        again.end();
        await settle();
    });

    it('when the dashboard has no line for the job any more, the line says its name and how it ended, without its Run', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { resort_list: CELLS.ok }, lines: [] })];

        $('#attention-resort_list').click();
        run.end();
        await settle();

        const item = lineOf('resort_list');
        expect(words(item.querySelector('.travel-cron-attention__text'))).toBe('Lista stațiunilor');
        expect(item.querySelector('.travel-cron-attention__text strong')).not.toBeNull();
        expect(item.querySelector('form')).toBeNull();
        const slot = status(item);
        expect(words(slot.querySelector('.travel-cron-pill'))).toBe('La timp · chiar acum');
        expect(slot.querySelector('[role="timer"]')).toBeNull();
        expect(slot.querySelector('.travel-cron-log-open')).not.toBeNull();
    });

    it('the other lines are left as they were', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { resort_list: CELLS.ok }, lines: [] })];
        const destinations = $('#destinations').outerHTML;
        const list = $('#stopped').outerHTML;
        const heading = $('#attention-title').textContent;

        $('#attention-resort_list').click();
        run.end();
        await settle();

        expect($('#destinations').outerHTML).toBe(destinations);
        expect($('#stopped').outerHTML).toBe(list);
        expect($('#attention-title').textContent).toBe(heading, 'the count stays until the page is loaded again');
    });

    it('focus on the line\'s Run goes to its View log when the line is printed again', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { resort_list: CELLS.late }, lines: [line('resort_list', LATE)] })];

        $('#attention-resort_list').focus();
        $('#attention-resort_list').click();
        expect(document.activeElement).toBe($('#attention-resort_list'));
        run.end();
        await settle();

        expect(document.activeElement).toBe(status(lineOf('resort_list')).querySelector('.travel-cron-log-open'));
    });

    it('a run that did not start: the line as the dashboard prints it, and why beside it', async () => {
        await load();
        runs.push({ ok: false, type: 'opaqueredirect', status: 0, headers: new Headers() });

        $('#attention-resort_list').click();
        await settle();

        const item = lineOf('resort_list');
        expect(words(item.querySelector('.travel-cron-attention__text'))).toBe(LATE);
        expect(item.querySelector('#attention-resort_list')).not.toBeNull();
        const slot = status(item);
        expect(words(slot)).toBe('Rularea nu a pornit. Reîncarcă pagina și încearcă din nou.');
        expect(slot.querySelector('.travel-cron-hint--warn')).not.toBeNull();
        expect(slot.querySelector('.travel-cron-log-open')).toBeNull(); // no log of its own
    });

    it('a run cut off, with a page that cannot be read: the line keeps its words, and beside it the row\'s state and why', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = ['<!DOCTYPE html><html><body><form id="login"></form></body></html>'];

        $('#attention-resort_list').click();
        run.write('half\n');
        await settle();
        run.cut();
        await settle();

        const item = lineOf('resort_list');
        expect(words(item.querySelector('.travel-cron-attention__text'))).toBe(LATE);
        const slot = status(item);
        expect(words(slot.querySelector('.travel-cron-pill'))).toBe('Întârziat · acum 15 zile');
        expect(slot.textContent).toContain('Pagina a pierdut legătura cu rularea.');
        expect(slot.querySelector('.travel-cron-log-open')).not.toBeNull();
        expect(cell('resort_list').querySelectorAll('.travel-cron-log-open')).toHaveLength(1);
        expect(cell('resort_list').querySelectorAll('[data-travel-cron-note]')).toHaveLength(1);
    });

    it('a run started from the row shows beside the line too', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { resort_list: CELLS.ok }, lines: [] })];

        $('#run-resort_list').click();
        expect(status(lineOf('resort_list')).querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        expect($('#attention-resort_list').getAttribute('aria-disabled')).toBe('true');

        run.end();
        await settle();
        expect(words(status(lineOf('resort_list')).querySelector('.travel-cron-pill'))).toBe('La timp · chiar acum');
    });
});

describe('a job\'s Run in the stopped cron\'s list', () => {
    it('runs in the row; its line in the list says so, then reads as the list prints it', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({
            cells: { sync_hotels: CELLS.late },
            lines: [line('resort_list', LATE), stopped([listed('sync_hotels', LATE_PILL), listed('sync_prices', NEVER_PILL)])],
        })];
        const other = lineOf('sync_prices', true).outerHTML;

        $('#listed-sync_hotels').click();
        expect(posts()[0][1].body.get('job')).toBe('sync_hotels');
        expect(status(lineOf('sync_hotels', true)).querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        expect(status(lineOf('resort_list'))).toBeNull();
        run.end();
        await settle();

        const item = lineOf('sync_hotels', true);
        expect(item.className).toBe('travel-cron-stopped__job');
        expect(words(item.querySelector('.travel-cron-stopped__what'))).toBe('Sincronizare hoteluri Întârziat Terminat 12/20/2026, 17:01');
        expect(status(item).querySelector('.travel-cron-pill')).toBeNull();
        expect(status(item).querySelector('.travel-cron-log-open')).not.toBeNull();
        expect(lineOf('sync_prices', true).outerHTML).toBe(other);
    });

    it('once the list is gone from the dashboard, the job\'s line says how it ended, and keeps its Run while the job is not fine', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        // Fewer jobs late now: no stopped cron, and the job has a line of its own.
        pages = [page({ cells: { sync_hotels: CELLS.failed }, lines: [line('resort_list', LATE), line('sync_hotels', 'Sincronizare hoteluri a eșuat.')] })];

        $('#listed-sync_hotels').click();
        run.end();
        await settle();

        const item = lineOf('sync_hotels', true);
        expect(words(item.querySelector('.travel-cron-stopped__what'))).toBe('Sincronizare hoteluri');
        expect(words(status(item).querySelector('.travel-cron-pill'))).toBe('Eșuat · chiar acum');
        expect(item.querySelector('#listed-sync_hotels')).not.toBeNull();
        expect(lineOf('sync_hotels')).toBeNull(); // no new line until the page is loaded again
    });
});

describe('a tool\'s Run', () => {
    it('Recompute calendar prices asks first, runs in the row, and keeps the row\'s state beside it', async () => {
        await load();
        const ask = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { recompute_calendar_prices: CELLS.ok } })];
        const tool = $('#recompute').closest('form');

        $('#recompute').click();
        expect(posts()).toHaveLength(0);
        expect(tool.nextElementSibling).toBe($('#recompute-hint'));

        $('#recompute').click();
        expect(ask).toHaveBeenLastCalledWith('Recalculezi acum prețurile din calendar?');
        expect(posts()).toHaveLength(1);
        expect(cell('recompute_calendar_prices').getAttribute('data-travel-cron-state')).toBe('running');
        const slot = tool.nextElementSibling;
        expect(slot.getAttribute('data-travel-cron-status')).toBe('recompute_calendar_prices');
        expect(slot.querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        expect($('#recompute').getAttribute('aria-disabled')).toBe('true');

        run.end();
        await settle();
        expect(tool.nextElementSibling).toBe(slot);
        expect(words(slot.querySelector('.travel-cron-pill'))).toBe('La timp · chiar acum');
        expect(slot.querySelector('.travel-cron-log-open')).not.toBeNull();
        expect($('#recompute').hasAttribute('aria-disabled')).toBe(false);
    });

    it('Queue images for a scope sends its fields, and the job\'s state shows under the form', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);

        $('#scope-run').click();
        const body = posts()[0][1].body;
        expect(body.get('dispatch')).toBe('sphinx_holidays.run_job');
        expect(body.get('job')).toBe('sync_images');
        expect(body.get('scope')).toBe('country');
        expect(body.get('limit')).toBe('25');
        expect($('#scope').nextElementSibling.getAttribute('data-travel-cron-status')).toBe('sync_images');
        expect($('#scope').nextElementSibling.nextElementSibling).toBe($('#scope-hint'));

        run.end();
        await settle();
    });
});

describe('a job running when the page loads', () => {
    it('its line says so too, with the clock, and says how it ended once the dashboard shows it ended', async () => {
        await load({ cells: { resort_list: CELLS.running(SERVER_NOW - 90) } });
        const slot = status(lineOf('resort_list'));
        expect(slot.querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        expect(slot.querySelector('[role="timer"]').textContent).toBe('1:30');
        expect(slot.querySelector('.travel-cron-log-open')).toBeNull(); // not run from this page
        await vi.advanceTimersByTimeAsync(5000);
        expect(slot.querySelector('[role="timer"]').textContent).toBe('1:35');

        pages = [page({ cells: { resort_list: CELLS.ok }, lines: [] })];
        await vi.advanceTimersByTimeAsync(10000);
        await settle();

        expect(reads()).toHaveLength(1);
        const item = lineOf('resort_list');
        expect(words(item.querySelector('.travel-cron-attention__text'))).toBe('Lista stațiunilor');
        expect(words(status(item))).toBe('La timp · chiar acum');
        expect(item.querySelector('form')).toBeNull();
        expect(live().textContent).toBe('Lista stațiunilor: La timp, chiar acum');
    });

    it('read again while its ⋯ menu is open (lifted onto the page), nothing goes into the menu', async () => {
        await load({ cells: { resort_list: CELLS.running(SERVER_NOW - 90) } });
        pages = [page({ cells: { resort_list: CELLS.running(SERVER_NOW - 90) } })];
        $('#more-resort_list').click();
        expect($('#travel-cron-menu-resort_list').parentNode).toBe(document.body);

        await vi.advanceTimersByTimeAsync(15000);
        await settle();

        expect(reads()).toHaveLength(1);
        expect($('#travel-cron-menu-resort_list').querySelector('[data-travel-cron-status]')).toBeNull();
        expect(document.querySelectorAll('[data-travel-cron-status]')).toHaveLength(1);
        expect(status(lineOf('resort_list')).querySelector('[role="timer"]').textContent).toBe('1:45');
    });
});

describe('View log keeps its button when the page prints the job again', () => {
    it('in the row: closing the log puts the focus back on it', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { resort_list: CELLS.ok } })];

        $('#run-resort_list').click();
        const viewLog = cell('resort_list').querySelector('.travel-cron-log-open');
        viewLog.focus();
        viewLog.click();
        run.end();
        await settle();

        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('ok');
        expect(cell('resort_list').querySelector('.travel-cron-log-open')).toBe(viewLog);
        expect(cell('resort_list').lastElementChild.contains(viewLog)).toBe(true);
        dialog().querySelector('.travel-cron-log__close').click();
        expect(document.activeElement).toBe(viewLog);
    });

    it('beside a line: closing the log puts the focus back on it', async () => {
        await load();
        const run = streamed();
        runs.push(run.response);
        pages = [page({ cells: { resort_list: CELLS.late }, lines: [line('resort_list', LATE)] })];

        $('#attention-resort_list').click();
        const viewLog = status(lineOf('resort_list')).querySelector('.travel-cron-log-open');
        viewLog.focus();
        viewLog.click();
        run.end();
        await settle();

        expect(status(lineOf('resort_list')).querySelector('.travel-cron-log-open')).toBe(viewLog);
        expect(document.activeElement).toBe(dialog().querySelector('.travel-cron-log__close'), 'the open log keeps the focus');
        dialog().querySelector('.travel-cron-log__close').click();
        expect(document.activeElement).toBe(viewLog);
    });
});

describe('a new window, as before', () => {
    it('for a Run whose job has no row on the page', async () => {
        await load();
        const open = vi.spyOn(window, 'open').mockReturnValue({});
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});

        $('#no-row').click();

        expect(open).toHaveBeenCalledTimes(1);
        expect(submit).toHaveBeenCalledTimes(1);
        expect(posts()).toHaveLength(0);
        expect($('#no-row').closest('form').nextElementSibling).toBeNull();
    });
});
