{**
 * Sphinx Holidays - JavaScript Connection Hook
 *
 * Sets provider-specific config ONLY on Sphinx's own pages (sphinx_*,
 * the booking form among them) to avoid overwriting Novoton config (both
 * hooks run on every page). A hotel page needs none: the engine gets its
 * supplier from travel_booking.booking_config, and the config only feeds
 * the booking form's date-of-birth checks (dob-validation.js,
 * booking-form-validation.js).
 * Shared JS (utils, dob-validation, booking-form-validation)
 * is loaded by travel_core's hooks/index/scripts.post.tpl.
 *}

{$_sph_dispatch = $smarty.request.dispatch|default:''}
{if $_sph_dispatch|substr:0:7 == 'sphinx_'}
<script>
window.TravelBookingConfig = window.TravelBookingConfig || {};
window.TravelBookingConfig.provider = 'sphinx';
window.TravelBookingConfig.debug = {if $addons.sphinx_holidays.debug_logging == "Y"}true{else}false{/if};
window.TravelBookingConfig.ajaxRecalcUrl = '{"sphinx_booking.ajax_recalculate_price"|fn_url:"C"}';
window.TravelBookingConfig.ajaxRecalcDispatch = 'sphinx_booking.ajax_recalculate_price';
</script>
{/if}

{* The hotel page shows Sphinx's results under its search bar: a live
   search that ends with no room shows the no-results block and the nearby
   dates (search-results.js, on travel:live-done). *}
{if $_sph_dispatch|substr:0:9 == 'products.'}
    {script src="js/addons/sphinx_holidays/search-results.js"}
{/if}
