{*
    A hotel's address and the way to its map, on the booking page's hotel card
    and the checkout card (any provider):

        Golden Sands, Varna, Bulgaria [copy]  ·  [pin] Map

    Two things to click side by side, so each says what it is for: the copy
    icon belongs to the address and copies it (components/copy_address.tpl);
    the map is a link with a pin and a word of its own, a dot between them.
    On a narrow card the link goes to a line of its own, without the dot
    (booking-pages.css .travel-place).

    Parameters:
      al_shown  the address as shown
      al_text   what a click on it copies
      al_map    the map's URL
*}
<span class="travel-place">
    {include file="addons/travel_core/components/copy_address.tpl" ca_shown=$al_shown|default:"" ca_text=$al_text|default:""}
    {if $al_map|default:""}<a class="travel-place__map" href="{$al_map|escape:html}" target="_blank" rel="noopener" title="{__("travel_core.pdpa_show_map_new_tab")|escape:html}" aria-label="{__("travel_core.pdpa_show_map_new_tab")|escape:html}">{__("travel_core.map")}</a>{/if}
</span>
