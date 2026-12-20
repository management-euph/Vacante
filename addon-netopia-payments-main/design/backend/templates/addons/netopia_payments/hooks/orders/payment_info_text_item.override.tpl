{* NETOPIA Payments — the "Payment link" line of an order's Payment information.

   Hook orders:payment_info_text_item wraps each payment_info value on the
   order page (views/orders/details.tpl, inside the order's form). CS-Cart
   uses an override's output in place of the default only when it is not
   empty, so every other value is left as CS-Cart shows it: this outputs
   nothing unless the line is a NETOPIA order's payment link, the amount it
   can still be refunded from, or NETOPIA's processor message.

   One line, cut with … (the full link in the tooltip), opening in a new
   window; the copy button (type="button", never submits the order's form)
   is handled by js/addons/netopia_payments/order_panel.js. A value that is
   not a safe https address stays plain text (Payment\PaymentInfoDisplay).

   "Amount charged", the money the card gets back ("Amount" when NETOPIA's
   charge was not recorded), gets a Refund link to the order's NETOPIA tab
   while some of it can still be refunded ($netopia_refund_link_key,
   controllers/backend/orders.post.php).

   "Processor message" is NETOPIA's own code and text ("Expired card (19)",
   Status\ProcessorResponse), escaped: it comes from NETOPIA, not the store. *}
{if $key == "netopia_payment_link" && $netopia_payment_link_view.safe}
{script src="js/addons/netopia_payments/order_panel.js"}
<span class="netopia-pi-link" style="display:flex; align-items:center; gap:6px; min-width:0; max-width:100%;">
    <a href="{$netopia_payment_link_view.url}" target="_blank" rel="noopener noreferrer" title="{$netopia_payment_link_view.url}" style="display:inline-flex; align-items:center; gap:4px; min-width:0; overflow:hidden; text-decoration:none;">
        <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis; min-width:0;">{$netopia_payment_link_view.text}</span>
        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex:none;"><path d="M14 4h6v6"></path><path d="M20 4l-9 9"></path><path d="M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"></path></svg>
        <span style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap;">({__("netopia_opens_new_window")})</span>
    </a>
    <button type="button" class="btn btn-small" data-np-copy="{$netopia_payment_link_view.url}" data-np-copy-label="{__("netopia_copy_link")}" data-np-copied-label="{__("netopia_copied")}" aria-label="{__("netopia_copy_link")}" title="{__("netopia_copy_link")}" style="flex:none; display:inline-flex; align-items:center; gap:4px;">
        <span data-np-copy-icon><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"></rect><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"></path></svg></span>
        <span data-np-copy-done hidden><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"></path></svg> {__("netopia_copied")}</span>
    </button>
    <span role="status" aria-live="polite" data-np-copy-status style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0);"></span>
</span>
{elseif $key == "netopia_start_amount" || $key == "netopia_amount"}
{if $netopia_refund_link_key && $key == $netopia_refund_link_key}
<span style="display:inline-flex; align-items:center; gap:10px; flex-wrap:wrap;">
    <bdi>{$item}</bdi>
    <a class="btn btn-small" href="{"orders.details?order_id=`$order_info.order_id`&selected_section=netopia"|fn_url}">{__("netopia_refund_link")}</a>
</span>
{/if}
{elseif $key == "netopia_processor_message"}
<bdi>{$item|escape}</bdi>
{/if}
