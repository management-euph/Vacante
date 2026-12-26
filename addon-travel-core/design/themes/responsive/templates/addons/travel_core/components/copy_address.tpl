{*
    A hotel's address that a click copies: the same on the hotel page, the
    booking pages and the checkout card (any provider).

    With a mouse the address is underlined and "Copiază adresa" shows under it
    on hover; a click copies and says "Adresă copiată" for two seconds. On a
    phone the copy icon always shows and a tap copies. What is copied has the
    hotel's name in front, so a map finds the hotel and not only the resort.

    A real button, for the keyboard and screen readers: its name says what it
    does, the status beside it what happened. Without the script it does
    nothing, so until js/addons/travel_core/copy-address.js marks it ready
    it reads as plain text (booking-pages.css .travel-copy).

    Parameters:
      ca_shown  the address as shown
      ca_text   what is copied (HotelLocationLine::withName)
*}
{if $ca_shown|default:""}
{if $ca_text|default:""}
<span class="travel-copy">
    <button type="button" class="travel-copy__btn" data-travel-copy="{$ca_text|escape:html}" data-travel-copied="{__("travel_core.address_copied")|escape:html}" aria-label="{__("travel_core.copy_address")|escape:html}: {$ca_shown|escape:html}">
        <span class="travel-copy__text">{$ca_shown|escape:html}</span>
        <svg class="travel-copy__icon travel-copy__icon--copy" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
        <svg class="travel-copy__icon travel-copy__icon--done" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"></path></svg>
    </button>
    <span class="travel-copy__tip" aria-hidden="true">{__("travel_core.copy_address")}</span>
    <span class="travel-copy__said" role="status"></span>
</span>
{else}{$ca_shown|escape:html}{/if}
{/if}
