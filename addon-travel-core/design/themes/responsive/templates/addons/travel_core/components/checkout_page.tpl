{*
    The checkout page of a travel booking, around the store's own form
    (functions/checkout_page.php, ViewModels\CheckoutPageFactory): the step
    bar, and what js/addons/travel_core/checkout-page.js needs for the rest.

    Hidden where it is printed (in the order summary, whose hook surely runs):
    the script puts the bar above the form, the note under the contact name
    filled from the first tourist, the words of the stay in place of
    "1 Product(s)", and shows the payment choices as short rows. A theme
    without one of those places keeps its own look there.

    Once per answer: the hook runs for every line of the summary.
*}
{$tcp = fn_travel_core_checkout_page()}
{if $tcp}
    {$tcp_items = ""}
    {$tcp_stay = ""}
    {if $tcp.stay}
        {capture assign="tcp_nights"}{__("travel_core.n_nights", [$tcp.stay.nights])}{/capture}
        {capture assign="tcp_items"}{$cart.amount|default:1} {__("items")}{/capture}
        {capture assign="tcp_stay"}{if $tcp.stay.deposit}{__("travel_core.split_deposit")} · {/if}{__("travel_core.checkout_sum_`$tcp.stay.kind`", ["[nights]" => $tcp_nights])}{/capture}
    {/if}
    <div class="travel-checkout" data-travel-checkout hidden
         data-items="{$tcp_items|strip_tags|trim|escape:html}"
         data-stay="{$tcp_stay|strip_tags|trim|escape:html}"
         data-first="{$tcp.contact.first|escape:html}"
         data-last="{$tcp.contact.last|escape:html}"
         data-contact-note="{__("travel_core.contact_from_guest")|escape:html}">
        {include file="addons/travel_core/components/booking_steps_nav.tpl" bsn_current=3 bsn_offer_url=$tcp.offer_url bsn_details_url=$tcp.details_url}
    </div>
    {script src="js/addons/travel_core/checkout-page.js"}
{/if}
