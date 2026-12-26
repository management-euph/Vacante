{*
 * Eurosite Touring — guest booking form ("Complete Your Booking").
 *
 * Same page as sphinx and novoton: the shared travel_core 2-column layout
 * (booking-pages.css .travel-booking-page contract) — summary sidebar on the
 * left, shared guest cards on the right, the shared "What are my booking
 * conditions?" modal under the button. Only the data is eurosite's:
 * $travel_booking_sidebar comes from Services\BookingSidebarBuilder (offer
 * snapshot + hotel row + getItemFees).
 *
 * Eurosite pax specifics ride on the shared guest cards as opt-in params:
 * the title select (Apelativ / Sex copil), which gives each adult's
 * AddBookingRequest TGender (B/F; a child is always C), and the adults'
 * dates of birth, each behind the add-on's switch; a child's date of birth
 * is always asked. Contact (email/phone) is collected by CS-Cart checkout, as
 * for the other providers.
 *
 * The offer itself rides ONLY as offer_key — add_to_cart re-reads the
 * server-side snapshot for every price/occupancy fact.
 *}

{include file="addons/travel_core/components/travel_i18n.tpl"}

<div class="travel-booking-page eurosite-booking-form">

    {include file="addons/travel_core/components/booking_steps.tpl" bs_search_url=$eurosite_back_url}

    <div class="travel-booking-layout">
        {include file="addons/travel_core/components/booking_sidebar.tpl"}

        <div class="travel-booking-col-main">

    <form action="{"eurosite_booking.add_to_cart"|fn_url}" method="post" id="eurosite-booking-form">
        <input type="hidden" name="offer_key" value="{$eurosite_offer_key}" />
        <input type="hidden" name="return_product_id" value="{$eurosite_return_product_id}" />
        {* Display-only, for the shared child-age guard; add_to_cart re-reads the snapshot. *}
        <input type="hidden" name="check_in" value="{$eurosite_check_in|escape:html}" />

        <div class="travel-form-section guest-names-section">
            <h3>{__("travel_core.who_is_staying")}</h3>
            {include file="addons/travel_core/components/booking_guest_hint.tpl"}

            {foreach from=$eurosite_rooms item=es_room}
                <div class="room-guest-section" data-room-num="{$es_room.num}">
                {if $eurosite_rooms|count > 1}
                    <div class="travel-room-banner room-section-header room-card" data-room-num="{$es_room.num}">
                        <span>{__("eurosite.room_n", ["[num]" => $es_room.num])}</span>
                        <span class="travel-room-banner-meta">{if $es_room.adults == 1}{__("eurosite.adults_one")}{else}{__("eurosite.adults_many", ["[count]" => $es_room.adults])}{/if}{if $es_room.children == 1} + {__("eurosite.children_one")}{elseif $es_room.children > 1} + {__("eurosite.children_many", ["[count]" => $es_room.children])}{/if}</span>
                    </div>
                {/if}
                {include file="addons/travel_core/components/booking_guest_room_body.tpl"
                    gb_room=$es_room
                    gb_room_num=$es_room.num
                    gb_room_idx=$es_room.idx
                    gb_prefill=$eurosite_guest_prefill|default:[]
                    gb_label_prefix="travel_core"
                    gb_show_title=$eurosite_show_guest_title|default:true
                    gb_show_adult_dob=$eurosite_show_guest_dob|default:true
                    gb_adult_dob_required=$eurosite_show_guest_dob|default:true
                    gb_child_dob_required=true
                    gb_guard_expected_ages=true
                    gb_seq_offset=$es_room.seq_offset}
                </div>
            {/foreach}
        </div>

        {include file="addons/travel_core/components/booking_form_actions.tpl"
            fa_addon="eurosite"
            fa_back_url=$eurosite_back_url|default:""
            fa_back_label=__("travel_core.back_to_offer")
            fa_button_class="eurosite-submit-btn"}

        {include file="addons/travel_core/components/booking_conditions_modal.tpl"}
    </form>

        </div>{* /travel-booking-col-main *}
    </div>{* /travel-booking-layout *}

    {include file="addons/travel_core/components/booking_mobile_bar.tpl" mb_form_id="eurosite-booking-form" mb_label=fn_travel_core_booking_cta_label("eurosite")}

</div>
