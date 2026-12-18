{* NETOPIA Payments — the add-on settings' payment link fields as a checklist.

   Hook addons:addon_settings runs after every add-on's settings form, so
   this checks it is ours. The setting "Order statuses that trigger the
   payment link" is still the text input CS-Cart renders and saves ("F,D");
   js/addons/netopia_payments/settings_payment_link.js moves the checklist
   below into its place, keeps the input's value in step with the boxes,
   greys out the payment link settings while "Send a payment link
   automatically" is No, and adds the summary. Without the script, or if it
   does not find the input, nothing here shows and the text input works as
   before. No setting is added or changed in the database, so stores that
   installed the add-on earlier get this too.

   Paid statuses (Processed, Complete, and those a NETOPIA payment method
   maps a paid or refunded payment to) are listed apart and can't be ticked:
   the change_order_status hook never sends a link for them anyway. *}
{if $_addon == "netopia_payments"}
{$np_pls = ""|fn_netopia_payment_link_checklist}
<style>
.netopia-pls{ border:1px solid #dfe3e8; border-radius:6px; max-width:560px; background:#fff; }
.netopia-pls__row{ display:flex; align-items:flex-start; gap:10px; margin:0; padding:9px 12px; border-bottom:1px solid #eef0f3; cursor:pointer; font-weight:normal; }
.netopia-pls__row:last-of-type{ border-bottom:0; }
.netopia-pls__row input{ margin:3px 0 0; flex:none; }
.netopia-pls__row.is-checked{ background:#f3f8fe; }
.netopia-pls__text{ display:flex; flex-direction:column; gap:2px; min-width:0; }
.netopia-pls__name{ font-weight:600; color:#222; }
.netopia-pls__code{ display:inline-block; margin-left:6px; padding:0 6px; border-radius:3px; background:#eef0f3; color:#4b5563; font-size:12px; font-weight:600; }
.netopia-pls__hint{ color:#5f6670; font-size:12px; line-height:17px; }
.netopia-pls__locked{ padding:10px 12px; background:#f7f8fa; border-top:1px solid #eef0f3; border-radius:0 0 6px 6px; }
.netopia-pls__locked-title{ display:block; margin-bottom:6px; color:#4b5563; font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; }
.netopia-pls__chips{ display:flex; flex-wrap:wrap; gap:6px; margin:0; padding:0; list-style:none; }
.netopia-pls__chip{ display:inline-flex; align-items:center; gap:5px; padding:2px 10px; border:1px solid #dfe3e8; border-radius:12px; background:#fff; color:#4b5563; font-size:12px; }
.netopia-pls-summary{ display:flex; gap:10px; align-items:flex-start; max-width:560px; margin:0; padding:12px 14px; border-radius:6px; background:#eef5fd; color:#1f2937; line-height:20px; }
.netopia-pls-summary.is-warning{ background:#fff4e5; }
.netopia-pls-summary svg{ flex:none; margin-top:2px; }
.netopia-pls-email-note{ margin:6px 0 0; color:#5f6670; font-size:12px; }
.netopia-pls-off{ opacity:.45; }
</style>
<div id="netopia_pls" hidden
     data-locked="{foreach $np_pls.locked as $row}{$row.code}{if !$row@last},{/if}{/foreach}"
     data-txt-or="{__("netopia_pls_or")}"
     data-txt-off="{__("netopia_pls_summary_off")}"
     data-txt-none="{__("netopia_pls_summary_none")}"
     data-txt-email="{__("netopia_pls_summary_email")}"
     data-txt-no-email="{__("netopia_pls_summary_no_email")}">
    <div class="netopia-pls" data-np-pls-list role="group">
        {foreach $np_pls.open as $row}
            <label class="netopia-pls__row">
                <input type="checkbox" value="{$row.code}" data-np-pls-code data-np-pls-name="{$row.name}" />
                <span class="netopia-pls__text">
                    <span class="netopia-pls__name">{$row.name}<span class="netopia-pls__code">{$row.code}</span></span>
                    {if $row.hint}<span class="netopia-pls__hint">{__($row.hint)}</span>{/if}
                </span>
            </label>
        {/foreach}
        {if $np_pls.locked}
            <div class="netopia-pls__locked">
                <span class="netopia-pls__locked-title" id="netopia_pls_locked_title">{__("netopia_pls_locked_title")}</span>
                <ul class="netopia-pls__chips" aria-labelledby="netopia_pls_locked_title">
                    {foreach $np_pls.locked as $row}
                        <li class="netopia-pls__chip"><svg aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"></rect><path d="M8 11V7a4 4 0 0 1 8 0v4"></path></svg>{$row.name} ({$row.code})</li>
                    {/foreach}
                </ul>
            </div>
        {/if}
    </div>
    <p class="netopia-pls-email-note" data-np-pls-email-note>{__("netopia_pls_email_template")} <a href="{"email_templates.update?code=netopia_payment_retry&area=C"|fn_url}">{__("netopia_pls_edit_template")}</a></p>
    <div class="control-group" data-np-pls-summary-group>
        <div class="controls">
            <div class="netopia-pls-summary" data-np-pls-summary role="status" aria-live="polite">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 8h.01M11 12h1v5h1"></path></svg>
                <span><strong>{__("netopia_pls_what_happens")}</strong> <span data-np-pls-summary-text></span></span>
            </div>
        </div>
    </div>
</div>
{script src="js/addons/netopia_payments/settings_payment_link.js"}
{/if}
