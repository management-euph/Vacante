{* NETOPIA Payments — under Payment information on the order page: where
   the refunds and payment links are (the NETOPIA tab, hooks/orders/tabs_extra.post.tpl). *}
{if $netopia_payment_link_available}
    <div class="control-group">
        <div class="control-label">{__("netopia_order_tab")}</div>
        <div class="controls">
            <a href="{"orders.details?order_id=`$order_info.order_id`&selected_section=netopia"|fn_url}">{if $netopia_refund_available}{__("netopia_order_tab_link_refund")}{else}{__("netopia_order_tab_link")}{/if} &rarr;</a>
        </div>
    </div>
{/if}
