# Hotel page — Design A: development plan

Status: **in progress** (started 25 Oct 2026). The owner approved Design A for
development. The source of truth for the layout is the Design A mockup board
(14 frames) and the written proposal on the design canvas; this file records
the decisions and the order of work so any session can pick it up.

## How the owner switches designs

Each design is a CS-Cart **product template**. CS-Cart lists every
`blocks/product_templates/<file>.tpl` in *Settings → Appearance → Product
detailed page view* (store default) and in each product's *Product details
view* field, labelled by the bare lang var named after the file (see
`DesignAProductTemplateTest`).

| Template file | Label | What it is |
| --- | --- | --- |
| `travelcore_design_a.tpl` | Travel Core · Design A | the hotel page (this plan) |
| (later) `travelcore_design_b.tpl` | Travel Core · Design B | not started |

**Dec 2026: Design A is the only hotel page.** The classic "Travel Core
Template" (`travelcore_template.tpl`) was removed with its styles and labels.
Wherever a store had chosen it (a product, a category, the Appearance
default, per storefront too) it moves to Design A once, from any page
(`Install\ClassicTemplateRetirement`, run from `init.php`,
`ClassicTemplateRetirementTest`).

The results inside the page (rooms and prices) follow the template: the
page's booking engine asks the supplier search with design=a and moves the
answer under its search bar. Novoton has no results page of its own any
more: a hotel search without design=a has no page (no redirect for old
links), and its old cards, multi-room grid (`multiroom-booking.js`) and
terms pop-up (`search-results.js`) are gone (`DesignAResultsWiringTest`).

**Dec 2026: the same for Sphinx and Eurosite.** Until then they showed the
cards for a one-room search only and kept their own results page for
several rooms. Now every number of rooms gets the room cards: one offer
books the whole party, a card per combination of rooms ("2 × Double Room",
"Double Room + Family Room", `Results\RoomSet`), each room listed with its
guests, the count reading "combinații de camere". A search without design=a
has no page, the poll (Sphinx `search_poll`) and the terms (`offer_terms`)
answer the cards only, and the ways back (an offer that is gone, a child's
age corrected at booking, a request to hear about alternatives) lead to the
hotel page with the stay on it (Sphinx `Services\HotelPageUrl`). Gone with
the pages: Sphinx's offer cards, their poll script and terms pop-up
(`search-results.js` now only shows the no-results block, with the nearby
dates, when a live search ends empty), `OfferLocation`, `TermsDebug`;
Eurosite's offer list and terms pop-up script; travel_core's inline booking
engine renderer (`fn_travel_core_render_booking_engine`) and
`Helpers\LocationLine`; the old results styles in `search-results.css`
(`SearchResultsCssTest` checks every class it still styles is drawn
somewhere). Each add-on's `DesignAResultsWiringTest` pins it. The labels
only those pages used (55, plus the classic page's two) are gone from the
language files and leave each store's database once, at its next admin
visit (`Install\RetiredLabels`, `RetiredLabelsTest`): the language seeders
only add and update.

## What Design A is (from the mockups)

1. **First visit, no dates** — title row: hotel name, stars, location line with
   "Vezi pe hartă" (a link to the Google Maps pin, `HotelMapUrl`), and on the
   right an indicative "de la X € / noapte" (only when a reliable per-night
   figure exists) plus an outline "Alege datele" button. Gallery mosaic
   60/40 (one large photo, smaller ones beside it, "+N fotografii"), opening
   the theme's image previewer. Height `clamp(400px, 100vh - 270px, 480px)` on
   short laptop screens (`max-height: 720px`), 480px otherwise.
2. **Yellow one-line search bar directly under the gallery**: dates, guests,
   primary button "Vezi prețurile". No short description, no rooms section
   before dates are chosen, no price/reserve column next to the gallery.
3. **Results on the same page, under the bar, above the tabs** (where the
   inline search already inserts them).
4. **Real CS-Cart product tabs**, kept as the theme's strip; their panels
   show one under another, each under its tab's title (11 Nov 2026).
5. **Sticky header on two lines** (11 Nov 2026, replacing the compact
   "Rezumatul căutării" bar): line 1 once the hero has scrolled off (name,
   "5 ★", map pin, "Alege datele" / "Alege cameră", favourites heart), line 2
   the product's tabs once the page's strip has gone under it.
6. **Room-first results** — the owner's board 13b (29 Oct 2026), which
   replaced the first cards (rate rows per meal group, R1–R3, best 4):
   one card per room type on three columns from 1101 px — the room | its
   meal options and what they share | the "till" — two on a tablet (the
   till under the options), one on a phone (the till pinned to the bottom
   while the card's options are in view).
   - The room: "Cel mai mic preț" on the cheapest room; the title names the
     difference ("Cameră Dublă Deluxe, fără balcon") with the supplier's
     room code under it in 12 px grey (IdRoom; none for a numeric code);
     status pills (green "Confirmare imediată", red "Ultima cameră
     disponibilă", amber "Doar N camere disponibile", grey "N camere
     disponibile", blue "La cerere"); capacity in words ("Max. 3
     persoane"); facilities, six then "Toate dotările (+N)".
   - Options: one per meal plan and terms, a radio each (the cheapest
     chosen; "Alege masa" only for screen readers); one meal plan = the
     same block, a blue tick, a white row. The same meal on the same terms
     from two packages shows once, its cheapest. What every option shares
     is said once under them (the package with its Early Booking as one
     unit, the cancellation, the payment, the terms link); what differs
     stays on its option. Package names wrap at 1.45 line height.
   - The till: the chosen meal, "Total · N nopți · N adulți", the struck
     price with its "−12%" badge (an empty line of the same height without
     one), the total in 28 px, per night, "Rezervă" (48 px) and one line
     under it: "Nu plătești încă", or on request "Răspuns în max. 48 h" with
     an ⓘ that opens, on click or tap, how a request works. The total fades
     in when the meal changes (never on load), said by a live line. The
     Early Booking line says until when and how much: "Early Booking până
     la 31 oct. · economisești 115 €"; the percent only on the badge.
   - The meal filter only with 2+ meal plans, each with its room types
     "(7)" and lowest price, the active one solid navy; it shows the rooms
     that have the meal and chooses it in them. Chips only when they split
     the options: free cancellation, instant confirmation (no "Oferte
     speciale": the owner dropped it, 29 Oct 2026). The first 4 room types, then "Vezi toate cele N tipuri de
     cameră" and "Încă K: …, de la X €". The footnote names the discount the
     struck price leaves out.
7. **Multi-room** — a tab per room, "Mergi la Camera N", the final
   "Rezervă N camere · total"; a quota shortage note with alternatives.
8. **Phone** — the same information model stacked (390px frames).

## Phases (one pull request each, from `claude/focused-johnson-krch9q`)

1. **Page shell** — the new product template and its label; title row;
   gallery mosaic; the bar mount under the gallery; tabs below with
   Descriere first; the compact sticky bar; phone CSS. Results still use the
   current markup inside the new page.
2. **Search bar** — a `bar` variant of the React booking engine (one line,
   yellow), "Vezi prețurile", calendar popup with prices, "Alege datele"
   opens the calendar.
3. **Room-first results** — a shared results view model in travel_core
   (room card, rate row, meal plans, payment line, cancellation, status) and
   one shared Smarty component with rules R1–R3 and the best-4 collapse.
4. **Supplier mappers** — Novoton first, then Sphinx (streamed rows, terms
   loaded on demand, one room per booking), then Eurosite (whole-group
   offers, 30% / 100% payment choice).
5. **Multi-room in Design A** — tabs per room, totals, quota shortage.
6. **Store fixes found by the design work**
   - Sphinx books one room (`'num_rooms' => 1`) but `ProviderRoomLimit` sets
     no limit for it, so the guest picker offers 12 rooms.
   - `DepositPolicy` covers Novoton and Sphinx only; Eurosite's 30% / 70% rule
     is admin text.
   - Status wording: the booking sidebar says "Disponibil" where the page
     says "Confirmare imediată".
   - Product tabs: arrow-key navigation (roving tabindex).

Customer-facing text never names a supplier, a supplier price, commission or
an internal code.

## Working rules for this plan

- Edit `design/themes/responsive/...` and run `composer mirror` for the
  `nova_theme` copy (production runs `nova_theme`; `ThemeMirrorTest`).
- React changes: edit `addon-travel-core/react-src/src`, rebuild with
  `npm run build` there; the committed bundles in
  `addon-travel-core/js/addons/travel_core/` are the artifact.
- Before each push: `composer stan`, `composer fix:dry`, `composer rector:dry`,
  the travel_core PHPUnit suite (plus any supplier suite touched), and
  `npx eslint .`.
- Commit and push after every working step, so no work exists only in a
  session.

## Progress log

- 25 Oct 2026 — plan written; branch restarted from `main` after #80 merged.
  Supplier data maps saved in `hotel-page-design-a-supplier-map.md`.
- 25 Oct 2026 — **phase 1 (page shell) done**:
  - `blocks/product_templates/travelcore_design_a.tpl` (both themes), label
    "Travel Core · Design A"; `css/addons/travel_core/design-a.css` (every
    rule under `.travel-pdpa`); `js/addons/travel_core/pdp-design-a.js`.
  - Title row with stars (`travel_pdp_stars`, assigned in
    `dispatch_before_display`), location + "Vezi pe hartă", wishlist/compare,
    "Alege datele" (opens the calendar); the "de la X € / noapte" slot
    renders when `travel_pdp_from_price` is assigned (not yet — phase 1b).
  - Photo mosaic 60/40 opening the theme previewer through the hidden stock
    gallery; phone: one photo with "1 / N".
  - Bar and inline results under the photos, above the tabs (existing
    mount hooks). Nothing under the bar: the owner had the two facts that
    sat there ("Confirmare imediată pentru camerele disponibile", "Prețul
    total, cu masa inclusă, înainte să rezervi") removed on 25 Oct 2026.
  - Compact search summary after a search ("Rezumatul căutării").
  - Photo height `clamp(320px, 100vh - 330px, 480px)`.
  - Verified by compiling/rendering with Smarty 5.8 and the real CSS/JS:
    bar ends at 748px of 900, 586px of 657; tests:
    `DesignAProductTemplateTest`, `tests/js/pdp-design-a.test.mjs`.
  - **To check on the dev store**: the previewer opens from the mosaic
    (it relies on the theme's `a.cm-image-previewer` links), wishlist /
    compare buttons in the title row, a theme sticky header vs the compact
    summary (fixed at the top).
- 25 Oct 2026 — **phase 1b (indicative price) done**: travel_core
  `Contracts\IndicativePriceSourceInterface` +
  `TravelProviderRegistry::setIndicativePriceSource()` /
  `indicativeNightlyPrice()`; sources `NovotonIndicativePrice`,
  `SphinxIndicativePrice` (the calendar_prices cron now stores the nights it
  priced under `sphinx_calendar_prices_nights`), `EurositeIndicativePrice`;
  `travel_pdp_from_price` is formatted by `MoneyFormatter::forStore(true)`.
- 25 Oct 2026 — **phase 2 (search bar) done**: the engine detects a Design A
  page (`[data-travel-design="a"]`) and asks `booking_config` with
  `design=a`, which adds per-night calendar prices (two adults, shopper's
  currency) from `IndicativePriceSourceInterface::nightlyCalendar()` and the
  bar's texts. Split Check-in / Check-out fields, "Turiști", "Vezi
  prețurile"; calendar (`variant="a"`): stay header with nights, legend,
  "Schimbă turiștii", "Șterge datele", its own search button; opening from
  Check-out moves only the check-out; the check-out day shows no price.
  Shared calendar fixes: even day columns, full-width phone calendar.
  `TRAVEL_CACHE_VER` 9. Test: `DesignASearchBarTest`.
- 25 Oct 2026 — **first look on a real CS-Cart store** (owner's screenshot):
  the theme lays out the stock `ty-product-block__wrapper` children side by
  side, so the title row sat next to the photos → Design A's wrapper is now
  `travel-pdpa__wrapper` and stacks its rows; the theme's image rules kept
  the large photo at its own proportions → every photo fills its tile
  (`!important`, the tile is the frame); the header feature list under the
  name is gone. Location line printed once (capture `travel_pdp_design`).
- 26 Oct 2026 — **checked against the store's own files** (export of
  `docker/fullstore/export-theme.sh`: CS-Cart 4.21.2, Nova Theme, product 433,
  a Eurosite hotel): the fixes above hold with the real CSS (title row full
  width, photos fill their tiles). The theme's header and breadcrumbs take
  244px, so `pdp-design-a.js` now sizes the photos to keep the bar on the
  first screen (240–480px). Phones: the price beside wishlist/compare,
  "Alege datele" full width. The stock gallery's links carry
  `cm-image-previewer` (Swiper previewer), as the mosaic expects. The
  Eurosite search for 2–8 Nov returned no offers (out of season), so the
  room cards still need an export with offers.
- 26 Oct 2026 — **white bands beside the photos** (owner's screenshots of
  two hotels): CS-Cart never enlarges a photo into a thumbnail; asked for
  1200px of a 1024px photo (hotel 433's photos are all 1024 wide) it centres
  the photo on a 1200px canvas in the thumbnail background colour (white),
  and small tiles asked 600px of narrower photos got white edges. Each tile
  now asks at most the photo's own width (`image_x`), so every thumbnail is
  photo edge to edge. A photo too small for its tile (filling it would
  enlarge it more than 1.5×) or too tall for it (filling would crop away
  more than half) shows whole, at most 1.5× its size, over a blurred copy of
  itself (`pdp-design-a.js`, `.travel-pdpa-gallery__tile--whole`).
- 26 Oct 2026 — **phase 3 (room-first results) and the Novoton mapper
  (phase 4, first supplier) done**, checked with the store's export of
  Admiral (hotel 476, product 292, 10–17 Jul 2027: eight room types with one
  rate each, all Ultra All Inclusive, Early Booking −30%, free cancellation
  until 30 Jun 2027 — the board's one-meal-plan case):
  - travel_core `Results\RateOffer` (what a supplier hands over per rate:
    customer-facing text, primary-currency totals, ISO dates) and
    `Results\RoomResultsBuilder` (the room cards by the board's rules: the
    meal strip only with 2+ meal plans, one meal plan said once in the fact
    line, chips only when they split the list, what a room's rates share
    said once, the best 4 per room, above 12 rates the other rooms collapsed
    to their cheapest; the room's cheapest rate has the filled button);
    `Results\DesignA` (design=a, the store's builder).
  - `components/design_a_results.tpl` with `_room`, `_rate`, `_payment`,
    `_terms` (structured terms as the booking sidebar's timeline,
    `booking_terms_timeline.tpl`) and `_icon`; CSS `design-a.css` #60
    (desktop, ≤1100px, phones); `pdp-design-a.js` filters by meal plan and
    chips, sorts the rooms, opens "see all"; 61 texts in en / ro with the
    three Romanian plural forms (`RoomResultsBuilder::form()`).
  - The engine sends design=a with the inline search (`TRAVEL_CACHE_VER`
    10). Novoton's search builds the cards from the same rows for a
    one-room search (`DesignARates`: the room's name without its code and
    what sets it apart from the code's words, "DBL 2+0 DELUXE NO BALCONY" →
    "Cameră Dublă · Deluxe · fără balcon"; Novoton's meal texts; the
    sidebar's discount rules; quota 0 = on request; the booking link field
    for field). Several rooms keep today's selection until phase 5.
  - On the exported page with the store's CSS: the engine asks design=a, the
    cards land under the bar, no overflow at 1440 or 390 px.
- 29 Oct 2026 — **board 13b in the store, for all three suppliers**:
  - travel_core: `RoomResultsBuilder` rebuilt for 13b (options per meal plan
    and terms, the dominance rule, shared vs per-option facts, rooms-left
    tiers, first 4 room types + hint, stable keys); `RateOffer` gains the
    room title / code / capacity, the package, the discount's last day,
    free cancellation without a day, a terms URL and a payment text;
    `Results\MealRank` ranks meal names (en / ro). Templates
    `design_a_room` / `_option` / `_till` / `_package` / `_cancel` /
    `_payment` / `_terms` / `_icon` (`_rate` gone); CSS #60 rewritten;
    `pdp-design-a.js`: radios switch the till, filters choose the meal, the
    ⓘ toggletip, terms fetched as JSON `{sections}` when first opened, live
    results (`data-travel-live`) swapped in with the guest's choices kept.
    43 new texts, 17 old ones gone.
  - Novoton: the title from the code's tier and features, IdRoom, capacity
    from the occupancy, the package, "Early Booking" with its EBToDate (now
    read by `SearchService`), the hotel's room facilities.
  - Eurosite: `Services\DesignARates` (one room at one meal plan per offer,
    the cart line's price, PriceNoRedd struck with the offer's text, IM /
    OR, stop sale left out, the admin's payment line); `offer_terms`
    design=a.
  - Sphinx: `Services\DesignARates` from the flat rows (marketing price
    struck, labels, `is_free`, on request); the poll's slim rows carry the
    new fields; cached / finished searches render the cards at once, a
    running one a live container fed by `search_poll` design=a
    (`{html, done, cursor}`); `offer_terms` design=a.
  - The title row shows the hotel's product code: "COD: NVT476" between
    the location and "Vezi pe hartă".
  - Checked by rendering the real templates with Smarty 5 and the store's
    CSS / JS in Chromium at 1440, 1000 and 390 px (three columns, two, one
    with the sticky till) and driving them (radios, filters, chips, sort,
    see-all, ⓘ, terms on demand); suites: travel_core 923, Novoton 1031,
    Sphinx 627, Eurosite 319 PHPUnit tests, 304 vitest tests.
  - **To check on the dev store**: a Sphinx search on a Design A page end to
    end (the live cards, `$view->fetch` from the poll), Eurosite and Sphinx
    terms on demand against the live APIs, the phone's sticky till under
    the theme's own sticky elements.
- 29 Oct 2026 — the owner dropped the "Oferte speciale" chip (the struck
  price and its badge already say it); Qodana's three "redundant character
  escape" warnings in `pdp-design-a.js` fixed.
- 1 Nov 2026 — **phase 5, step 5a: several rooms in Design A (boards
  13c), Novoton** — committed on the branch, no pull request yet:
  - travel_core `Results\RoomGroupsBuilder`: the rooms searched grouped by
    their guests (same adults, same children's ages), one tab per group
    ("Camerele 1–8 · 2 adulți"), each group's 13b cards priced for its
    guests and keyed per group; every till counts the group's rooms (at
    most the rooms left of the type) with its totals. `RateOffer::roomData`
    (the entry the booking posts per room), `MoneyFormatter::scriptFormat()`
    (the page's prices in the shopper's currency format).
  - `components/design_a_groups.tpl` (tabs, panels, the sticky bar, the GET
    form to today's booking form) and the till's group mode (room counter,
    "Alege pentru 8 camere"); CSS #61; `pdp-design-a-rooms.js`: choices per
    group, availability shared across groups (`quota`), the next group
    opened, "Anulează" instead of a confirmation, the amber partial state,
    the closest type suggested (same meal, enough rooms, the difference
    shown, never applied by itself), "Mergi la …" only when the next rooms
    are not the ones open, "Vezi alegerile", the mixed label "Rezervă 7
    camere · cere 1". 67 texts en / ro.
  - Novoton: the multi-room search asks once per distinct occupancy (twelve
    rooms of three kinds = three requests) and now reads the hotel's quota,
    so several rooms get "rooms left" and on request like one room;
    `DesignARates::groups()` / `bookForm()` / `everyRoomPriced()`; the
    search shows the groups when every room searched has rates (else
    today's selection says which has none). add_to_cart books as many rooms
    as the search offers (`ProviderRoomLimit`, 12): it refused more than 5.
  - Suites: travel_core 1024, Novoton 1166 PHPUnit tests, 313 vitest tests.
  - **Before phase 5's pull request**: the split booking the owner chose —
    the instantly confirmed rooms booked now, the on-request rooms
    requested apart (done 1 Nov 2026, below). Then per-room
    mode ("Aleg fiecare cameră separat"); Eurosite's whole-group offer
    (13c.3); the choices kept when the page reloads. (Each room's entry
    carries its board's supplement, `ext_board_id`, since #113 merged.)
  - The reservation of several rooms, by Novoton's documented example (two
    "DBL 2+1" of SLAVEY **** in one hotel_res_RQ): every room of the same
    hotel, package and stay goes in one request, the package compared as
    `RoomOfferRows` compares it, so a "+BEACH" a link returned as " BEACH"
    no longer splits the booking into two reservations; a request mixing
    them is refused before sending. IdRoom keeps its "+" (the form post
    sends it as the example's "%2b"; a literal "%2b" matches no room, read
    with room_price). The guest's "Customer's notes" from checkout are each
    room's Remark. Guest names, holders, remarks and comments go to Novoton
    without diacritics, Cyrillic in Bulgarian transliteration
    (`Api\RequestText`; every request is declared windows-1251, which has
    no Romanian letters); the booking keeps them as typed. Separate bookings
    in one order stay separate requests (the owner's call).
  - **To check on the dev store**: a 6–12-room Novoton booking end to end
    (booking form, add_to_cart, checkout) — no real reservation can be
    sent from the session.
- 1 Nov 2026 — **phase 5, the split booking, step 1 (Novoton's side)**:
  add_to_cart reads the hotel's quota for a booking of several rooms
  (`RoomsQuote` with the availability client, `RoomAvailability`; cached
  3 minutes after the search) and marks each room `on_request`: with N
  left of a type, its first N rooms are confirmed at once. At the order,
  the rooms on request go in a hotel_res_RQ of their own, after the rooms
  confirmed at once (`BookingRoomAssembler`), so Novoton confirms those
  at once (OK) and asks the hotel only for the others (ASK, followed by
  `AskBookingPoller`, alternatives on RQ). One room, or a quota that
  cannot be read: one reservation, as before.
  - **What the guest pays (the owner's call, 1 Nov 2026)**: checkout
    charges every room in full, those on request too, a single room on
    request as well. By card the guest pays when booking and the rooms the
    hotel does not confirm are refunded; by bank transfer (which takes
    days) the guest is told when the hotel confirms and pays then, or not
    if it refuses. The texts say so: the payment line of a rate on request
    ("Cu cardul acum (returnat dacă nu se confirmă) sau prin transfer,
    după confirmare"), the steps of a request, and the bar's total with
    the share on request ("din care … la cerere"), no longer "Nu plătești
    nimic până confirmă hotelul" or "acum … · restul după confirmare". The
    rooms on request have their own booking record (G2), whose status and
    price say what to refund or collect. When the hotel answers
    (`AskBookingPoller`, `RequestAnswerMail`): confirmed, the guest is
    emailed (the rooms, their price, the order; an unpaid order can be paid
    by bank transfer now); refused or cancelled, also as soon as sent, the
    store is emailed what to refund (paid order) or not to collect (unpaid).
- 1 Nov 2026 — **phase 5, "Aleg fiecare cameră separat" (board 13c.9)**
  and a Smarty 5 fix:
  - The hotel page with several rooms died at compile time ("illegal
    value … for "scope" attribute"): `design_a_groups.tpl` passed a
    group's id suffix to `design_a_results.tpl` as `scope`, an `{include}`
    attribute Smarty 5 keeps for a variable scope. It is `id_suffix` now,
    and `scripts/compile-templates.php` (`composer templates`, a CI job,
    the grumphp hook) compiles every add-on template with Smarty 5, as the
    store does: the old include fails it with the store's own error.
  - Room by room: a group of several rooms gets "Aleg fiecare cameră
    separat" in its head; it opens a strip of the group's rooms (one tab
    each, arrows when they do not fit, arrow keys), the room open named
    over the cards ("Camera 3 · 2 adulți") and tills without a count that
    choose for that room ("Alege pentru Camera 3"); a choice opens the next
    room still to choose, then the next group. The group's tab says
    "Alegi acum · 2 din 8", each room's tab its price once chosen, the bar
    one line per room ("Camera 2: … · 660 €", "Schimbă" opens that room),
    the booking posts each room with what was chosen for it. Switching
    keeps what is chosen: each choice of the group becomes one per room;
    "Aleg pentru tot grupul" makes the rooms chosen alike one choice again
    (a group's rooms have the same guests, so which room takes which
    number does not matter). The room open is named "Camera N · guests",
    not the board's "Camera 3 din 8": past the first group a room's number
    is not its place in the group (Camera 9 of 2).
  - The bar: "Mergi la …" only when the next rooms to choose are not the
    open ones (it showed the next group while the open group still had
    rooms to choose; board 13c.7); on a phone its buttons wrap to a line
    of their own (the bar scrolled the page sideways at 390 px).
  - From the owner's UX review (1 Nov 2026): past two lines of choices the
    bar folds them behind "Vezi alegerile (N)" on a computer too (a 12-room
    booking made it ≈230 px high; now 78 px), the phone's bar is the board's
    13c.10 shape (the progress and the total on one line, the buttons
    under them); the ⓘ of a room on request ("Cum funcționează cererea")
    opens above its button when the bar or the window's bottom would cover
    it, and sits over the bar if they meet.
- 1 Nov 2026 — **cancellation and payment terms (board 14, v2)**, from
  the owner's Novoton example (Admiral, 9-16 Nov: free until 4 Nov, 2
  nights 5-8 Nov, 100% from 9 Nov) and UX review:
  - A Novoton `tillDate` holds until 23:59 that day, Bulgarian time, the
    same as Romania's (owner): the card says "Anulare gratuită până pe 4
    nov. 2026, ora 23:59", "… până mâine (4 nov. 2026), ora 23:59" the day
    before and "Anulare gratuită până azi la ora 23:59" on the day; the
    list says it once under the periods ("Termenele țin până la ora 23:59
    a zilei scrise, ora României."). The last period runs on through the
    arrival and no-show ("Din 9 nov. 2026 (ziua sosirii) și la
    neprezentare"). `TermsTimelineFactory::cancellation()` takes these as
    `$meta` (cutoff, check_in, night_shares): a provider without them shows
    the steps as before.
  - Past the free days the card says what cancelling costs today ("Anularea
    costă 220,00 € de azi (primele 2 nopți)") and the till warns over the
    button ("Fără anulare gratuită de azi."; "Nerambursabil: dacă anulezi,
    nu primești banii înapoi."), on a line of its own when the till is a row.
  - "2 nopți" is the stay's first two nights at their own season's price:
    priceinfo (`NightShares`) rebuilds the quote (785 € = 7 × 110 € + a
    15 € handling fee, within 1 €, as the admin's price comparison checks)
    and gives each night's share of the price, the per-stay fees left out:
    220,00 €, not 224,29 €; 28 Nov - 5 Dec (two seasons) 220 €, not
    235,71 €. Shares, so the same list holds in lei, with the commission,
    and for a cart line of several rooms (each room weighed by its price,
    stored on the line by `add_to_cart`). When priceinfo does not rebuild
    the quote (or prices a board with a supplement) the amount is the
    average night, marked "≈" ("2 nopți la prețul mediu"). Open with
    Novoton: are they the first N nights, and is the handling fee part of
    the penalty (assumed: yes, no).
  - "Condiții de plată și anulare": one list (each period's dates, what it
    costs, the amount on the right), the link's chevron turns; on a phone
    a bottom sheet with its title, × and "Rezervă · 785,00 €" at its foot
    (Escape and the backdrop close it; the page under it does not scroll).
  - No payment method is named in the terms (owner: there may be others):
    the on-request lines say any sum paid is returned, not how.
  - The booking form's re-check, the cart and order cards show the same
    list (deadline hour, arrival, exact nights); an order whose stay began
    names no "today" in the admin's schedule.
- 11 Nov 2026 — **sticky header on two lines (#40)**, the owner's mockup
  ("Sticky bar mockup", desktop frames and anatomy board) for hotels,
  packages and circuits; it replaces the compact search summary:
  - Line 1 slides down only once the whole hero has scrolled off (title
    row, photos, booking box with its departure chips or an open calendar):
    the name (cut with "…" past 640 px or the room left; hover or keyboard
    focus shows it whole with the address; a click goes back to the top),
    "5 ★" (a circuit: its length), the title row's map pin (Google Maps in a
    new tab), the button and a red heart.
  - The button: "Alege datele" / "Check availability" before a search ("Alege
    data plecării" for a circuit or a package by coach or plane), "Alege
    cameră" / "Select a room" once rooms show; only while what it leads to
    (the booking box, the rooms) is off screen. The heart clicks the title
    row's wishlist button (no heart without one) and fills.
  - Line 2 docks under line 1 once the page's tab strip has gone under the
    header (line 2 covers it whole): the product's CS-Cart tabs (popup tabs
    and tabs loaded on demand excluded), following the section
    across the middle of the screen; a clicked tab holds until the page
    moves on. The tabs' panels now show one under another, each under its
    tab's title (`travel-pdpa--stacked`); a click on the page's strip
    scrolls instead of switching; phones keep the strip (the theme's
    accordion is opted out).
  - Every scroll the page makes stops under the header (8 px gap): tabs,
    "Alege cameră", the circuit menu, the several rooms' "see the room
    types", the package and circuit bars' offers.
  - Phones get the same two lines, shorter (52 + 44 px), line 2 scrolling
    sideways with fading edges.
  - Tests: `tests/js/pdp-design-a.test.mjs` (what shows when, where scrolls
    stop, the page wiring), `DesignAProductTemplateTest`.
  - **To check on the dev store**: a theme sticky header (the header is
    fixed at the top, z-index 990, under the booking popups); the store's
    "Product details in tab" setting must be on (without a tab strip there
    is no line 2); the heart cannot show a hotel saved on an earlier visit
    (the store's wishlist button keeps no such state either).
- 12 Nov 2026 — **sticky header, after a review** (six lenses: the header's
  logic, CS-Cart, the booking engine, layout and accessibility, template and
  tests, the owner's brief; each fix checked in Chromium on the real CSS
  and JS):
  - Scrolls the page does not make itself stop under the header too: the
    script gives the root a `scroll-padding-top` of what the header covers
    (focus moving by keyboard, #links, paging) and CS-Cart the same offset
    for `$.scrollToElm` (a "N reviews" link to its tab, a form's first
    error); the per-element scroll margins went.
  - "Alege datele" opens the calendar first and scrolls once the calendar
    has taken the focus: its focus trap used to cut the scroll short and
    leave "Vezi prețurile" below the fold. After an inline search the
    results come into view again once the engine's "searching" row has gone
    (the engine measures with it, so line 1 used to cover the results'
    heading and meal filter), unless the visitor has scrolled meanwhile.
  - The focus follows: a tab to its section's title, "Alege cameră" to the
    room, the name to the page title.
  - A link to a tab (`selected_section`, `#tab`) opens on that section; a
    click on the page's strip goes on to CS-Cart (its dropdowns close) and
    the theme switches tabs unseen; Sphinx's placeholders are not rooms.
  - A clicked tab lets go once its scroll is cut short and idle, not on a
    touch or a sideways wheel on line 2; line 2's fades follow a rotation.
  - Short windows (a phone held sideways, a zoomed page): no line 2 under
    480 px of height, no header under 300 px. Phones under 390 px drop the
    stars (a circuit's length), under 360 px the pin; nothing overlaps and
    the name keeps a few letters.
  - The name's tooltip can be hovered and Esc closes it (WCAG 1.4.13);
    forced colours outline the active tab and keep the pin.
  - "Alege cameră" on a package or circuit brings the flight (or coach)
    into view above its rooms, or, with several that day, the rooms' note;
    Novoton's "Hotel Prices" tab (a pointer back to the search form) is off
    line 2 and the strip; the name's tooltip adds a circuit's length,
    transport and departure city, and screen readers hear the name once.
  - Open: the page's own tab strip keeps the theme's look (the mockup drew
    it as the navy band); to restyle it as the band if the owner wants.
- Next: the combined list of several rooms' terms in the bar (board 14.5);
  Novoton rows through `RoomOfferRows`;
  the title row's after-search state ("10–17 iul. · de la 1.485 €", "Vezi
  camerele"); the room facts the board shows beyond capacity (area, bed)
  once a source exists.
