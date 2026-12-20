import { beforeAll, describe, expect, it } from 'vitest';

/**
 * Behavioral tests for the NETOPIA add-on settings' payment link fields
 * (addon-netopia-payments-main/js/addons/netopia_payments/settings_payment_link.js,
 * with hooks/addons/addon_settings.post.tpl).
 *
 * The form below is what CS-Cart 4.21 renders for the three settings
 * (common/settings_fields.tpl: div#container_<id>.control-group > label +
 * .controls > field, ids addon_option_<addon>_<setting>_<object id>).
 *
 * What must not break: the text input stays in the form and holds the ticked
 * codes as "F,D" (that is what is saved); paid statuses are never written;
 * codes the list does not show are kept; the fields grey out (but are still
 * sent) when automatic links are off; and with no text input on the page the
 * script changes nothing.
 */

const FORM = `
<form id="update_addon_netopia_payments_form">
  <div id="container_addon_option_netopia_payments_auto_payment_link_41" class="control-group">
    <label class="control-label" for="addon_option_netopia_payments_auto_payment_link_41">Send a payment link automatically when a payment fails:</label>
    <div class="controls">
      <select id="addon_option_netopia_payments_auto_payment_link_41" name="addon_data[options][41]">
        <option value="Y" selected>Yes</option><option value="N">No</option>
      </select>
    </div>
  </div>
  <div id="container_addon_option_netopia_payments_auto_payment_link_statuses_42" class="control-group">
    <label class="control-label" for="addon_option_netopia_payments_auto_payment_link_statuses_42">Order statuses that trigger the payment link:
      <div class="muted description">Comma-separated status codes, e.g. F,D (Failed, Declined).</div>
    </label>
    <div class="controls">
      <input type="text" id="addon_option_netopia_payments_auto_payment_link_statuses_42" name="addon_data[options][42]" value="F,X,P">
    </div>
  </div>
  <div id="container_addon_option_netopia_payments_auto_send_retry_email_43" class="control-group">
    <label class="control-label" for="addon_option_netopia_payments_auto_send_retry_email_43">Email the customer a retry link:</label>
    <div class="controls">
      <select id="addon_option_netopia_payments_auto_send_retry_email_43" name="addon_data[options][43]">
        <option value="Y" selected>Yes</option><option value="N">No</option>
      </select>
    </div>
  </div>
</form>`;

const HOOK = `
<div id="netopia_pls" hidden data-locked="P,C,B"
     data-txt-or="or"
     data-txt-off="No payment link is sent automatically."
     data-txt-none="No status is ticked."
     data-txt-email="When an order moves to [statuses], a link is created and emailed."
     data-txt-no-email="When an order moves to [statuses], a link is created.">
  <div class="netopia-pls" data-np-pls-list role="group">
    <label class="netopia-pls__row"><input type="checkbox" value="F" data-np-pls-code data-np-pls-name="Failed"> Failed</label>
    <label class="netopia-pls__row"><input type="checkbox" value="D" data-np-pls-code data-np-pls-name="Declined"> Declined</label>
    <label class="netopia-pls__row"><input type="checkbox" value="O" data-np-pls-code data-np-pls-name="Open"> Open</label>
  </div>
  <p data-np-pls-email-note>The email uses the template. <a href="#">Edit the template</a></p>
  <div class="control-group" data-np-pls-summary-group><div class="controls">
    <div data-np-pls-summary role="status"><strong>What happens:</strong> <span data-np-pls-summary-text></span></div>
  </div></div>
</div>`;

const $ = (sel) => document.querySelector(sel);
const statuses = () => $('#addon_option_netopia_payments_auto_payment_link_statuses_42');
const box = (code) => $(`[data-np-pls-code][value="${code}"]`);
const summary = () => $('[data-np-pls-summary-text]').textContent;
const tick = (code, on) => {
    box(code).checked = on;
    box(code).dispatchEvent(new Event('change', { bubbles: true }));
};
const choose = (id, value) => {
    const el = $(`#${id}`);
    el.value = value;
    el.dispatchEvent(new Event('change', { bubbles: true }));
};

beforeAll(async () => {
    document.body.innerHTML = FORM + HOOK;
    await import('../../addon-netopia-payments-main/js/addons/netopia_payments/settings_payment_link.js');
});

describe('netopia payment link settings', () => {
    it('puts the checklist in place of the text input, which stays in the form', () => {
        const input = statuses();
        expect(input.closest('form')).not.toBeNull();
        expect(input.hidden).toBe(true);
        expect(input.closest('.controls').querySelector('[data-np-pls-list]')).not.toBeNull();
        // The label names the checklist now; the codes hint is hidden.
        const label = $('#container_addon_option_netopia_payments_auto_payment_link_statuses_42 label');
        expect(label.hasAttribute('for')).toBe(false);
        expect($('[data-np-pls-list]').getAttribute('aria-labelledby')).toBe(label.id);
        expect(label.querySelector('.description').hidden).toBe(true);
    });

    it('ticks what is saved', () => {
        expect(box('F').checked).toBe(true);
        expect(box('D').checked).toBe(false);
        expect(box('O').checked).toBe(false);
    });

    it('writes the ticked codes, keeps unlisted ones and drops paid ones', () => {
        tick('D', true);
        // X is not in the list (kept); P is paid (dropped).
        expect(statuses().value).toBe('F,D,X');
        tick('F', false);
        expect(statuses().value).toBe('D,X');
        tick('F', true);
        expect(statuses().value).toBe('F,D,X');
    });

    it('says what will happen', () => {
        expect(summary()).toBe('When an order moves to Failed or Declined, a link is created and emailed.');
        tick('O', true);
        expect(summary()).toBe('When an order moves to Failed, Declined or Open, a link is created and emailed.');
        tick('O', false);
        choose('addon_option_netopia_payments_auto_send_retry_email_43', 'N');
        expect(summary()).toBe('When an order moves to Failed or Declined, a link is created.');
        choose('addon_option_netopia_payments_auto_send_retry_email_43', 'Y');
    });

    it('warns when nothing is ticked', () => {
        tick('F', false);
        tick('D', false);
        expect(summary()).toBe('No status is ticked.');
        expect($('[data-np-pls-summary]').classList.contains('is-warning')).toBe(true);
        tick('F', true);
        tick('D', true);
        expect($('[data-np-pls-summary]').classList.contains('is-warning')).toBe(false);
    });

    it('greys out the payment link fields while automatic links are off, still sending them', () => {
        const statusesGroup = $('#container_addon_option_netopia_payments_auto_payment_link_statuses_42');
        const emailGroup = $('#container_addon_option_netopia_payments_auto_send_retry_email_43');
        choose('addon_option_netopia_payments_auto_payment_link_41', 'N');
        expect(statusesGroup.classList.contains('netopia-pls-off')).toBe(true);
        expect(emailGroup.getAttribute('aria-disabled')).toBe('true');
        expect(summary()).toBe('No payment link is sent automatically.');
        // Nothing is disabled: Save still sends every field.
        expect(statuses().disabled).toBe(false);
        expect(new FormData($('form')).get('addon_data[options][42]')).toBe('F,D,X');
        choose('addon_option_netopia_payments_auto_payment_link_41', 'Y');
        expect(statusesGroup.classList.contains('netopia-pls-off')).toBe(false);
        expect(emailGroup.hasAttribute('aria-disabled')).toBe(false);
    });

    it('moves the email template link under the email setting and the summary after it', () => {
        const emailGroup = $('#container_addon_option_netopia_payments_auto_send_retry_email_43');
        expect(emailGroup.querySelector('[data-np-pls-email-note]')).not.toBeNull();
        expect(emailGroup.nextElementSibling.hasAttribute('data-np-pls-summary-group')).toBe(true);
        expect(emailGroup.nextElementSibling.querySelector('[data-np-pls-summary]')).not.toBeNull();
    });

    it('sets up once, however often CS-Cart re-runs its init', () => {
        window.NetopiaPaymentLinkSettings.init(document);
        expect(document.querySelectorAll('[data-np-pls-list]')).toHaveLength(1);
    });

    it('changes nothing when the text input is not on the page', () => {
        const other = document.createElement('div');
        other.innerHTML = HOOK.replace('id="netopia_pls"', 'id="netopia_pls_other"');
        const src = other.firstElementChild;
        src.id = 'netopia_pls';
        const doc = document.implementation.createHTMLDocument('');
        doc.body.appendChild(doc.importNode(src, true));
        window.NetopiaPaymentLinkSettings.init(doc);
        expect(doc.querySelector('#netopia_pls').getAttribute('data-np-ready')).toBeNull();
        expect(doc.querySelector('#netopia_pls [data-np-pls-list]')).not.toBeNull();
    });

    it('parses saved values and joins names', () => {
        const { parse, joinNames } = window.NetopiaPaymentLinkSettings;
        expect(parse(' f , d ,F,XX,')).toEqual(['F', 'D']);
        expect(joinNames(['Failed'], 'or')).toBe('Failed');
        expect(joinNames(['Failed', 'Declined', 'Open'], 'sau')).toBe('Failed, Declined sau Open');
    });
});
