import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * A job's Run, in its own row (addon-travel-core/js/addons/travel_core/cron-jobs.js,
 * driving Travel Core's components/job_row.tpl, job_running.tpl, run_job.tpl
 * and jobs_card.tpl on every provider's dashboard).
 *
 * Run used to open the job's log in a new window. Now the form is posted
 * from the page: the row says the job is running, with a clock, and when the
 * run ends the row's last-run cell is read again from the dashboard, so it
 * reads as the server prints it, with "View log" under it, the run's own
 * text in a window inside the page. Check status and Reset progress print a
 * report: it opens in that window at once. A page that cannot follow the run
 * says so. Without fetch, or for a button that says nothing of where its log
 * goes (Check one hotel), a new window as before. (A Run outside the row, as
 * a Needs attention line's: travel-core-run-elsewhere.test.mjs.)
 */

const SCRIPT = '../../addon-travel-core/js/addons/travel_core/cron-jobs.js';
const NOW = Date.UTC(2026, 11, 20, 15, 0, 0); // the admin's computer
const SERVER_NOW = 1766242800;               // the server's clock in the page

const RUNNING_PILL = '<span class="travel-cron-pill travel-cron-pill--none"><i class="icon-refresh" aria-hidden="true"></i> Rulează<span class="travel-cron-elapsed" data-travel-cron-elapsed hidden> <span aria-hidden="true">·</span> <span role="timer"></span></span></span>';

const CELLS = {
    late: '<td class="travel-cron-job__state" data-travel-cron-state="late"><span class="travel-cron-pill travel-cron-pill--warn"><i class="icon-time" aria-hidden="true"></i> Întârziat <span aria-hidden="true">·</span> acum 15 zile</span><div class="travel-cron-hint">Terminat 12/05/2026, 12:38</div></td>',
    ok: '<td class="travel-cron-job__state" data-travel-cron-state="ok"><span class="travel-cron-pill travel-cron-pill--ok"><i class="icon-ok" aria-hidden="true"></i> La timp <span aria-hidden="true">·</span> chiar acum</span><div class="travel-cron-hint">Terminat 12/20/2026, 17:01</div></td>',
    failed: '<td class="travel-cron-job__state" data-travel-cron-state="failed"><span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-remove" aria-hidden="true"></i> Eșuat <span aria-hidden="true">·</span> chiar acum</span><div class="travel-cron-hint">Terminat 12/20/2026, 17:01</div><div class="travel-cron-hint travel-cron-hint--bad">Novoton did not answer</div></td>',
    running: (started) => `<td class="travel-cron-job__state" data-travel-cron-state="running" data-travel-cron-started="${started}">${RUNNING_PILL}<div class="travel-cron-hint">Pornit 12/20/2026, 16:58</div></td>`,
};

function form(job, show, button, extra = '') {
    return `<form action="/admin.php" method="post" target="_blank" class="travel-cron-run-form"${show ? ` data-travel-cron-show="${show}"` : ''}${extra}>
        <input type="hidden" name="dispatch" value="novoton_holidays.run_job">
        <input type="hidden" name="security_hash" value="h4sh">
        <input type="hidden" name="job" value="${job}">
        ${button}
    </form>`;
}

function row(job, name, cell) {
    return `<tr class="travel-cron-job" data-travel-cron-job="${job}">
        <td><strong>${name}</strong><div class="travel-cron-job__desc">…</div><code class="travel-cron-job__mode">${job}</code></td>
        <td>Duminica 01:00</td>
        ${cell}
        <td class="right travel-cron-table__actions"><div class="travel-cron-job__actions">
            ${form(job, 'row', `<button type="submit" class="btn btn-primary" id="run-${job}">Rulează</button>`)}
            <div class="travel-cron-menu-wrap">
                <button type="button" class="btn travel-cron-menu-toggle" id="more-${job}" aria-haspopup="true" aria-expanded="false" aria-controls="travel-cron-menu-${job}">⋯</button>
                <div class="travel-cron-menu" id="travel-cron-menu-${job}" role="menu" hidden>
                    ${form(job, 'log', `<input type="hidden" name="job_action" value="status"><button type="submit" role="menuitem" class="travel-cron-menu__item" id="status-${job}">Verifică starea</button>`)}
                    ${form(job, 'row', `<input type="hidden" name="job_action" value="force_full"><button type="submit" role="menuitem" class="travel-cron-menu__item" id="full-${job}">Forțează sincronizarea completă</button>`, ` data-travel-cron-confirm="Rulezi acum sincronizarea completă pentru ${name}?"`)}
                </div>
            </div>
        </div></td>
    </tr>`;
}

/** The dashboard as the server prints it, read again after a run. */
function page(cells) {
    return `<!DOCTYPE html><html><body><div id="main">
        <section class="travel-cron-card travel-cron-jobs" data-travel-cron-now="${SERVER_NOW + 120}"><table><tbody>
            ${row('resort_list', 'Lista stațiunilor', cells.resort_list || CELLS.late)}
            ${row('hotel_info_batched', 'Informații hoteluri', cells.hotel_info_batched || CELLS.ok)}
        </tbody></table></section>
    </div></body></html>`;
}

/** A run's answer whose text arrives when the test says. */
function streamed(type = 'text/plain; charset=utf-8') {
    let controller;
    const encoder = new TextEncoder();
    const body = new ReadableStream({ start(c) { controller = c; } });
    return {
        response: new Response(body, { headers: { 'Content-Type': type } }),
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
const timer = (job) => $(`tr[data-travel-cron-job="${job}"] [role="timer"]`);
const live = () => $('[data-travel-cron-live]');
const dialog = () => $('dialog.travel-cron-log');
const viewLog = (job) => $(`tr[data-travel-cron-job="${job}"] .travel-cron-log-open`);

let runs;    // what each POST answers, in turn
let pages;   // what each reading of the dashboard answers (the last one stays)
let calls;   // every fetch: [url, init]
let copied;
let pageHandler;

function answerFetch() {
    window.fetch = vi.fn((url, init = {}) => {
        calls.push([String(url), init]);
        if ((init.method || 'GET') === 'POST') {
            return Promise.resolve(runs.shift());
        }
        const html = pages.length > 1 ? pages.shift() : pages[0];
        return Promise.resolve(new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }));
    });
}

const posts = () => calls.filter(([, init]) => init.method === 'POST');
const reads = () => calls.filter(([, init]) => (init.method || 'GET') === 'GET');

beforeAll(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'], now: NOW });
    Object.defineProperty(window, 'isSecureContext', { value: true, configurable: true });
    Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: (text) => { copied.push(text); return Promise.resolve(); } },
        configurable: true,
    });
});

afterAll(() => {
    vi.useRealTimers();
});

beforeEach(async () => {
    runs = [];
    pages = [page({})];
    calls = [];
    copied = [];
    vi.setSystemTime(NOW);
    if (dialog()) { dialog().remove(); }
    document.body.innerHTML = `
        <section id="jobs" class="travel-cron-card travel-cron-card--flush travel-cron-jobs"
                 data-txt-copied="Copiat" data-txt-copy-failed="Copierea a eșuat"
                 data-txt-view-log="Vezi jurnalul" data-txt-log-title="Jurnalul rulării: [job]"
                 data-txt-log-copy="Copiază jurnalul" data-txt-log-close="Închide"
                 data-txt-log-empty="Nimic afișat încă."
                 data-txt-not-started="Rularea nu a pornit. Reîncarcă pagina și încearcă din nou."
                 data-txt-lost="Pagina a pierdut legătura cu rularea. Jobul poate rula în continuare: rândul lui se actualizează singur."
                 data-travel-cron-now="${SERVER_NOW}">
            <table><tbody>
                ${row('resort_list', 'Lista stațiunilor', CELLS.late)}
                ${row('hotel_info_batched', 'Informații hoteluri', CELLS.ok)}
            </tbody></table>
            <template data-travel-cron-running>${RUNNING_PILL}</template>
            <div class="travel-cron-sr" role="status" aria-live="polite" data-travel-cron-live></div>
        </section>
        ${form('resort_list', '', '<button type="submit" class="btn" id="other-run">Verifică un hotel</button>')}
    `;
    answerFetch();
    // Stands in for CS-Cart's admin handlers, which listen on the document.
    pageHandler = vi.fn();
    document.addEventListener('click', pageHandler);
    document.addEventListener('submit', pageHandler);
    // Each test is a page of its own: the script and its state start afresh.
    delete window.__travelCronJobs;
    vi.resetModules();
    await import(SCRIPT);
});

afterEach(() => {
    document.removeEventListener('click', pageHandler);
    document.removeEventListener('submit', pageHandler);
    vi.clearAllTimers();
    vi.restoreAllMocks();
});

describe('Run, in the job\'s row', () => {
    it('posts the job from the page: no new window, and the page never sees the click', async () => {
        const open = vi.spyOn(window, 'open');
        const run = streamed();
        runs.push(run.response);

        $('#run-resort_list').click();

        expect(open).not.toHaveBeenCalled();
        expect(pageHandler).not.toHaveBeenCalled();
        expect(posts()).toHaveLength(1);
        const [url, init] = posts()[0];
        expect(url).toMatch(/\/admin\.php$/);
        expect(init.credentials).toBe('same-origin');
        expect(init.redirect).toBe('manual');
        expect(init.body.get('dispatch')).toBe('novoton_holidays.run_job');
        expect(init.body.get('security_hash')).toBe('h4sh');
        expect(init.body.get('job')).toBe('resort_list');
        expect(init.body.get('job_action')).toBeNull();
        run.end();
        await settle();
    });

    it('says the job is running, with a clock that counts, and tells a screen reader', async () => {
        const run = streamed();
        runs.push(run.response);

        $('#run-resort_list').click();

        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('running');
        expect(cell('resort_list').querySelector('.travel-cron-pill').textContent).toContain('Rulează');
        expect(timer('resort_list').textContent).toBe('0:00');
        expect(timer('resort_list').closest('[data-travel-cron-elapsed]').hidden).toBe(false);
        expect(live().textContent).toBe('Lista stațiunilor: Rulează');

        await vi.advanceTimersByTimeAsync(65000);
        expect(timer('resort_list').textContent).toBe('1:05');
        await vi.advanceTimersByTimeAsync(3600000);
        expect(timer('resort_list').textContent).toBe('1:01:05');

        run.end();
        await settle();
    });

    it('its run buttons are unavailable meanwhile, and a second press starts nothing', async () => {
        const run = streamed();
        runs.push(run.response);

        $('#run-resort_list').click();
        expect($('#run-resort_list').getAttribute('aria-disabled')).toBe('true');
        expect($('#full-resort_list').getAttribute('aria-disabled')).toBe('true');
        expect($('#status-resort_list').hasAttribute('aria-disabled')).toBe(false); // a report runs nothing
        expect($('#run-hotel_info_batched').hasAttribute('aria-disabled')).toBe(false);

        $('#run-resort_list').click();
        expect(posts()).toHaveLength(1);

        run.end();
        await settle();
        expect($('#run-resort_list').hasAttribute('aria-disabled')).toBe(false);
        expect($('#run-resort_list').classList.contains('disabled')).toBe(false);
    });

    it('View log shows what the run printed so far, then the rest as it comes', async () => {
        const run = streamed();
        runs.push(run.response);

        $('#run-resort_list').click();
        viewLog('resort_list').click();
        expect(dialog().hasAttribute('open')).toBe(true);
        expect(dialog().querySelector('.travel-cron-log__title').textContent).toBe('Jurnalul rulării: Lista stațiunilor');
        expect(dialog().querySelector('pre').textContent).toBe('Nimic afișat încă.');

        run.write('NOVOTON HOLIDAYS CRON - RESORT_LIST\n');
        await settle();
        expect(dialog().querySelector('pre').textContent).toBe('NOVOTON HOLIDAYS CRON - RESORT_LIST\n');

        run.write('79 resorts\n');
        run.end();
        await settle();
        expect(dialog().querySelector('pre').textContent).toBe('NOVOTON HOLIDAYS CRON - RESORT_LIST\n79 resorts\n');
    });

    it('when the run ends, the row shows its new state as the dashboard prints it, and View log stays', async () => {
        const run = streamed();
        runs.push(run.response);
        pages = [page({ resort_list: CELLS.ok })];

        $('#run-resort_list').click();
        run.write('done\n');
        run.end();
        await settle();

        expect(reads()).toHaveLength(1);
        expect(reads()[0][0]).toBe(window.location.href);
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('ok');
        expect(cell('resort_list').querySelector('.travel-cron-pill').textContent).toContain('La timp');
        expect(timer('resort_list')).toBeNull();
        expect(viewLog('resort_list').textContent).toBe('Vezi jurnalul');
        expect(live().textContent).toBe('Lista stațiunilor: La timp, chiar acum');
        expect(cell('hotel_info_batched').innerHTML).toBe(CELLS.ok.replace(/^<td[^>]*>|<\/td>$/g, ''), 'the other rows are left alone');

        viewLog('resort_list').click();
        expect(dialog().querySelector('pre').textContent).toBe('done\n');
    });

    it('a run that failed shows the failed state and its error, from the dashboard', async () => {
        const run = streamed();
        runs.push(run.response);
        pages = [page({ resort_list: CELLS.failed })];

        $('#run-resort_list').click();
        run.write('ERROR: Novoton did not answer\n');
        run.end();
        await settle();

        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('failed');
        expect(cell('resort_list').querySelector('.travel-cron-hint--bad').textContent).toBe('Novoton did not answer');
        expect(live().textContent).toBe('Lista stațiunilor: Eșuat, chiar acum');
    });

    it('Copy log copies the run\'s text; Close puts the focus back on View log', async () => {
        const run = streamed();
        runs.push(run.response);
        $('#run-resort_list').click();
        run.write('line one\nline two\n');
        run.end();
        await settle();

        viewLog('resort_list').focus();
        viewLog('resort_list').click();
        expect(document.activeElement).toBe(dialog().querySelector('.travel-cron-log__close'));

        dialog().querySelector('.travel-cron-log__copy').click();
        await settle();
        expect(copied).toEqual(['line one\nline two\n']);
        expect(dialog().querySelector('.travel-cron-log__copy').textContent).toBe('Copiat');

        dialog().querySelector('.travel-cron-log__close').click();
        expect(dialog().hasAttribute('open')).toBe(false);
        expect(document.activeElement).toBe(viewLog('resort_list'));
    });

    it('Escape closes the log window too', async () => {
        const run = streamed();
        runs.push(run.response);
        $('#run-resort_list').click();
        viewLog('resort_list').click();

        dialog().dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        expect(dialog().hasAttribute('open')).toBe(false);
        run.end();
        await settle();
    });

    it('a run in the ⋯ menu asks first, then runs in the row', async () => {
        const ask = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
        const run = streamed();
        runs.push(run.response);

        $('#full-resort_list').click();
        expect(posts()).toHaveLength(0);

        $('#full-resort_list').click();
        expect(ask).toHaveBeenLastCalledWith('Rulezi acum sincronizarea completă pentru Lista stațiunilor?');
        expect(posts()).toHaveLength(1);
        expect(posts()[0][1].body.get('job_action')).toBe('force_full');
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('running');
        run.end();
        await settle();
    });
});

describe('Check status and Reset progress: a report in the log window', () => {
    it('opens at once with the report as it comes, and leaves the row as it is', async () => {
        const report = streamed();
        runs.push(report.response);
        const before = cell('resort_list').innerHTML;

        $('#status-resort_list').click();
        expect(dialog().hasAttribute('open')).toBe(true);
        expect(dialog().querySelector('.travel-cron-log__title').textContent).toBe('Verifică starea: Lista stațiunilor');
        expect(posts()[0][1].body.get('job_action')).toBe('status');

        report.write('Batch 3 of 12, 150 hotels done\n');
        report.end();
        await settle();

        expect(dialog().querySelector('pre').textContent).toBe('Batch 3 of 12, 150 hotels done\n');
        expect(cell('resort_list').innerHTML).toBe(before);
        expect(reads()).toHaveLength(0);

        dialog().querySelector('.travel-cron-log__close').click();
        expect(document.activeElement).toBe($('#more-resort_list'), 'back on ⋯: the menu item is gone with its menu');
    });
});

describe('when the page cannot follow the run', () => {
    it('an answer that is no run log (CS-Cart turned the form away) says the run did not start', async () => {
        runs.push({ ok: false, type: 'opaqueredirect', status: 0, headers: new Headers() });

        $('#run-resort_list').click();
        await settle();

        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('late');
        expect(cell('resort_list').querySelector('[data-travel-cron-note]').textContent).toBe('Rularea nu a pornit. Reîncarcă pagina și încearcă din nou.');
        expect(viewLog('resort_list')).toBeNull();
        expect(live().textContent).toBe('Lista stațiunilor: Întârziat, acum 15 zile. Rularea nu a pornit. Reîncarcă pagina și încearcă din nou.');
        expect($('#run-resort_list').hasAttribute('aria-disabled')).toBe(false);
    });

    it('a page instead of a log did not start either; a log PHP printed a notice before still counts', async () => {
        runs.push(new Response('<!DOCTYPE html><html><body>Access denied</body></html>', { headers: { 'Content-Type': 'text/html' } }));
        $('#run-resort_list').click();
        await settle();
        expect(cell('resort_list').querySelector('[data-travel-cron-note]')).not.toBeNull();

        runs.push(new Response('Deprecated: something in core\nNOVOTON HOLIDAYS CRON - RESORT_LIST\n', { headers: { 'Content-Type': 'text/html' } }));
        pages = [page({ resort_list: CELLS.ok })];
        $('#run-resort_list').click();
        await settle();
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('ok');
        expect(cell('resort_list').querySelector('[data-travel-cron-note]')).toBeNull();
        viewLog('resort_list').click();
        expect(dialog().querySelector('pre').textContent).toBe('Deprecated: something in core\nNOVOTON HOLIDAYS CRON - RESORT_LIST\n');
    });

    it('a second run whose end cannot be read: the row as it was, with one View log, the new run\'s, and only the new note', async () => {
        const first = streamed();
        runs.push(first.response);
        $('#run-resort_list').click();
        first.write('first\n');
        first.end();
        await settle();
        expect(viewLog('resort_list')).not.toBeNull();

        const second = streamed();
        runs.push(second.response);
        pages = ['<!DOCTYPE html><html><body><form id="login"></form></body></html>'];
        $('#run-resort_list').click();
        second.write('second\n');
        await settle();
        second.cut();
        await settle();

        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('late');
        expect(cell('resort_list').querySelectorAll('.travel-cron-log-open')).toHaveLength(1);
        const notes = cell('resort_list').querySelectorAll('[data-travel-cron-note]');
        expect(notes).toHaveLength(1);
        expect(notes[0].textContent).toContain('Pagina a pierdut legătura cu rularea.');
        viewLog('resort_list').click();
        expect(dialog().querySelector('pre').textContent).toBe('second\n\nPagina a pierdut legătura cu rularea. Jobul poate rula în continuare: rândul lui se actualizează singur.');
    });

    it('a run cut off while the job goes on: the row keeps the job\'s clock, says so, and is read again until it ends', async () => {
        const run = streamed();
        runs.push(run.response);
        pages = [
            page({ resort_list: CELLS.running(SERVER_NOW + 30) }), // the dashboard says: running, started 1:30 ago
            page({ resort_list: CELLS.running(SERVER_NOW + 30) }),
            page({ resort_list: CELLS.ok }),
        ];

        $('#run-resort_list').click();
        run.write('half\n');
        await settle();
        run.cut();
        await settle();

        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('running');
        expect(timer('resort_list').textContent).toBe('1:30');
        expect(cell('resort_list').querySelector('[data-travel-cron-note]').textContent).toContain('Pagina a pierdut legătura cu rularea.');
        expect(viewLog('resort_list')).not.toBeNull();

        await vi.advanceTimersByTimeAsync(15000);
        await settle();
        expect(reads()).toHaveLength(2);
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('running');
        expect(timer('resort_list').textContent).toBe('1:45');

        await vi.advanceTimersByTimeAsync(15000);
        await settle();
        expect(reads()).toHaveLength(3);
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('ok');
        expect(cell('resort_list').querySelector('[data-travel-cron-note]')).toBeNull();
        expect(live().textContent).toBe('Lista stațiunilor: La timp, chiar acum');
        viewLog('resort_list').click();
        expect(dialog().querySelector('pre').textContent).toBe('half\n\nPagina a pierdut legătura cu rularea. Jobul poate rula în continuare: rândul lui se actualizează singur.', 'why the log stops there');

        await vi.advanceTimersByTimeAsync(60000);
        expect(reads()).toHaveLength(3); // nothing runs: no more reading
    });
});

describe('a new window, as before', () => {
    it('for a job button that says nothing of where its log goes (Check one hotel)', () => {
        const open = vi.spyOn(window, 'open').mockReturnValue({});
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});

        $('#other-run').click();

        expect(open).toHaveBeenCalledTimes(1);
        expect(submit).toHaveBeenCalledTimes(1);
        expect(posts()).toHaveLength(0);
    });

    it('for every Run, where the browser cannot post it from the page', () => {
        delete window.fetch;
        const open = vi.spyOn(window, 'open').mockReturnValue({});
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});

        $('#run-resort_list').click();
        $('#status-resort_list').click();

        expect(open).toHaveBeenCalledTimes(2);
        expect(submit).toHaveBeenCalledTimes(2);
        expect(cell('resort_list').getAttribute('data-travel-cron-state')).toBe('late');
    });
});
