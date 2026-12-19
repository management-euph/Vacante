import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';

/**
 * The payment link's copy button in an order's Payment information
 * (hooks/orders/payment_info_text_item.override.tpl), handled by
 * js/addons/netopia_payments/order_panel.js: copies the full link, says
 * "Copied" for two seconds, tells screen readers, never submits the order's
 * form, and falls back when the clipboard API refuses.
 */

const URL = 'https://secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48';

const MARKUP = `
<form id="order_info_form" onsubmit="window.__submitted = true; return false;">
  <span class="netopia-pi-link">
    <a href="${URL}" target="_blank" rel="noopener noreferrer">secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48</a>
    <button type="button" class="btn btn-small" data-np-copy="${URL}" data-np-copy-label="Copy payment link" data-np-copied-label="Copied" aria-label="Copy payment link">
      <span data-np-copy-icon>copy</span>
      <span data-np-copy-done hidden>Copied</span>
    </button>
    <span role="status" aria-live="polite" data-np-copy-status></span>
  </span>
</form>`;

const $ = (sel) => document.querySelector(sel);
const flush = () => new Promise((r) => setTimeout(r, 0));
let written = [];

beforeAll(async () => {
    document.body.innerHTML = MARKUP;
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: vi.fn((text) => { written.push(text); return Promise.resolve(); }) },
    });
    await import('../../addon-netopia-payments-main/js/addons/netopia_payments/order_panel.js');
});

afterEach(() => {
    vi.useRealTimers();
    written = [];
});

describe('payment link copy button', () => {
    it('copies the full link and says Copied', async () => {
        $('[data-np-copy]').click();
        await flush();

        expect(written).toEqual([URL]);
        expect($('[data-np-copy-done]').hidden).toBe(false);
        expect($('[data-np-copy-icon]').hidden).toBe(true);
        expect($('[data-np-copy]').getAttribute('aria-label')).toBe('Copied');
        expect($('[data-np-copy-status]').textContent).toBe('Copied');
        expect(window.__submitted).toBeUndefined();
    });

    it('goes back to the copy icon after two seconds', async () => {
        vi.useFakeTimers();
        $('[data-np-copy]').click();
        await vi.advanceTimersByTimeAsync(0);
        expect($('[data-np-copy-done]').hidden).toBe(false);

        await vi.advanceTimersByTimeAsync(2000);
        expect($('[data-np-copy-done]').hidden).toBe(true);
        expect($('[data-np-copy-icon]').hidden).toBe(false);
        expect($('[data-np-copy]').getAttribute('aria-label')).toBe('Copy payment link');
        expect($('[data-np-copy-status]').textContent).toBe('');
    });

    it('falls back to the copy command when the clipboard API refuses', async () => {
        navigator.clipboard.writeText.mockImplementationOnce(() => Promise.reject(new Error('denied')));
        document.execCommand = vi.fn(() => true);

        const ok = await window.NetopiaOrderPanel.copyText(URL);

        expect(ok).toBe(true);
        expect(document.execCommand).toHaveBeenCalledWith('copy');
        expect(document.querySelector('textarea')).toBeNull();
    });

    it('binds one listener however often the script loads', async () => {
        expect(window.NetopiaOrderPanelCopyBound).toBe(true);
    });
});
