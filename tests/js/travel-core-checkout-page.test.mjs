import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * The checkout page of a travel booking (components/checkout_page.tpl,
 * js/addons/travel_core/checkout-page.js): the step bar above the store's
 * form, the contact name from the first tourist, "Stay, 6 nights" in the
 * order summary and the payment choices as short rows. The page belongs to
 * the theme, so what a part does not find leaves the page as it is.
 */

const data = (over = {}) => {
    const values = {
        items: '1 Produs(e)',
        stay: 'Cazare, 6 nopți',
        first: 'Ion',
        last: 'Popescu',
        'contact-note': 'Preluat de la primul turist. Îl puteți schimba.',
        ...over,
    };
    const attributes = Object.entries(values).map(([name, value]) => `data-${name}="${value}"`).join(' ');
    return `<div class="travel-checkout" data-travel-checkout hidden ${attributes}><nav class="travel-steps-nav">Pași</nav></div>`;
};

const summary = (page = data()) => `
<ul class="ty-order-products">
  <li><a href="#">Admiral Hotel</a><div class="travel-ccard travel-ccard--sidebar">Admiral Hotel</div>${page}</li>
</ul>
<table class="ty-checkout-summary__block"><tbody>
  <tr><td class="ty-checkout-summary__item">
    1 Produs(e)
  </td><td data-ct-checkout-summary="items">€1,123.00</td></tr>
</tbody></table>`;

const payment = (id, name, line = '', { checked = false, logo = false } = {}) => `
<div class="litecheckout__shipping-method litecheckout__field">
  <input type="radio" name="selected_payment_method" id="radio_${id}" value="${id}" class="litecheckout__shipping-method__radio cm-select-payment hidden" ${checked ? 'checked' : ''}>
  <label id="radio_${id}_label" class="litecheckout__shipping-method__wrapper" for="radio_${id}">
    ${logo ? '<div class="litecheckout__shipping-method__logo"><img src="visa.png" alt=""></div>' : ''}
    <p class="litecheckout__shipping-method__title">${name}</p>
    <p class="litecheckout__shipping-method__delivery-time">${line}</p>
  </label>
</div>`;

const payments = () => payment(1, 'NETOPIA Payments', '', { checked: true })
    + payment(2, 'Card de credit', 'Visa, Mastercard, etc...', { logo: true })
    + payment(3, 'Comandă telefonică', 'Sunați la +16175550123');

const oneName = '<div class="litecheckout__field"><input type="text" class="litecheckout__input" id="name" name="user_data[fullname]" value=""><label class="litecheckout__label" for="name">Primul nume si ultimul nume</label></div>';

const page = ({ name = oneName, pay = payments(), side = summary(), title = '<h1 class="litecheckout__page-title">Procesare</h1>' } = {}) => `
<header><div id="cart_status_1"><span class="ty-minicart-title">1 Produs(e)</span></div></header>
<main>
  <div class="row-fluid" id="row">
    <div class="span11" id="left" style="float: left">
      ${title}
      <div class="litecheckout litecheckout__form" id="litecheckout_form"><form name="litecheckout_payments_form">
        <div class="litecheckout__group">${name}</div>
        <div class="litecheckout__group" id="payments">${pay}</div>
        <button name="dispatch[checkout.place_order]">Plasați comanda</button>
      </form></div>
    </div>
    <div class="span5" id="right" style="float: left">${side}</div>
  </div>
</main>`;

const $ = (sel) => document.querySelector(sel);
let again = () => {};

/** Loads the script into a page, with CS-Cart's own event ("a block was rendered again") ready to fire. */
const open = async (html) => {
    document.body.innerHTML = html;
    window.jQuery = { ceEvent: (what, name, run) => { if (name === 'ce.commoninit') again = run; } };
    vi.resetModules();
    await import('../../addon-travel-core/js/addons/travel_core/checkout-page.js');
};

beforeEach(() => {
    document.head.innerHTML = '<style>.hidden { display: none; }</style>';
});

afterEach(() => {
    delete window.jQuery;
});

describe('the step bar', () => {
    it('stands above the form and the summary, not inside a column', async () => {
        await open(page());

        const bar = $('[data-travel-checkout]');
        expect(bar.nextElementSibling.id).toBe('row');
        expect(bar.hidden).toBe(false);
    });

    it('stands above the page\'s title when that has a row of its own', async () => {
        await open(page({ title: '' }).replace('<main>', '<main><div id="title"><h1>Procesare</h1></div>'));

        expect($('[data-travel-checkout]').nextElementSibling.id).toBe('title');
    });

    it('climbs out of a flex row and stays in the page', async () => {
        await open(page().replace(/ style="float: left"/g, '').replace('id="row"', 'id="row" style="display: flex"'));

        expect($('[data-travel-checkout]').nextElementSibling.id).toBe('row');
        expect($('[data-travel-checkout]').parentElement.tagName).toBe('MAIN');
    });

    it('stands above the theme\'s columns on a phone too, where they stand under each other', async () => {
        await open(page().replace(/ style="float: left"/g, ''));

        expect($('[data-travel-checkout]').nextElementSibling.id).toBe('row');
    });

    it('stands above the form\'s own row when the summary comes under it', async () => {
        await open('<main><div id="crumbs">Acasă</div><div id="one"><div id="litecheckout_form"><button name="dispatch[checkout.place_order]"></button></div></div>'
            + `<div id="two">${summary()}</div></main>`);

        expect($('[data-travel-checkout]').nextElementSibling.id).toBe('one');
    });

    it('stays one bar when the summary is rendered again, with the newest data', async () => {
        await open(page());
        $('#right').innerHTML = summary(data({ stay: 'Cazare, 7 nopți' }));
        again();

        expect(document.querySelectorAll('[data-travel-checkout]').length).toBe(1);
        expect($('[data-travel-checkout]').nextElementSibling.id).toBe('row');
        expect($('[data-travel-checkout]').getAttribute('data-stay')).toBe('Cazare, 7 nopți');
        expect($('.ty-checkout-summary__item').textContent.trim()).toBe('Cazare, 7 nopți');
    });

    it('stays when another block is rendered again', async () => {
        await open(page());
        $('#payments').innerHTML = payments();
        again();

        expect($('[data-travel-checkout]').nextElementSibling.id).toBe('row');
        expect($('#payments').classList.contains('travel-pay-list')).toBe(true);
    });

    it('goes with the last booking', async () => {
        await open(page());
        $('#right').innerHTML = '<p>Coșul este gol</p>';
        again();

        expect($('[data-travel-checkout]')).toBeNull();
    });

    it('stays hidden where there is no form to stand above', async () => {
        await open(`<main>${summary()}</main>`);

        expect($('[data-travel-checkout]').hidden).toBe(true);
    });
});

describe('"Stay, 6 nights"', () => {
    it('replaces the summary\'s "1 Product(s)" and leaves the header\'s cart alone', async () => {
        await open(page());

        expect($('.ty-checkout-summary__item').textContent.trim()).toBe('Cazare, 6 nopți');
        expect($('.ty-minicart-title').textContent).toBe('1 Produs(e)');
    });

    it('leaves the store\'s words when the cart holds more than the stay', async () => {
        await open(page({ side: summary(data({ items: '', stay: '' })) }));

        expect($('.ty-checkout-summary__item').textContent.trim()).toBe('1 Produs(e)');
    });
});

describe('the contact name', () => {
    it('one field for the whole name gets first and last name, as if typed', async () => {
        const saved = [];
        const listen = (event) => saved.push(`${event.type}:${event.target.value}`);
        document.addEventListener('input', listen);
        document.addEventListener('change', listen);
        await open(page());
        document.removeEventListener('input', listen);
        document.removeEventListener('change', listen);

        expect($('#name').value).toBe('Ion Popescu');
        expect(saved).toEqual(['input:Ion Popescu', 'change:Ion Popescu']);
        expect($('.travel-contact-note').textContent).toBe('Preluat de la primul turist. Îl puteți schimba.');
        expect($('.travel-contact-note').parentElement).toBe($('#name').parentElement);
    });

    it('two fields get a name each, the note under the second', async () => {
        await open(page({
            name: '<div><input type="text" name="user_data[firstname]" value=""></div><div><input type="text" name="user_data[lastname]" value=""></div>',
        }));

        expect($('[name="user_data[firstname]"]').value).toBe('Ion');
        expect($('[name="user_data[lastname]"]').value).toBe('Popescu');
        expect(document.querySelectorAll('.travel-contact-note').length).toBe(1);
        expect($('[name="user_data[lastname]"]').parentElement.querySelector('.travel-contact-note')).not.toBeNull();
    });

    it.each([
        'Primul nume și ultimul nume *',
        'Numele și prenumele',
        'Nume complet',
        'First name and Last name',
    ])('one field with a name of the theme\'s own is known by its label: %s', async (label) => {
        await open(page({ name: `<div><input type="text" id="n" name="user_data[first_and_last]" value=""><label for="n">${label}</label></div><div><input type="text" id="c" name="user_data[s_city]" value=""><label for="c">Oras</label></div>` }));

        expect($('#n').value).toBe('Ion Popescu');
        expect($('#c').value).toBe('');
    });

    it.each([
        'Numele complet al firmei',
        'Nume și prenume reprezentant legal',
        'Nume și prenume',
    ])('a field of the store\'s own beside the contact\'s is left alone: %s', async (label) => {
        await open(page({ name: `<div><label for="f">${label}</label><input type="text" id="f" name="user_data[fields][40]" value=""></div><div><input type="text" name="user_data[firstname]" value=""></div><div><input type="text" name="user_data[lastname]" value=""></div>` }));

        expect($('#f').value).toBe('');
        expect($('[name="user_data[firstname]"]').value).toBe('Ion');
        expect($('[name="user_data[lastname]"]').value).toBe('Popescu');
    });

    it('a company\'s name field is not the contact\'s, even on its own', async () => {
        await open(page({ name: '<div><label for="f">Numele complet al firmei:</label><input type="text" id="f" name="user_data[fields][40]" value=""></div>' }));

        expect($('#f').value).toBe('');
        expect($('.travel-contact-note')).toBeNull();
    });

    it('the contact\'s name goes before an address\'s', async () => {
        await open(page({ name: '<div><input type="text" name="user_data[s_firstname]" value=""></div><div><input type="text" name="user_data[s_lastname]" value=""></div><div><input type="text" name="user_data[firstname]" value=""></div><div><input type="text" name="user_data[lastname]" value=""></div>' }));

        expect($('[name="user_data[firstname]"]').value).toBe('Ion');
        expect($('[name="user_data[s_firstname]"]').value).toBe('');
    });

    it('a first-name field on its own holds the whole name', async () => {
        await open(page({ name: '<div><input type="text" name="user_data[firstname]" value=""></div><input type="hidden" name="user_data[lastname]" value="">' }));

        expect($('[name="user_data[firstname]"]').value).toBe('Ion Popescu');
        expect($('[name="user_data[lastname]"]').value).toBe('');
    });

    it('a name that is there already stays, without the note', async () => {
        await open(page({ name: oneName.replace('value=""', 'value="Maria Ionescu"') }));

        expect($('#name').value).toBe('Maria Ionescu');
        expect($('.travel-contact-note')).toBeNull();
    });

    it('what the guest types is theirs: no note, and an emptied field stays empty', async () => {
        await open(page());
        $('#name').value = '';
        $('#name').dispatchEvent(new Event('input', { bubbles: true }));
        again();

        expect($('#name').value).toBe('');
        expect($('.travel-contact-note')).toBeNull();
    });

    it('comes back when the store renders the empty field again, quietly: the store would render again', async () => {
        await open(page());
        const saved = [];
        const listen = (event) => saved.push(event.type);
        document.addEventListener('change', listen);
        $('.litecheckout__group').innerHTML = oneName;
        again();
        again();
        document.removeEventListener('change', listen);

        expect($('#name').value).toBe('Ion Popescu');
        expect(document.querySelectorAll('.travel-contact-note').length).toBe(1);
        expect(saved).toEqual([]);
    });

    it('takes no part without a tourist\'s name', async () => {
        await open(page({ side: summary(data({ first: '', last: '' })) }));

        expect($('#name').value).toBe('');
        expect($('.travel-contact-note')).toBeNull();
    });
});

describe('the payment choices', () => {
    it('become rows with a name, a line and a logo', async () => {
        await open(page());

        expect($('#payments').classList.contains('travel-pay-list')).toBe(true);
        expect(document.querySelectorAll('.travel-pay-row').length).toBe(3);
        const card = $('#radio_2').parentElement;
        expect(card.querySelector('.travel-pay-row__name').textContent).toBe('Card de credit');
        expect(card.querySelector('.travel-pay-row__line').textContent).toBe('Visa, Mastercard, etc...');
        expect(card.classList.contains('travel-pay-row--logo')).toBe(true);
        const netopia = $('#radio_1').parentElement;
        expect(netopia.querySelector('.travel-pay-row__line')).toBeNull();
        expect(netopia.classList.contains('travel-pay-row--logo')).toBe(false);
    });

    it('a drawn logo with words in it is still the logo', async () => {
        await open(page({ pay: payments().replace('<img src="visa.png" alt="">', '<svg><title>Visa</title><text>VISA</text></svg>') }));

        const card = $('#radio_2').parentElement;
        expect(card.classList.contains('travel-pay-row--logo')).toBe(true);
        expect(card.querySelector('.travel-pay-row__name').textContent).toBe('Card de credit');
    });

    it('a label with one more wrapper reads the same', async () => {
        await open(page({ pay: payments().replace(/(<label[^>]*>)([\s\S]*?)(<\/label>)/g, '$1<div>$2</div>$3') }));

        const card = $('#radio_2').parentElement;
        expect(card.querySelector('.travel-pay-row__name').textContent).toBe('Card de credit');
        expect(card.querySelector('label > .travel-pay-row__pass')).not.toBeNull();
    });

    it('stay as the theme draws them when a choice says something outside its label', async () => {
        await open(page({ pay: `${payments()}<div><input type="radio" name="selected_payment_method" id="radio_4"><label for="radio_4">Transfer</label><p>Detalii</p></div>` }));

        expect($('.travel-pay-list')).toBeNull();
        expect($('.travel-pay-row')).toBeNull();
    });

    it('stay as the theme draws them when the radio comes after its label: the row could not show it chosen', async () => {
        await open(page({ pay: '<div><label for="a">Card</label><input type="radio" name="selected_payment_method" id="a" checked></div><div><label for="b">Telefon</label><input type="radio" name="selected_payment_method" id="b"></div>' }));

        expect($('.travel-pay-row')).toBeNull();
    });

    it('leave out a list the theme hides', async () => {
        await open(page({ pay: `${payments()}<ul class="hidden"><li><input type="radio" class="cm-select-payment" name="payment_id" id="payment_1"><label for="payment_1">Card</label></li></ul>` }));

        expect(document.querySelectorAll('.travel-pay-row').length).toBe(3);
        expect($('#payment_1').parentElement.classList.contains('travel-pay-row')).toBe(false);
    });
});

describe('a cart without a booking', () => {
    it('changes nothing', async () => {
        const html = page({ side: '<p>1 Produs(e)</p>' });
        await open(html);
        const before = document.createElement('body');
        before.innerHTML = html;

        expect(document.body.innerHTML).toBe(before.innerHTML);
        expect($('#name').value).toBe('');
    });
});
