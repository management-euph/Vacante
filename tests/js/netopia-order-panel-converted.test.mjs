import { beforeAll, describe, expect, it } from 'vitest';

/**
 * The refund form of an order NETOPIA charged in another currency
 * (hooks/orders/tabs_extra.post.tpl with data-np-charged-*): the button and
 * the confirmation say what the card gets back, at the payment's own rate,
 * as NETOPIA's admin shows it. Dev store order #100: 228,45 USD sent,
 * 1.140,19 RON charged; a 28,45 USD refund was credited as 141,99 RON.
 */

const MARKUP = `
<form class="netopia-order__refund" data-np-remaining="200.00" data-np-currency="USD"
      data-np-charged-currency="RON" data-np-charged-sent="228.45" data-np-charged-total="1140.19"
      data-txt-button="Refund {amount} ({charged} to the card)"
      data-txt-confirm="Refund {amount} ({charged}) to the customer's card?"
      data-txt-full="Refunded in full" data-txt-partial="Refunded in part"
      data-txt-too-much="At most 200,00 USD">
  <input type="text" name="amount" id="netopia_refund_amount" value="200.00">
  <button type="button" data-np-refund-all>Total</button>
  <p data-np-refund-error hidden></p>
  <details data-np-refund-review>
    <summary data-np-refund-open>Refund 200,00 USD (998,20 RON to the card)</summary>
    <b data-np-refund-confirm-title></b>
    <div data-np-refund-confirm-text></div>
    <button type="submit" name="dispatch[netopia_refund.process]">Yes, refund</button>
  </details>
</form>`;

const $ = (sel) => document.querySelector(sel);
const type = (value) => {
    $('#netopia_refund_amount').value = value;
    $('#netopia_refund_amount').dispatchEvent(new Event('input', { bubbles: true }));
};

beforeAll(async () => {
    document.body.innerHTML = MARKUP;
    await import('../../addon-netopia-payments-main/js/addons/netopia_payments/order_panel.js');
});

describe('refund form of a converted order', () => {
    it('shows what the card gets back for the amount left', () => {
        expect($('[data-np-refund-open]').textContent).toBe('Refund 200,00 USD (998,20 RON to the card)');
        expect($('[data-np-refund-confirm-title]').textContent).toBe("Refund 200,00 USD (998,20 RON) to the customer's card?");
    });

    it('follows the amount typed, at the payment\'s rate, to the cent', () => {
        type('28,45');
        expect($('[data-np-refund-open]').textContent).toBe('Refund 28,45 USD (141,99 RON to the card)');
        type('50');
        expect($('[data-np-refund-open]').textContent).toBe('Refund 50,00 USD (249,55 RON to the card)');
    });

    it('Total fills what is left, with its RON', () => {
        $('[data-np-refund-all]').click();
        expect($('#netopia_refund_amount').value).toBe('200.00');
        expect($('[data-np-refund-open]').textContent).toBe('Refund 200,00 USD (998,20 RON to the card)');
    });
});
