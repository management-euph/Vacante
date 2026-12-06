# Feature groups, SEO templates and the Packages tab — plan

Three proposals that make hotels, circuits and packages equals in the admin:
one CS-Cart feature group per product type, SEO templates per product type,
and a read-only "Packages" tab on a hotel's product page like the circuits'
"Circuit" tab. Status: **decided** on 2026-12-06 (§6), except where the SEO
templates live and how they are scoped (§4, open). Step 1, the Packages tab,
is built (§7).

Mockup (the owner's canvas, private until shared):
https://claude.ai/artifact/GXkMKzvt7NESrNfKUqu49r

## 1. What exists today

| Area | Today |
|---|---|
| Hotel features | Settings › Travel Core › "Feature Mapping": 11 selectboxes (`feature_id_*` in `addon.xml`), each listing every CS-Cart feature (`fn_travel_core_get_feature_variants()`), with no grouping. The values, aliases and raw values are on Travel › Feature Mappings › Hotels (`travel_feature_mappings`). |
| Circuit features | Feature Mappings › Circuits (`travel_circuit_features.manage`): `CircuitFeatureConfig`, one JSON document in `?:storage_data` (`travel_core_circuit_features`), with a "Feature group for circuits" filter, 11 facts, transport and month values linked by hand, and "Apply to all circuits" (`CircuitFeatureAssigner`). |
| Package features | Feature Mappings › Packages (`travel_circuit_features.packages`): "Nothing to map for packages yet." |
| Packages | **No product of their own.** Hotels and circuits become CS-Cart products because the suppliers list them (Sphinx `static/hotels`, `static/circuits`), each with its own id. There is no such list of packages: Sphinx lists package routes (`static/package-routes`: a transport, a departure city, a destination, dates and nights), and a package with its price exists only as the answer to a search for a date (`packages/search`). So a package is a way to buy a hotel: a Sphinx or Eurosite hotel product is sold accommodation only, by coach or by plane, "Doar cazare / Cu autocarul / Cu avionul" (board 16.2, `PackageModesProviderInterface`). The data is the saved routes: `?:sphinx_package_routes` (transport, departure id, name, IATA, arrival id, name, IATA, dates, nights), matched to the hotel's destination or a place above it (`PackageDepartures::chain()`), and `?:eurosite_package_routes` (transport, departure city, destination city, zone and country, dates; nights from the add-on's package-nights setting). Offers (price, flights, transfers, services) are asked live when a guest searches and are not saved in the database. Sphinx's `packages_category_id` setting exists, but no package product is ever created. |
| SEO templates | One page per supplier add-on (Eurosite, Novoton, Sphinx), each under its own admin menu, all drawn by Travel Core (`components/seo_templates_page.tpl`, `functions/seo.php`), with a row of links to the other suppliers' pages at the top. Each is stored in `travel_core_seo_<addon>`. Six fields per language. **Hotels only.** A circuit product gets its name and the supplier's summary and description (`CircuitProductFactory`), with no page title, meta description or keywords. Only Sphinx sells circuits; Sphinx and Eurosite sell packages. |
| Circuit tab | `controllers/backend/products.post.php` + `CircuitAdminView` + `hooks/products/tabs_extra.post.tpl`, shown when `TravelProviderRegistry::resolveCircuit()` claims the product. |

## 2. Feature groups (canvas row 1)

- Each Feature Mappings tab gets a **"Feature group for …"** selector. The
  Circuits tab already has one, and the Hotels and Packages tabs get the same.
  Its features come first in every list. The other groups follow, one
  `<optgroup>` each, so a feature shared by two types can still be picked (a
  CS-Cart feature sits in one group only).
- The groups Hotels, Circuits and Packages are created by hand in
  Products › Features (decision 2): the page lists the groups there are and
  creates none.
- A mapped feature outside its tab's group is flagged, with a link to the
  feature in Products › Features, where its group is changed. The page never
  changes a CS-Cart feature itself: moving one changes the group it shows
  under on the storefront and the categories it applies to.
- **The 11 hotel selectboxes move** (decision 1) from the add-on settings to a
  "CS-Cart features for hotel details" card on Feature Mappings › Hotels.
  They keep the same `addons.travel_core.feature_id_*` values, so there is
  nothing to migrate. The settings section becomes a link to the page, and
  the "Choose feature" link under Needs attention, which opens the add-on's
  settings today, points to the card.

## 3. Package features (canvas: Feature Mappings › Packages)

A provider-neutral `PackageFeatureFacts` DTO in Travel Core, built from the
routes that reach the hotel (the `PackageRouteSet` the Packages tab reads).

| Fact | Sphinx | Eurosite | Feature styles |
|---|---|---|---|
| Transport | `transport_type` (flight, bus) | `transport` (plane, bus) | values linked by hand, as for circuits |
| Departure city | `departure_name` | `dep_city_name` | created when missing |
| Nights | route `duration` | the package-nights setting | Number (the shortest) or a list (each) |
| Departure month | `available_dates` from today | `dates_json` from today | months linked by hand, as for circuits |
| Package available | any date ahead | any date ahead | **single checkbox** (yes/no), new for this fact |
| Departure airport | `departure_iata` + name | — | created when missing |
| Arrival airport | `arrival_iata` + name | — | created when missing |

- The writer: `CircuitFeatureAssigner`'s rules generalised (feature style
  decides the shape), plus the single checkbox for "Package available".
- It runs after each package routes sync, from "Apply to all hotels with
  packages", and when a hotel product is created.
- A hotel with no departure ahead gets its package features **cleared**. A
  circuit's unknown fact leaves its feature as it is, but "no route" is a
  known fact.
- Later, once Sphinx's offers are stored every night (decision 5, a read of
  `cache/packages`): price from, airline, transfer included, special deal,
  included services.

## 4. SEO templates (canvas row 2) — open

Today the settings are per supplier, for hotels only: three sets. Two
questions are open (§6, question 3).

**How many template sets.**

| | Sets | For |
|---|---|---|
| A. One per supplier and type (recommended) | 6: Sphinx hotels, circuits, packages; Eurosite hotels, packages; Novoton hotels | Each supplier's data, and so its placeholders, differ (Sphinx has airports, Eurosite has none; only Sphinx has circuits), and wording can differ by supplier. The same wording for two suppliers is typed twice; a "Copy from …" button can fix that later. |
| B. One per type for circuits and packages | 5: the three hotel sets, one circuits set, one packages set | One place to write packages for every supplier; its placeholders are only those every supplier fills. |

**Where they live.**

| | Menu | Fits |
|---|---|---|
| 1. Each supplier's page, with type tabs (recommended) | Unchanged: Sphinx › SEO Templates gets Hotels, Circuits, Packages; Eurosite › SEO Templates gets Hotels, Packages; Novoton stays Hotels. The row of supplier links stays at the top. | A |
| 2. One page, Travel › SEO Templates | One entry, tabs by type, a supplier choice inside each; the three supplier entries open it. | A or B |
| 3. Mixed | Hotels stay on the supplier pages; circuits and packages get one Travel › SEO Templates page. Two places to look. | B |

Whatever is chosen:

- The engine works by template set instead of add-on name (for example
  `sphinx:packages`), each set with its defaults, placeholders, sample and
  bulk fetcher. `fn_travel_core_apply_seo_fields()` and the page functions
  take the set. The hotel sets keep their storage (`travel_core_seo_<addon>`).
- **Circuits**: placeholders from `CircuitPage`, `CircuitDetails` and the
  saved departures (name, days, nights, transport, route, countries,
  departure cities, next departure, months, price from, difficulty, group
  size, stars, tags, id). Applied when `CircuitProductFactory` creates a
  product and with "Apply templates now". An empty Full description keeps the
  supplier's text, as today.
- **Packages**: the **page title, meta description and keywords only**. An
  empty field keeps the hotel's text. Applied after each package routes sync
  to the hotels with a departure ahead. A hotel whose last departure has
  passed gets its Hotels text back. **Name, address and description are never
  touched**: a hotel's link must not change when its routes do.

## 5. The Packages tab (canvas row 3) — built

- Travel Core's: `controllers/backend/products.post.php` resolves the
  product's hotel (`TravelProviderRegistry::resolveProductOwner()`), for a
  product no supplier claims as a circuit, and asks its supplier for the
  routes (`TravelProviderRegistry::packageRoutes()`). `PackageAdminView`
  builds the facts, the routes and the departures by month. The tab is a
  second block in `hooks/products/tabs_extra.post.tpl`
  (`content_travel_packages`). A failure only leaves the tab out, as for the
  Circuit tab.
- The hotel page's contract stays as it is. A package modes provider that
  also implements `PackageRoutesProviderInterface::packageRoutes($hotelId,
  $today)` gets the tab: it returns a `PackageRouteSet` (the places looked
  at, each with how many routes go there; every route, even one whose dates
  have passed; when the routes were last synced). Sphinx
  (`PackageHotelRoutes`: the hotel's destination and each one above it) and
  Eurosite (`PackageHotelRoutes`: the hotel's city) implement it.
- A departure is a transport, a city and a date, as the hotel's page offers
  it: two routes from one city on one date (two stays, or two places) are one
  departure. A route without a stay offers none.
- Shown on every hotel of a supplier that sells packages. One that no route
  reaches, or whose routes have no date ahead, shows "Accommodation only",
  why, and the places looked at. A Novoton hotel gets no tab.
- Differences from the mockup: "Hotel's destination" and "Routes go to" are
  one row, "Places checked", with the number of routes to each place; the
  "Features written" table comes with step 3.
- Later: a "Check offers now" button (one live package search for a date),
  and stored prices once offers are kept.

## 6. Decisions (2026-12-06)

1. The 11 hotel feature selectboxes move from Settings to Feature Mappings ›
   Hotels. **Yes.**
2. The three feature groups are created by hand in Products › Features. The
   page creates none, and links to a feature to change its group (§2).
3. SEO templates: **open.** How many sets and where they live, §4.
   Recommended: one set per supplier and type, on each supplier's page.
4. Packages stay part of the hotel product. **Yes.**
5. Store Sphinx's package offers every night. **Yes** (step 6).

The order of the steps below is agreed.

## 7. Steps

| # | Step | Status |
|---|---|---|
| 1 | Packages tab (read-only): `PackageRoutesProviderInterface` (Sphinx, Eurosite), `PackageRouteSet`, `PackageAdminView`, the tab and its empty state. It comes first because it shows each hotel's real route data before anything is written from it. | built |
| 2 | Feature groups: the group selector on every tab, other groups as optgroups, a link to a feature outside its tab's group, the hotel selectboxes moved out of Settings. | next |
| 3 | Package features: `PackageFeatureFacts`, the writer (single checkbox included), the Packages tab's "Features written" table, Apply, and the run after each routes sync. | agreed |
| 4 | SEO: template sets in the engine, the chosen page layout, the circuits templates. | waits for §4 |
| 5 | SEO: the packages templates (three fields, the hotel's text as fallback, reverted when routes end). | waits for §4 |
| 6 | Stored Sphinx package offers (nightly), then the price, airline and transfer features and placeholders. | agreed |
