import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * A job already running when the dashboard loads — started by the cron, by
 * another admin, or from this page before the admin left it — keeps a clock
 * in its row (cron-jobs.js, components/job_running.tpl), counted from when it
 * really started by the server's clock, not the admin's computer's. Its row
 * is read again every 15 s while the page is in view, until the job ends,
 * and then says how it ended.
 */

const SCRIPT = '../../addon-travel-core/js/addons/travel_core/cron-jobs.js';
const NOW = Date.UTC(2026, 11, 20, 9, 13, 7); // the admin's computer, hours off the server
const SERVER_NOW = 1766242800;

const RUNNING_PILL = '<span class="travel-cron-pill travel-cron-pill--none"><i class="icon-refresh" aria-hidden="true"></i> Rulează<span class="travel-cron-elapsed" data-travel-cron-elapsed hidden> <span aria-hidden="true">·</span> <span role="timer"></span></span></span>';
const RUNNING = `<td class="travel-cron-job__state" data-travel-cron-state="running" data-travel-cron-started="${SERVER_NOW - 120}">${RUNNING_PILL}<div class="travel-cron-hint">Pornit 12/20/2026, 16:58</div></td>`;
const FAILED = '<td class="travel-cron-job__state" data-travel-cron-state="failed"><span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-remove" aria-hidden="true"></i> Eșuat <span aria-hidden="true">·</span> chiar acum</span><div class="travel-cron-hint">Terminat 12/20/2026, 17:01</div></td>';
const STALLED = '<td class="travel-cron-job__state" data-travel-cron-state="stalled"><span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-warning-sign" aria-hidden="true"></i> Blocat</span></td>';
const OK = '<td class="travel-cron-job__state" data-travel-cron-state="ok"><span class="travel-cron-pill travel-cron-pill--ok"><i class="icon-ok" aria-hidden="true"></i> La timp</span></td>';

function rows(cells) {
    return Object.entries(cells).map(([job, cell]) => `
        <tr class="travel-cron-job" data-travel-cron-job="${job}">
            <td><strong>${job === 'offers_update' ? 'Actualizare oferte' : 'Lista stațiunilor'}</strong></td>
            <td>Zilnic 03:00</td>
            ${cell}
            <td class="right travel-cron-table__actions"></td>
        </tr>`).join('');
}

function card(cells, now) {
    return `<section class="travel-cron-card travel-cron-jobs" data-txt-view-log="Vezi jurnalul" data-travel-cron-now="${now}">
        <table><tbody>${rows(cells)}</tbody></table>
        <div class="travel-cron-sr" role="status" aria-live="polite" data-travel-cron-live></div>
    </section>`;
}

const page = (cells, now) => `<!DOCTYPE html><html><body>${card(cells, now)}</body></html>`;
const LOGIN = '<!DOCTYPE html><html><body><form id="login"><input name="user_login"></form></body></html>';

async function settle(turns = 8) {
    for (let i = 0; i < turns; i++) {
        await new Promise((resolve) => setImmediate(resolve));
    }
}

const $ = (sel) => document.querySelector(sel);
const cell = (job) => $(`tr[data-travel-cron-job="${job}"] .travel-cron-job__state`);
const timer = (job) => $(`tr[data-travel-cron-job="${job}"] [role="timer"]`);

let pages;
let reads;
let hidden;

async function load(cells) {
    document.body.innerHTML = card(cells, SERVER_NOW);
    delete window.__travelCronJobs;
    vi.resetModules();
    await import(SCRIPT);
}

beforeAll(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'], now: NOW });
    Object.defineProperty(document, 'hidden', { get: () => hidden, configurable: true });
});

afterAll(() => {
    vi.useRealTimers();
});

beforeEach(() => {
    hidden = false;
    reads = 0;
    pages = [];
    vi.setSystemTime(NOW);
    window.fetch = vi.fn(() => {
        reads++;
        const html = pages.length > 1 ? pages.shift() : pages[0];
        return Promise.resolve(new Response(html, { headers: { 'Content-Type': 'text/html' } }));
    });
});

afterEach(() => {
    vi.clearAllTimers();
});

describe('a job running when the page loads', () => {
    it('keeps a clock from when it really started, by the server\'s clock', async () => {
        await load({ offers_update: RUNNING, resort_list: OK });

        expect(timer('offers_update').textContent).toBe('2:00');
        expect(timer('offers_update').closest('[data-travel-cron-elapsed]').hidden).toBe(false);
        await vi.advanceTimersByTimeAsync(5000);
        expect(timer('offers_update').textContent).toBe('2:05');
        expect($('.travel-cron-log-open')).toBeNull(); // no log of its own: it was not started here
    });

    it('is read again every 15 s while it runs, and its row then says how it ended', async () => {
        pages = [page({ offers_update: RUNNING, resort_list: OK }, SERVER_NOW + 15), page({ offers_update: FAILED, resort_list: OK }, SERVER_NOW + 30)];
        await load({ offers_update: RUNNING, resort_list: OK });

        await vi.advanceTimersByTimeAsync(14000);
        expect(reads).toBe(0);
        await vi.advanceTimersByTimeAsync(1000);
        await settle();
        expect(reads).toBe(1);
        expect(cell('offers_update').getAttribute('data-travel-cron-state')).toBe('running');
        expect(timer('offers_update').textContent).toBe('2:15');

        await vi.advanceTimersByTimeAsync(15000);
        await settle();
        expect(reads).toBe(2);
        expect(cell('offers_update').getAttribute('data-travel-cron-state')).toBe('failed');
        expect($('[data-travel-cron-live]').textContent).toBe('Actualizare oferte: Eșuat, chiar acum');

        await vi.advanceTimersByTimeAsync(60000);
        expect(reads).toBe(2); // nothing runs any more
    });

    it('waits while the page is out of view, and goes on when it is back', async () => {
        pages = [page({ offers_update: FAILED }, SERVER_NOW + 40)];
        await load({ offers_update: RUNNING });

        hidden = true;
        await vi.advanceTimersByTimeAsync(45000);
        expect(reads).toBe(0);

        hidden = false;
        document.dispatchEvent(new Event('visibilitychange'));
        await vi.advanceTimersByTimeAsync(15000);
        await settle();
        expect(reads).toBe(1);
        expect(cell('offers_update').getAttribute('data-travel-cron-state')).toBe('failed');
    });

    it('stops reading when the page cannot be read (the session ended: the login page)', async () => {
        pages = [LOGIN];
        await load({ offers_update: RUNNING });

        await vi.advanceTimersByTimeAsync(15000);
        await settle();
        expect(reads).toBe(1);
        expect(cell('offers_update').getAttribute('data-travel-cron-state')).toBe('running');

        await vi.advanceTimersByTimeAsync(60000);
        expect(reads).toBe(1);
        expect(timer('offers_update').textContent).toBe('3:15'); // its clock goes on
    });

    it('a stalled job has no clock and is not watched', async () => {
        await load({ offers_update: STALLED });

        await vi.advanceTimersByTimeAsync(60000);
        expect(reads).toBe(0);
        expect(timer('offers_update')).toBeNull();
    });
});
