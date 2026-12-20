{*
 * Novoton: a hotel's results, for its page (Travel Core · Design A).
 *
 * There is no results page of its own: the hotel page's booking engine asks
 * for this one (design=a) and moves everything after the form wrapper under
 * its own search bar (BookingEngine.jsx performAjaxSearch). So the wrapper
 * stays, empty, and all that is shown comes after it:
 * - the room cards (travel_core components/design_a_results.tpl; several
 *   rooms: design_a_groups.tpl, grouped by their guests), built by the
 *   controller from the rows (DesignARates);
 * - several rooms of which one has no rates: which one, and what fits;
 * - no rates: the other dates found (the hotel page searched for them), or
 *   the request to hear about alternatives (#request-alternatives-form).
 *}

<div class="travel-search-results-page novoton-search-results-page">

    <div class="travel-search-form-wrapper novoton-search-form-wrapper"></div>

    {* Debug Output (admins only: StorefrontDebug) *}
    {if $novoton_debug}
    <div class="novoton-debug-panel">
        <h4>DEBUG MODE</h4>
        {foreach from=$novoton_debug item=line}
{$line|default:''}
{/foreach}
    </div>
    {/if}

    {if $travel_design_a_groups}
        {include file="addons/travel_core/components/design_a_groups.tpl" groups=$travel_design_a_groups book=$travel_design_a_book}
    {elseif $travel_design_a_results}
        {include file="addons/travel_core/components/design_a_results.tpl" results=$travel_design_a_results}
    {elseif $is_multi_room_search && !$no_availability_message}

        {* ===== SEVERAL ROOMS, ONE WITHOUT RATES ===== *}
        {$rooms_without_options = []}
        {foreach from=$novoton_params.rooms_data item=room name=searched_rooms}
            {$room_key = $smarty.foreach.searched_rooms.iteration}
            {if !isset($all_room_results.$room_key) || $all_room_results.$room_key|count == 0}
                {$rooms_without_options[] = ["num" => $room_key, "adults" => $room.adults, "children" => $room.children|default:0]}
            {/if}
        {/foreach}

        <div class="novoton-config-error">
            <div class="novoton-config-error-inner">
                <h3>
                    {__("novoton_holidays.configuration_not_available")|default:"This room configuration is not available"}
                </h3>
                <p>
                    {__("novoton_holidays.no_rooms_for_configuration")|default:"We couldn't find rooms that match all your requirements:"}
                </p>

                {if $rooms_without_options}
                <div class="novoton-config-problems">
                    {foreach from=$rooms_without_options item=problem_room}
                        <div class="novoton-config-problem">
                            <strong>{__("novoton_holidays.mr_room", ["[num]" => $problem_room.num])}:</strong>
                            <span>
                                {$problem_room.adults} {if $problem_room.adults == 1}{__("novoton_holidays.adult")|default:"adult"}{else}{__("novoton_holidays.adults")}{/if}{if $problem_room.children > 0} + {$problem_room.children} {if $problem_room.children == 1}{__("novoton_holidays.child")|default:"child"}{else}{__("novoton_holidays.children")}{/if}{/if}
                            </span>
                            <div class="novoton-config-problem-note">
                                {__("novoton_holidays.no_room_types_support")|default:"No room types available for this occupancy"}
                            </div>
                        </div>
                    {/foreach}
                </div>
                {/if}

                {* The hotel's largest room (calculated in PHP) *}
                {if $max_room_capacity}
                <div class="novoton-capacity-box">
                    <strong>
                         {__("novoton_holidays.hotel_max_capacity")|default:"Maximum room capacity at this hotel"}:
                    </strong>
                    <div class="novoton-capacity-value">
                        {$max_room_capacity.adults} {if $max_room_capacity.adults == 1}{__("novoton_holidays.adult")|default:"adult"}{else}{__("novoton_holidays.adults")}{/if} + {$max_room_capacity.children} {if $max_room_capacity.children == 1}{__("novoton_holidays.child")|default:"child"}{else}{__("novoton_holidays.children")}{/if}
                    </div>
                    <div class="novoton-capacity-note">
                        ({$max_room_capacity.total} {__("novoton_holidays.persons_per_room")|default:"persons per room"})
                    </div>
                </div>
                {/if}

                <div class="novoton-suggestions-box">
                    <strong>
                         {__("novoton_holidays.suggestions")|default:"Suggestions"}:
                    </strong>
                    <ul>
                        <li>{__("novoton_holidays.suggestion_split_rooms")|default:"Split your group into more rooms with fewer guests each"}</li>
                        <li>{__("novoton_holidays.suggestion_different_dates")|default:"Try different dates when more room types may be available"}</li>
                        <li>{__("novoton_holidays.suggestion_contact_us")|default:"Contact us for assistance with special arrangements"}</li>
                    </ul>
                </div>

                {* Up to the hotel page's search bar, to change the rooms *}
                <div class="novoton-config-error-actions">
                    <a href="#travel-booking-root" class="travel-offer-book-btn">
                        {__("novoton_holidays.change_search")|default:"Change Search"} ->
                    </a>
                </div>
            </div>
        </div>

    {elseif $no_availability_message && $alternative_results && $alternative_results|count > 0}
        {* ===== OTHER DATES FOUND ===== *}
        <div class="novoton-alt-banner">
            <h3>
                {if $flex_days > 0}
                    {__("novoton_holidays.flexible_dates_found")|default:"We found availability on nearby dates!"}
                {else}
                    {__("novoton_holidays.alternative_dates_found")|default:"No availability on selected dates, but found on:"}
                {/if}
            </h3>
            <p>
                {$alternative_check_in|date_format:"%a, %b %d"} - {$alternative_check_out|date_format:"%a, %b %d, %Y"}
            </p>
            {if $novoton_alternative_url}
            <a href="{$novoton_alternative_url|fn_url}" class="novoton-alt-cta">
                {__("novoton_holidays.view_availability")|default:"View availability for these dates"} ->
            </a>
            {/if}
        </div>

        <div class="novoton-empty-box">
            <h3>{__("novoton_holidays.no_availability_selected_dates")|default:"No availability for your selected dates"}</h3>
            <p>
                {$novoton_params.check_in|date_format:"%a, %b %d"} - {$novoton_params.check_out|date_format:"%a, %b %d, %Y"}
            </p>
            {if $hotel_season_from && $hotel_season_to}
            <p class="novoton-season-note">
                {__("novoton_holidays.accommodation_period", ["[from]" => $hotel_season_from|date_format:"%d.%m.%Y", "[to]" => $hotel_season_to|date_format:"%d.%m.%Y"])}
            </p>
            {/if}
        </div>
    {elseif $no_availability_message}
        {* ===== NOTHING FREE ===== *}
        <div class="novoton-empty-box">
            <h3>{__("novoton_holidays.no_availability")}</h3>
            <p>{__("novoton_holidays.try_different_dates")}</p>
            {if $hotel_season_from && $hotel_season_to}
            <p class="novoton-season-note">
                {__("novoton_holidays.accommodation_period", ["[from]" => $hotel_season_from|date_format:"%d.%m.%Y", "[to]" => $hotel_season_to|date_format:"%d.%m.%Y"])}
            </p>
            {/if}

            {* Request Alternatives Form: back to the hotel page afterwards,
               with this search (request_alternatives.php) *}
            <div class="novoton-request-box">
                <h4>
                    {__("novoton_holidays.request_alternatives_title")|default:"Can't find what you're looking for?"}
                </h4>
                <p>
                    {__("novoton_holidays.request_alternatives_desc")|default:"Leave your contact details and we'll notify you when alternatives become available for your dates."}
                </p>

                <form id="request-alternatives-form" method="post" action="{fn_url('novoton_booking.request_alternatives')}">
                    <input type="hidden" name="security_hash" value="{$security_hash}">
                    <input type="hidden" name="hotel_id" value="{$novoton_params.hotel_id}">
                    <input type="hidden" name="check_in" value="{$novoton_params.check_in}">
                    <input type="hidden" name="check_out" value="{$novoton_params.check_out}">
                    <input type="hidden" name="nights" value="{$novoton_params.nights}">
                    <input type="hidden" name="adults" value="{$novoton_params.adults}">
                    <input type="hidden" name="children" value="{$novoton_params.children_count}">
                    <input type="hidden" name="children_ages" value="{$novoton_params.children_ages}">
                    <input type="hidden" name="rooms" value="{$novoton_params.num_rooms}">
                    <input type="hidden" name="rooms_data" value="{$novoton_params.rooms_data_json|escape:'html'}">
                    <input type="text" name="website" value="" class="travel-avail-notify__trap" tabindex="-1" autocomplete="off" aria-hidden="true">

                    <div class="novoton-form-grid">
                        <div class="novoton-form-field">
                            <label>{__("novoton_holidays.email")}<span class="novoton-form-required">*</span></label>
                            <input type="email" name="contact_email" required placeholder="your@email.com">
                        </div>
                        <div class="novoton-form-field">
                            <label>{__("novoton_holidays.phone")}</label>
                            <input type="tel" name="contact_phone" placeholder="+40...">
                        </div>
                    </div>

                    <div class="novoton-form-grid">
                        <div class="novoton-form-field">
                            <label>{__("novoton_holidays.notes")|default:"Notes"}</label>
                            <textarea name="notes" rows="2" placeholder="{__('novoton_holidays.alternatives_notes_placeholder')|default:'Any specific requirements or preferences...'}"></textarea>
                        </div>
                    </div>

                    <button type="submit" class="travel-offer-book-btn">
                        {__("novoton_holidays.request_alternatives_btn")|default:"Notify me when available"} ->
                    </button>

                    <p class="novoton-request-privacy">
                        {__("novoton_holidays.request_alternatives_privacy")|default:"We'll only use your contact info to notify you about availability."}
                    </p>
                </form>
            </div>
        </div>
    {/if}

</div>
