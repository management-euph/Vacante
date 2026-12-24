{*
 * Sphinx: a hotel's results, for its page (Travel Core · Design A).
 *
 * There is no results page of its own: the hotel page's booking engine asks
 * for this one (design=a) and moves everything after the form wrapper under
 * its own search bar (BookingEngine.jsx performAjaxSearch). So the wrapper
 * stays, empty, and all that is shown comes after it:
 * - the room cards (travel_core components/design_a_results.tpl, built by
 *   Services\DesignARates), at once from the cache or a finished search;
 *   several rooms: a card per combination of rooms, one price for all;
 * - for a running search, a live container the hotel page's script fills
 *   from each poll (sphinx_booking.search_poll, design=a); when Sphinx's
 *   limit on searches is reached it says so, and the poll starts the search;
 * - no rooms: the nearby dates that have some, and the request to hear
 *   about alternatives. Shown at once when the search ended empty; for a
 *   live one, search-results.js shows it when the polls found none.
 *
 * @package SphinxHolidays
 * @since 1.0.0
 *}

<div class="travel-search-results-page sphinx-search-results">

    <div class="travel-search-form-wrapper"></div>

    {if $travel_design_a_results}
    {include file="addons/travel_core/components/design_a_results.tpl" results=$travel_design_a_results}
    {elseif $sphinx_design_a_live}
    {* The search is still running: pdp-design-a.js polls the url and swaps
       in the room cards each answer brings, keeping what the guest chose;
       with none at the end, search-results.js shows the no-results block. *}
    <div class="travel-pdpa-live" data-travel-live
         data-travel-live-url="{$sphinx_design_a_live.url|escape:html}"
         data-travel-live-interval="{$sphinx_design_a_live.interval}"
         data-travel-live-max="{$sphinx_design_a_live.max_polls}"
         data-travel-live-wait="{$sphinx_design_a_live.wait}">
        <p class="travel-loading-message travel-pdpa-live__status" data-travel-live-status role="status">
            <span class="travel-spinner sphinx-spinner" aria-hidden="true"></span>
            {$_sx_searching = __("sphinx_holidays.searching_please_wait")|default:"Searching for live offers…"}
            <span data-travel-live-text="{$_sx_searching|escape:html}">{if $sphinx_design_a_live.wait > 0}{__("sphinx_holidays.search_waiting")|escape:html}{else}{$_sx_searching|escape:html}{/if}</span>
            {if $sphinx_from_price}
                <span class="travel-from-price sphinx-from-price">
                    {__("sphinx_holidays.from")|default:"from"}
                    <strong>{$sphinx_from_price.price|number_format:2:",":"."} {$sphinx_from_price.currency|default:'EUR'|escape:html}</strong>
                </span>
            {/if}
        </p>
        <div class="travel-pdpa-live__results" data-travel-live-results></div>
    </div>
    {/if}

    {* No rooms. Always in the DOM, so a live search that ends empty can
       show it; visible at once only when the search already ended empty
       (completed/error). *}
    {$_sx_show_empty = !$travel_design_a_results && ($sphinx_search_status == 'completed' || $sphinx_search_status == 'error')}
    <div class="travel-no-results sphinx-no-results" id="sphinx-no-results"{if !$_sx_show_empty} hidden{/if}
         data-alt-heading="{__("sphinx_holidays.try_nearby_dates")|default:"Try nearby dates:"|escape:html}"
         data-alt-from="{__("sphinx_holidays.alt_from")|default:"from"|escape:html}"
         data-unfinished="{__("sphinx_holidays.search_unfinished")|escape:html}">
        <p id="sphinx-no-results-text">{if $sphinx_search_status == 'error'}{__("sphinx_holidays.search_unfinished")|escape:html}{else}{__("sphinx_holidays.no_results")|default:"No availability for the selected dates. Please try different dates."}{/if}</p>
        <div id="sphinx-alt-dates" class="travel-alt-dates" hidden></div>

        {* "Contact me when available" — stored in the SHARED travel registry
           for INTERNAL follow-up only; no Sphinx API request is created. *}
        <div class="travel-request-box">
            <h4>{__("travel_core.request_alternatives_title")|default:"Can't find what you're looking for?"}</h4>
            <p>{__("travel_core.request_alternatives_desc")|default:"Leave your contact details and we'll get back to you with alternatives for your dates."}</p>
            <form method="post" action="{""|fn_url}" name="sphinx_alt_request_form">
                <input type="hidden" name="dispatch" value="sphinx_booking.request_alternatives">
                <input type="hidden" name="security_hash" value="{$security_hash}">
                <input type="hidden" name="hotel_id" value="{$sphinx_search_params.hotel_id|escape:html}">
                <input type="hidden" name="hotel_name" value="{$sphinx_hotel_name|escape:html}">
                <input type="hidden" name="product_id" value="{$sphinx_search_params.product_id|escape:html}">
                <input type="hidden" name="check_in" value="{$sphinx_search_params.check_in|escape:html}">
                <input type="hidden" name="check_out" value="{$sphinx_search_params.check_out|escape:html}">
                <input type="hidden" name="nights" value="{$sphinx_search_params.nights|escape:html}">
                <input type="hidden" name="adults" value="{$sphinx_search_params.adults|escape:html}">
                <input type="hidden" name="children" value="{$sphinx_search_params.children|escape:html}">
                <input type="hidden" name="children_ages" value="{$sphinx_search_params.children_ages|escape:html}">
                <input type="hidden" name="rooms" value="{$sphinx_search_params.rooms|escape:html}">
                <input type="hidden" name="rooms_data" value="{$sphinx_search_params.rooms_data|escape:html}">
                {* Honeypot — humans never see it, bots fill everything *}
                <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;">
                <div class="travel-request-grid">
                    <input type="email" name="contact_email" required placeholder="{__("email")|default:"E-mail"}">
                    <input type="tel" name="contact_phone" placeholder="{__("phone")|default:"Phone"}">
                    <button type="submit" class="travel-offer-book-btn">{__("travel_core.send_request")|default:"Send"}</button>
                </div>
            </form>
        </div>
    </div>

</div>
