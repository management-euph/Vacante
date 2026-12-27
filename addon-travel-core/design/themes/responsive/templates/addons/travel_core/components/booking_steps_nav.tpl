{*
    The three steps of a booking: Offer, Booking details, Payment. Shown above
    the booking form (components/booking_steps.tpl, step 2) and above the
    checkout (components/checkout_page.tpl, step 3).

    Only a PAST step is clickable; without a link it is shown done. The
    current step is marked with aria-current. The step ahead is plain text.

    Parameters:
      bsn_current      2 or 3
      bsn_offer_url    (dispatch) back to the offer: the same stay and guests
      bsn_details_url  (dispatch, step 3 only) back to the tourists' details
*}
{$bsn_at = $bsn_current|default:2}
<nav class="travel-steps-nav" aria-label="{__("travel_core.booking_progress")|escape:html}">
    <p class="travel-steps-count" aria-hidden="true">{__("travel_core.step_counter", ["[current]" => $bsn_at, "[total]" => 3])}</p>
    <ol class="travel-steps travel-steps--at-{$bsn_at}">
        <li class="travel-steps__item travel-steps__item--done">
            {if $bsn_offer_url|default:""}
                <a class="travel-steps__link" href="{$bsn_offer_url|fn_url}" title="{__("travel_core.step_offer_back")|escape:html}" rel="nofollow">
                    <span class="travel-steps__badge" aria-hidden="true">&#10003;</span>
                    <span class="travel-steps__label">{__("travel_core.step_offer")}</span>
                    <span class="travel-sr-only"> — {__("travel_core.step_offer_back")}</span>
                </a>
            {else}
                <span class="travel-steps__badge" aria-hidden="true">&#10003;</span>
                <span class="travel-steps__label">{__("travel_core.step_offer")}</span>
            {/if}
        </li>
        {if $bsn_at == 3}
            <li class="travel-steps__item travel-steps__item--done">
                {if $bsn_details_url|default:""}
                    <a class="travel-steps__link" href="{$bsn_details_url|fn_url}" title="{__("travel_core.edit_back_to_booking")|escape:html}" rel="nofollow">
                        <span class="travel-steps__badge" aria-hidden="true">&#10003;</span>
                        <span class="travel-steps__label">{__("travel_core.step_details")}</span>
                        <span class="travel-sr-only"> — {__("travel_core.edit_back_to_booking")}</span>
                    </a>
                {else}
                    <span class="travel-steps__badge" aria-hidden="true">&#10003;</span>
                    <span class="travel-steps__label">{__("travel_core.step_details")}</span>
                {/if}
            </li>
            <li class="travel-steps__item travel-steps__item--active" aria-current="step">
                <span class="travel-steps__badge" aria-hidden="true">3</span>
                <span class="travel-steps__label">{__("travel_core.step_payment")}</span>
                <span class="travel-sr-only"> — {__("travel_core.step_current")}</span>
            </li>
        {else}
            <li class="travel-steps__item travel-steps__item--active" aria-current="step">
                <span class="travel-steps__badge" aria-hidden="true">2</span>
                <span class="travel-steps__label">{__("travel_core.step_details")}</span>
                <span class="travel-sr-only"> — {__("travel_core.step_current")}</span>
            </li>
            <li class="travel-steps__item travel-steps__item--upcoming" title="{__("travel_core.step_locked_hint")|escape:html}">
                <span class="travel-steps__badge" aria-hidden="true">3</span>
                <span class="travel-steps__label">{__("travel_core.step_payment")}</span>
                <span class="travel-sr-only"> — {__("travel_core.step_locked_hint")}</span>
            </li>
        {/if}
    </ol>
</nav>
