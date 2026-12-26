import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * A hotel's address that a click copies (components/copy_address.tpl,
 * js/addons/travel_core/copy-address.js): on the hotel page, the booking
 * pages and the checkout card.
 */

const TEXT = 'Admiral Hotel, Golden Sands, Varna, Bulgaria';

const address = (text = TEXT) => `
<span class="travel-copy">
  <button type="button" class="travel-copy__btn" data-travel-copy="${text}" data-travel-copied="Adresă copiată" aria-label="Copiază adresa: Golden Sands, Varna, Bulgaria">
    <span class="travel-copy__text">Golden Sands, Varna, Bulgaria</span>
    <svg class="travel-copy__icon travel-copy__icon--copy"><rect></rect></svg>
    <svg class="travel-copy__icon travel-copy__icon--done"><path></path></svg>
  </button>
  <span class="travel-copy__tip" aria-hidden="true">Copiază adresa</span>
  <span class="travel-copy__said" role="status"></span>
</span>`;

const $ = (sel) => document.querySelector(sel);
const flush = () => new Promise((r) => setTimeout(r, 0));
let written = [];
let refuse = false;

const withClipboard = (value) => Object.defineProperty(navigator, 'clipboard', { configurable: true, value });

beforeAll(async () => {
    await import('../../addon-travel-core/js/addons/travel_core/copy-address.js');
});

beforeEach(() => {
    written = [];
    refuse = false;
    withClipboard({
        writeText: (text) => {
            if (refuse) return Promise.reject(new Error('NotAllowedError'));
            written.push(text);
            return Promise.resolve();
        },
    });
    document.execCommand = vi.fn(() => false);
    document.body.innerHTML = `<form onsubmit="window.__submitted = true; return false;">${address()}</form>`;
});

afterEach(() => {
    vi.useRealTimers();
});

describe('the address that copies', () => {
    it('tells the stylesheet that the buttons work', () => {
        expect(document.documentElement.classList.contains('travel-copy-on')).toBe(true);
    });

    it('copies the hotel\'s name with the address and says so', async () => {
        $('.travel-copy__text').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        await flush();

        expect(written).toEqual([TEXT]);
        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(true);
        expect($('.travel-copy__tip').textContent).toBe('Adresă copiată');
        expect($('.travel-copy__said').textContent).toBe('Adresă copiată');
        expect(window.__submitted).toBeUndefined();
    });

    it('a click on the icon counts too', async () => {
        $('.travel-copy__icon--copy rect').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        await flush();

        expect(written).toEqual([TEXT]);
    });

    it('goes back to "copy" after two seconds', async () => {
        vi.useFakeTimers();
        $('[data-travel-copy]').click();
        await vi.advanceTimersByTimeAsync(1999);
        expect($('.travel-copy__tip').textContent).toBe('Adresă copiată');

        await vi.advanceTimersByTimeAsync(1);
        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(false);
        expect($('.travel-copy__tip').textContent).toBe('Copiază adresa');
        expect($('.travel-copy__said').textContent).toBe('');
    });

    it('a second click starts the two seconds again and still ends with its own words', async () => {
        vi.useFakeTimers();
        $('[data-travel-copy]').click();
        await vi.advanceTimersByTimeAsync(1500);
        $('[data-travel-copy]').click();
        await vi.advanceTimersByTimeAsync(1500);
        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(true);

        await vi.advanceTimersByTimeAsync(500);
        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(false);
        expect($('.travel-copy__tip').textContent).toBe('Copiază adresa');
    });

    it('works for an address that arrived after the page loaded', async () => {
        document.body.innerHTML = address('Hotel Dana 2, Neptun, România');
        $('[data-travel-copy]').click();
        await flush();

        expect(written).toEqual(['Hotel Dana 2, Neptun, România']);
    });

    it('copies the old way when the browser has no clipboard (http) and gives the focus back', async () => {
        withClipboard(undefined);
        let copied = '';
        document.execCommand = vi.fn(() => {
            copied = document.activeElement.value;
            return true;
        });
        $('[data-travel-copy]').focus();
        $('[data-travel-copy]').click();
        await flush();

        expect(copied).toBe(TEXT);
        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(true);
        expect(document.querySelector('textarea')).toBeNull();
        expect(document.activeElement).toBe($('[data-travel-copy]'));
    });

    it('copies the old way when the clipboard is refused', async () => {
        refuse = true;
        document.execCommand = vi.fn(() => true);
        $('[data-travel-copy]').click();
        await flush();

        expect(document.execCommand).toHaveBeenCalledWith('copy');
        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(true);
    });

    it('selects the address and claims nothing when neither way works', async () => {
        refuse = true;
        $('[data-travel-copy]').click();
        await flush();

        expect($('.travel-copy').classList.contains('travel-copy--done')).toBe(false);
        expect($('.travel-copy__tip').textContent).toBe('Copiază adresa');
        expect(window.getSelection().toString()).toBe('Golden Sands, Varna, Bulgaria');
    });

    it('leaves other clicks alone', async () => {
        document.body.innerHTML = '<a href="#x">Vezi pe hartă</a>';
        const event = new MouseEvent('click', { bubbles: true, cancelable: true });
        $('a').dispatchEvent(event);
        await flush();

        expect(event.defaultPrevented).toBe(false);
        expect(written).toEqual([]);
    });
});
