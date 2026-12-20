{**
 * Novoton Holidays - CSS Styles Connection Hook
 *
 * Loads novoton-specific styles only.
 * Shared booking-engine.css and booking-form-react.css are loaded
 * by travel_core's hooks/index/styles.post.tpl.
 *}

{* Novoton-specific addon styles (LESS - will be compiled by CS-Cart) *}
{style src="addons/novoton_holidays/styles.less"}

{* A hotel's results on its page: what Novoton adds around the room cards
   (rooms without rates, other dates, the request form, the debug panel).
   The cards themselves are travel_core's (design-a.css). *}
{style src="addons/novoton_holidays/novoton-results.css"}

{* NOTE: novoton's own booking-engine.css was deleted — it was a stale fork
   of travel_core's booking-engine.css and, loaded here, its older rules
   overrode the shared (newer) stylesheet. *}
