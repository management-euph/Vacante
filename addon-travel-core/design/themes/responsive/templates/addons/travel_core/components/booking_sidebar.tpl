{*
    Shared booking-form summary sidebar — the right column of the 2-column
    booking page (a sticky bar above the form on a phone), rendered identically for every provider (2 surfaces x 2
    themes = this file + its nova_theme mirror, synced by `composer mirror`).

    Data contract: $travel_booking_sidebar, assigned from
    fn_travel_core_booking_sidebar_view() (functions/booking_sidebar.php): a
    BookingSidebarViewModel with the hotel page's own name on it.
    Every value arrives pre-formatted and pre-localized by the provider
    controller, so there is not a single provider branch in this markup — a
    field a provider cannot supply (package, features, cancellation) simply
    arrives empty and its block is skipped.

    Four cards, top to bottom:
      1. Hotel      hero image + stars/badge row + name + location + features
      2. Summary    package, dates, "you selected", rooms, board, change link
      3. Price      optional strikethrough + reduction, then the total
      4. Cancel     cancellation & payment timeline + booking-conditions link

    The hero is rendered through common/image.tpl so its size follows the
    store's Settings -> Thumbnails -> "Products list thumbnail width/height",
    exactly like a catalog thumbnail.

    NOTE: the price box keeps the .booking-price-box / .price-total classes and
    novoton's #novoton-total-price + price-state ids — booking-form.js and
    booking-form-validation.js address them directly to write refreshed prices.
*}
{$tbs = $travel_booking_sidebar}
{if $tbs}
{* ── Phone: the summary folded into one sticky bar ──────────────────── *}
{* At 900 px and less, a bar with the name, the stay, the guests and the
   total sticks to the top while the guest fills the form; tapping it opens
   the cards below. It sits beside the aside, in the layout, so it can stay
   stuck all the way down the form. booking-conditions.js folds the cards
   (without it they stay open, as before). The total is a .price-total,
   kept in step by every re-pricing script. Hidden on wider screens. *}
{capture assign="tbs_bar_guests"}{__("travel_core.n_adults", [$tbs.adults])}{if $tbs.children > 0}, {__("travel_core.n_children", [$tbs.children])}{/if}{/capture}
<div class="travel-sumbar">
    <button type="button" class="travel-sumbar__toggle" aria-expanded="true" aria-controls="travel-bsidebar" data-travel-sumbar>
        <span class="travel-sumbar__text">
            <span class="travel-sumbar__name">{$tbs.name|escape:html}</span>
            <span class="travel-sumbar__meta">{if $tbs.check_in}{$tbs.check_in|escape:html} &ndash; {$tbs.check_out|escape:html} &middot; {/if}{$tbs_bar_guests nofilter}</span>
        </span>
        <span class="travel-sumbar__end"><strong class="price-total">{$tbs.total nofilter}</strong><span class="travel-sumbar__chev" aria-hidden="true"></span></span>
    </button>
</div>
<aside class="travel-bsidebar" id="travel-bsidebar">

    {* ── 1. Hotel ─────────────────────────────────────────────────────── *}
    <section class="travel-bcard travel-bcard--hotel">
        {* Hero: at most 400 x 264 (3:2), never stretched. CS-Cart makes and
           caches that exact thumbnail (common/image.tpl calls
           fn_image_to_display($images, 400, 264)), so the page no longer
           loads the full gallery photo, and the img's width="400"
           height="264" reserve its place before it loads (no layout shift).
           A fixed size, not the store's list-thumbnail width: a wider setting
           used to make the browser download more than the card can show. The
           CSS keeps the ratio and lets `object-fit: cover` crop. *}
        {if $tbs.image_pair}
            <div class="travel-bsidebar-hero">
                {include file="common/image.tpl"
                    images=$tbs.image_pair
                    image_width=400
                    image_height=264
                    no_ids=true
                }
            </div>
        {elseif $tbs.image_url}
            <div class="travel-bsidebar-hero">
                <img src="{$tbs.image_url|escape:html}" alt="{$tbs.name|escape:html}" width="400" height="264" loading="lazy">
            </div>
        {/if}

        <div class="travel-bcard__body">
            {* Stars ABOVE the name, availability badge right-aligned on the
               same row. novoton's booking-form.js rewrites #availability-badge
               after each re-price, so the id must live here. *}
            <div class="travel-bsidebar-toprow">
                {if $tbs.stars > 0}
                    <span class="travel-hotel-stars" role="img" aria-label="{__("travel_core.stars_rating", ["[rating]" => $tbs.stars])|escape:html}">{"★"|str_repeat:$tbs.stars}</span>
                {else}
                    <span class="travel-hotel-stars"></span>
                {/if}
                {* Status from what the provider API states (view model
                   status(): instant | available | on_request | stop_sale). *}
                {$tbs_status = $tbs.status|default:""}
                {if !$tbs_status}{if $tbs.available}{$tbs_status = "available"}{else}{$tbs_status = "on_request"}{/if}{/if}
                <span class="travel-hero-badge{if $tbs_status == "instant"} travel-hero-badge--instant{elseif $tbs_status == "on_request"} travel-hero-badge--on-request{elseif $tbs_status == "stop_sale"} travel-hero-badge--stop-sale{/if}" id="availability-badge" data-status="{$tbs_status}">
                    {if $tbs_status == "instant"}&#10003; {__("travel_core.status_instant")}{elseif $tbs_status == "available"}&#10003; {__("travel_core.available")}{elseif $tbs_status == "stop_sale"}{__("travel_core.status_stop_sale")}{else}{__("travel_core.on_request")}{/if}
                </span>
            </div>
            {if $tbs.availability_note}
                <p class="travel-bsidebar-availnote">{$tbs.availability_note|escape:html}</p>
            {/if}

            {* h2: the page title (booking_steps.tpl header) is the page's one h1 *}
            {if $tbs.kind_label|default:""}<p class="travel-bsidebar-kind">{$tbs.kind_label|escape:html}</p>{/if}
            <h2 class="travel-bsidebar-name">
                {if $tbs.product_id}
                    <bdi><a href="{"products.view?product_id=`$tbs.product_id`"|fn_url}" target="_blank" rel="noopener" class="product-title travel-hotel-name-link" title="{$tbs.name|escape:html}">{$tbs.name|escape:html}</a></bdi>
                {else}
                    <bdi>{$tbs.name|escape:html}</bdi>
                {/if}
            </h2>

            {* A click on the address copies it (components/copy_address.tpl) *}
            {if $tbs.location_line || $tbs.map_url}
                <p class="travel-hotel-location travel-bsidebar-location">{include file="addons/travel_core/components/copy_address.tpl" ca_shown=$tbs.location_line ca_text=$tbs.copy_text|default:""}{if $tbs.map_url}{if $tbs.location_line} - {/if}<a href="{$tbs.map_url|escape:html}" target="_blank" rel="noopener" class="travel-hotel-map-link">{__("travel_core.location_show_map")}</a>{/if}</p>
            {/if}

            {* First features_max chips, the rest behind "+N more" (admin
               setting Travel Core -> Display). Without JS every chip shows:
               booking-conditions.js arms the collapse. *}
            {if $tbs.features}
                <ul class="travel-bsidebar-features" data-travel-features>
                    {foreach from=$tbs.features item="tbs_feature" name="tbs_features"}
                        <li{if $smarty.foreach.tbs_features.iteration > $tbs.features_max|default:6} class="travel-feature--extra"{/if}>{$tbs_feature|escape:html}</li>
                    {/foreach}
                    {if $tbs.features_extra > 0}
                        <li class="travel-features-more-item"><button type="button" class="travel-features-more" data-travel-features-more aria-expanded="false" data-label-less="{__("travel_core.show_less")|escape:html}">{__("travel_core.n_more", ["[n]" => $tbs.features_extra])}</button></li>
                    {/if}
                </ul>
            {/if}
        </div>
    </section>

    {* ── 2. Booking summary ───────────────────────────────────────────── *}
    <section class="travel-bcard travel-bcard--summary">
        <h3 class="travel-bcard__title">{__("travel_core.your_booking_details")}</h3>
        <div class="travel-bcard__body">

            {if $tbs.package_name}
                <div class="travel-bsidebar-package">
                    <span class="travel-bsidebar-package__label">{__("travel_core.package")}</span>
                    <strong>{$tbs.package_name|escape:html}</strong>
                </div>
            {/if}

            <div class="travel-bsidebar-dates">
                <div class="travel-bsidebar-date">
                    <span>{if $tbs.check_in_label|default:""}{$tbs.check_in_label|escape:html}{else}{__("travel_core.check_in")}{/if}</span>
                    <strong>{$tbs.check_in|escape:html}</strong>
                    {if $tbs.check_in_weekday && $tbs.show_weekday|default:true}<em>{$tbs.check_in_weekday|escape:html}</em>{/if}
                </div>
                <div class="travel-bsidebar-date">
                    <span>{if $tbs.check_out_label|default:""}{$tbs.check_out_label|escape:html}{else}{__("travel_core.check_out")}{/if}</span>
                    <strong>{$tbs.check_out|escape:html}</strong>
                    {if $tbs.check_out_weekday && $tbs.show_weekday|default:true}<em>{$tbs.check_out_weekday|escape:html}</em>{/if}
                </div>
            </div>

            <hr class="travel-bsidebar-rule">

            {* "7 nights, 1 room for 2 adults and 1 child" — each count is a
               CS-Cart plural form ("[n] x|[n] y"), then joined by a sentence
               key so Romanian keeps its own word order and "și".

               The count MUST be passed positionally — {__("key", [$n])}. That
               is what selects one side of the "|"; an associative
               ["[n]" => $n] is a plain string substitution, which printed both
               halves verbatim ("7 noapte|7 nopți"). Every other plural call
               site in this repo uses the positional form; these four were the
               only exceptions. *}
            <div class="travel-bsidebar-selected">
                <span class="travel-bsidebar-selected__label">{__("travel_core.you_selected")}</span>
                {capture assign="tbs_nights"}{__("travel_core.n_nights", [$tbs.nights])}{/capture}
                {capture assign="tbs_rooms"}{__("travel_core.n_rooms", [$tbs.rooms])}{/capture}
                {capture assign="tbs_adults"}{__("travel_core.n_adults", [$tbs.adults])}{/capture}
                <strong class="travel-bsidebar-selected__value">
                    {if $tbs.children > 0}
                        {capture assign="tbs_children"}{__("travel_core.n_children", [$tbs.children])}{/capture}
                        {__("travel_core.selected_line_with_children", ["[nights]" => $tbs_nights, "[rooms]" => $tbs_rooms, "[adults]" => $tbs_adults, "[children]" => $tbs_children])}
                    {else}
                        {__("travel_core.selected_line", ["[nights]" => $tbs_nights, "[rooms]" => $tbs_rooms, "[adults]" => $tbs_adults])}
                    {/if}
                </strong>
            </div>

            {if $tbs.room_lines}
                <ul class="travel-bsidebar-rooms">
                    {foreach from=$tbs.room_lines item="tbs_room"}
                        <li>{$tbs_room.qty}x {$tbs_room.name|escape:html}</li>
                    {/foreach}
                </ul>
            {/if}

            {if $tbs.board_name}
                <div class="travel-bsidebar-board">{$tbs.board_name|escape:html}</div>
            {/if}

            {* A trip's journeys (package, circuit): each leg's day, times and
               airports, and its flight number. *}
            {if $tbs.legs|default:[]}
                <dl class="travel-bsidebar-legs">
                    {foreach from=$tbs.legs item="tbs_leg"}
                        <div><dt>{$tbs_leg.title|escape:html}</dt><dd>{$tbs_leg.line|escape:html}{if $tbs_leg.note}<span class="travel-bsidebar-legs__note">{$tbs_leg.note|escape:html}</span>{/if}</dd></div>
                    {/foreach}
                </dl>
            {/if}
            {if $tbs.includes|default:[]}
                <p class="travel-bsidebar-incl">&#10003; {__("travel_core.trip_included")}: {foreach from=$tbs.includes item="tbs_inc" name="tbs_inc"}{$tbs_inc|escape:html}{if !$smarty.foreach.tbs_inc.last}, {/if}{/foreach}</p>
            {/if}
            {if $tbs.excludes|default:[]}
                <p class="travel-bsidebar-excl">{__("travel_core.trip_not_included")}: {foreach from=$tbs.excludes item="tbs_exc" name="tbs_exc"}{$tbs_exc|escape:html}{if !$smarty.foreach.tbs_exc.last}, {/if}{/foreach}</p>
            {/if}

            {if $tbs.change_url}
                <a class="travel-bsidebar-change" href="{$tbs.change_url|fn_url}">{__("travel_core.change_selection")}</a>
            {/if}
        </div>
    </section>

    {* Price + cancellation stay pinned beside the form on desktop (CSS
       .travel-bsidebar__sticky); the sidebar itself never scrolls. *}
    <div class="travel-bsidebar__sticky">
    {* ── 3. Price ─────────────────────────────────────────────────────── *}
    <section class="travel-bcard travel-bcard--price">
        <div class="travel-bcard__body booking-price-box travel-price-box">
            <div id="price-error-message" class="travel-price-error travel-is-hidden"></div>

            {* The provider's own offer text ("Early Booking 10%") and the
               struck-through "was" price. Always rendered, hidden while
               empty: novoton's on-load re-price fills or clears them. *}
            <div class="travel-bsidebar-pricetop{if !$tbs.discount_label} travel-is-hidden{/if}" id="travel-price-deal-row"><span class="travel-bsidebar-deal" id="travel-price-deal">{$tbs.discount_label|escape:html}</span></div>

            <div class="travel-bsidebar-pricerow{if !$tbs.old_total} travel-is-hidden{/if}" id="travel-price-old-row">
                <span>{__("travel_core.original_price")}</span>
                <span class="travel-bsidebar-oldprice" id="travel-price-old">{$tbs.old_total nofilter}</span>
            </div>

            <div class="travel-bsidebar-total">
                <span class="travel-price-label">{__("travel_core.total_price")|default:"Total"}<span class="travel-total-delta" data-travel-total-delta aria-hidden="true"></span></span>
                <span class="price-total" id="novoton-total-price">{$tbs.total nofilter}</span>
            </div>

            {if $tbs.per_night && $tbs.nights > 0}
                {capture assign="tbs_pn_nights"}{__("travel_core.n_nights", [$tbs.nights])}{/capture}
                <div class="travel-bsidebar-pernight" id="travel-price-pernight">{capture assign="tbs_pn_price"}<span class="travel-price-pernight__value">{$tbs.per_night|escape:html}</span>{/capture}{__("travel_core.per_night_line", ["[nights]" => $tbs_pn_nights, "[price]" => $tbs_pn_price]) nofilter}</div>
            {/if}

            {* Deposit / balance from the supplier's payment terms, as
               information. Where the provider offers the "Pay in full / Pay a
               deposit" choice (tbs_deposit_addon + tbs_deposit_form, never in
               edit mode), the choice sits in the form instead
               (booking_pay_choice.tpl), with the page's only
               #travel-price-split. novoton's re-price refills either. *}
            {if $tbs_deposit_addon|default:"" && !$is_edit_mode|default:false && fn_travel_core_deposit_offered($tbs_deposit_addon)}{$tbs_ps_form = $tbs_deposit_form|default:""}{else}{$tbs_ps_form = ""}{/if}
            {if !$tbs_ps_form}<div id="travel-price-split">{include file="addons/travel_core/components/booking_payment_split.tpl" ps=$tbs.payment_split|default:[] ps_form=""}</div>{/if}

            <span id="price-unverified-badge" class="travel-price-unverified travel-is-hidden"></span>
            <a href="#" id="refresh-price-link" class="travel-price-refresh travel-is-hidden" onclick="if (window.refreshPrice) { refreshPrice(); } return false;"></a>
        </div>
    </section>

    {* ── 4. Cancellation & payment ─────────────────────────────────────── *}
    {* One timeline for every provider, each from its own API terms
       (TermsTimelineFactory). Hidden until it has content: novoton fills
       #travel-cancel-body with the same partial, server-rendered, after the
       price re-check that already runs on page load. *}
    <section class="travel-bcard travel-bcard--cancel{if !$tbs.cancel_steps && !$tbs.cancel_lines && !$tbs.cancel_full_amount && !$tbs.cancel_free_until && !$tbs.payment_steps && !$tbs.payment_lines} travel-is-hidden{/if}" id="travel-cancel-card">
        {* Folded to its title and one line, what cancelling today costs
           (booking_cancel_preview.tpl); the timeline opens under it. When
           novoton swaps the body in, the new terms bring their own line,
           copied up by booking-conditions.js. *}
        <details class="travel-cancel-fold">
            <summary class="travel-bcard__title">
                <span class="travel-cancel-fold__text">
                    <span>{__("travel_core.cancel_payment_title")}</span>
                    <span id="travel-cancel-preview">{include file="addons/travel_core/components/booking_cancel_preview.tpl" cp=$tbs}</span>
                </span>
                <span class="travel-cancel-fold__chev" aria-hidden="true"></span>
            </summary>
            <div class="travel-bcard__body" id="travel-cancel-body">
                {include file="addons/travel_core/components/booking_terms_timeline.tpl" tt=$tbs tt_show_link=true tt_ids=true}
            </div>
        </details>
    </section>
    </div>

</aside>
{/if}
