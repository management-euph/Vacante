{*
    "You are changing your booking": on the hotel page while a booking in the
    cart is being changed (functions/booking_change.php), with the way back to
    the checkout that keeps it. Nothing without an open change.

    Parameters:
      bcb_place  "page"    above the search bar (booking_form_mount.tpl);
                 "results" on top of the rooms found (design_a_results.tpl,
                           design_a_groups.tpl): the page scrolls to them, so
                           there it is seen, and the one above hides
                           (booking-pages.css .travel-change).
*}
{if fn_travel_core_booking_change_line()}
    <div class="travel-change travel-change--{$bcb_place|default:"page"}" role="note">
        <p class="travel-change__text"><strong>{__("travel_core.change_open_lead")}</strong> {__("travel_core.change_open_text")}
            <a class="travel-change__keep" href="{"travel_change.keep"|fn_url}" rel="nofollow">{__("travel_core.change_keep")}</a></p>
    </div>
{/if}
