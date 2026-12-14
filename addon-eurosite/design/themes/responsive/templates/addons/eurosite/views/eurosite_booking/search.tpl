{*
 * Eurosite: a hotel's results, for its page (Travel Core · Design A).
 *
 * There is no results page of its own: the hotel page's booking engine asks
 * for this one (design=a) and moves everything after the form wrapper under
 * its own search bar (BookingEngine.jsx performAjaxSearch). So the wrapper
 * stays, empty, and all that is shown comes after it: the room cards
 * (travel_core components/design_a_results.tpl, from Services\DesignARates;
 * several rooms: a card per combination of rooms, one price for all), or
 * why there are none.
 *}

<div class="travel-search-results-page eurosite-search-results-page">

    <div class="travel-search-form-wrapper"></div>

    {if $eurosite_search_error}
        <div class="eurosite-notice eurosite-notice--error">{$eurosite_search_error|escape:html}</div>
    {elseif $travel_design_a_results}
        {include file="addons/travel_core/components/design_a_results.tpl" results=$travel_design_a_results}
    {elseif $eurosite_searched}
        <div class="eurosite-notice">
            {__("eurosite.no_offers_found", ["[default]" => "No offers found for the selected destination and dates. Try different dates."])}
        </div>
    {/if}

</div>
