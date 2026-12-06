# Feature groups, SEO templates and the Packages tab — plan

Three proposals that make hotels, circuits and packages equals in the admin:
one CS-Cart feature group per product type, SEO templates per product type,
and a read-only "Packages" tab on a hotel's product page like the circuits'
"Circuit" tab. Status: **proposed**. Nothing is built until the decisions in
§6 are taken.

Mockup (the owner's canvas, private until shared):
https://claude.ai/artifact/GXkMKzvt7NESrNfKUqu49r

## 1. What exists today

| Area | Today |
|---|---|
| Hotel features | Settings › Travel Core › "Feature Mapping": 11 selectboxes (`feature_id_*` in `addon.xml`), each listing every CS-Cart feature (`fn_travel_core_get_feature_variants()`), with no grouping. The values, aliases and raw values are on Travel › Feature Mappings › Hotels (`travel_feature_mappings`). |
| Circuit features | Feature Mappings › Circuits (`travel_circuit_features.manage`): `CircuitFeatureConfig`, one JSON document in `?:storage_data` (`travel_core_circuit_features`), with a "Feature group for circuits" filter, 11 facts, transport and month values linked by hand, and "Apply to all circuits" (`CircuitFeatureAssigner`). |
| Package features | Feature Mappings › Packages (`travel_circuit_features.packages`): "Nothing to map for packages yet." |
| Packages | **No product of their own.** A Sphinx or Eurosite hotel product is sold accommodation only, by coach or by plane: "Doar cazare / Cu autocarul / Cu avionul" (board 16.2, `PackageModesProviderInterface`). The data is the saved routes: `?:sphinx_package_routes` (transport, departure id, name, IATA, arrival id, name, IATA, dates, nights), matched to the hotel's destination or a place above it (`PackageDepartures::chain()`), and `?:eurosite_package_routes` (transport, departure city, destination city, zone and country, dates; nights from the add-on's package-nights setting). Offers (price, flights, transfers, services) are asked live when a guest searches (Sphinx `packages/search`) and are not saved in the database. Sphinx's `packages_category_id` setting exists, but no package product is ever created. |
| SEO templates | One page per supplier add-on (Eurosite, Novoton, Sphinx), all drawn by Travel Core (`components/seo_templates_page.tpl`, `functions/seo.php`), each stored in `travel_core_seo_<addon>`. Six fields per language. **Hotels only.** A circuit product gets its name and the supplier's summary and description (`CircuitProductFactory`), with no page title, meta description or keywords. |
| Circuit tab | `controllers/backend/products.post.php` + `CircuitAdminView` + `hooks/products/tabs_extra.post.tpl`, shown when `TravelProviderRegistry::resolveCircuit()` claims the product. |

## 2. Feature groups (canvas row 1)

- Each Feature Mappings tab gets a **"Feature group for …"** selector. The
  Circuits tab already has one, and the Hotels and Packages tabs get the same.
  Its features come first in every list. The other groups follow, one
  `<optgroup>` each, so a feature shared by two types can still be picked (a
  CS-Cart feature sits in one group only).
- **"Create the missing groups"** makes the CS-Cart feature groups
  (`feature_type = 'G'`) Hotels, Circuits and Packages when they are missing,
  and selects each in its tab.
- A mapped feature outside its tab's group is flagged, with **"Move to
  <group>"**. Moving a feature changes the group it shows under on the
  storefront and the categories it applies to, so it only happens on click.
  Nothing is ever moved automatically.
- **The 11 hotel selectboxes move** from the add-on settings to a "CS-Cart
  features for hotel details" card on Feature Mappings › Hotels. They keep
  the same `addons.travel_core.feature_id_*` values, so there is nothing to
  migrate. The settings section becomes a link to the page, and the "Choose
  feature" link under Needs attention, which opens the add-on's settings
  today, points to the card.

## 3. Package features (canvas: Feature Mappings › Packages)

A provider-neutral `PackageFeatureFacts` DTO in Travel Core. Each supplier
builds it from the routes that reach the hotel.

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
- Later, once offers are stored (a nightly read of Sphinx's
  `cache/packages`): price from, airline, transfer included, special deal,
  included services.

## 4. SEO templates (canvas row 2)

- **One page, Travel › SEO Templates**, with the tabs Hotels, Circuits and
  Packages. The Hotels tab keeps today's three pages as supplier pills, and
  their storage (`travel_core_seo_<addon>`) is unchanged. The three supplier
  menu entries redirect to it.
- The engine works by template set instead of add-on name: `hotels:<addon>`,
  `circuits`, `packages`. Each set has its defaults, placeholders, sample and
  bulk fetcher. `fn_travel_core_apply_seo_fields()` and the page functions
  take the set.
- **Circuits**: one set for every supplier (`travel_core_seo_circuits`), with
  placeholders from `CircuitPage`, `CircuitDetails` and the saved departures
  (name, days, nights, transport, route, countries, departure cities, next
  departure, months, price from, difficulty, group size, stars, tags, id).
  It is applied when `CircuitProductFactory` creates a product and with
  "Apply templates now". An empty Full description keeps the supplier's text,
  as today.
- **Packages**: one set (`travel_core_seo_packages`) for the **page title,
  meta description and keywords only**. An empty field keeps the hotel's
  text. It is applied after each package routes sync to the hotels with a
  departure ahead. A hotel whose last departure has passed gets its Hotels
  text back. **Name, address and description are never touched**: a hotel's
  link must not change when its routes do.

## 5. The Packages tab (canvas row 3)

- Travel Core's: `products.post.php` resolves the product's hotel
  (`TravelProviderRegistry::resolveProductOwner()`) and asks its supplier for
  the routes. A `PackageAdminView` builds the facts, the routes, the
  departures by month and the features written. The tab is a second block in
  `hooks/products/tabs_extra.post.tpl` (`content_travel_packages`).
- The tab needs more than `packageModes()`: the routes with their arrival and
  airports, the nights, and the places that were checked. A new optional
  interface, `PackageRoutesProviderInterface::packageRoutes($hotelId)`,
  leaves the hotel page's contract alone. Sphinx and Eurosite implement it.
- Shown on every hotel of a supplier that sells packages. One that no route
  reaches shows "Accommodation only" and the places that were checked. A
  Novoton hotel gets no tab.
- Later: a "Check offers now" button (one live package search for a date),
  and stored prices once offers are kept.

## 6. Decisions to confirm

1. Move the 11 hotel features from Settings to Feature Mappings › Hotels
   (recommended), or keep both?
2. Should the page create the three feature groups, or will you create them
   in Products › Features?
3. One SEO Templates entry under Travel, in place of the three supplier
   entries?
4. Packages stay modes of the hotel product (recommended), or become
   products of their own (a page per destination and transport, under
   `packages_category_id`)? The second is a much larger change: categories,
   prices, search and booking.
5. Store Sphinx's package offers nightly? This unlocks the price, airline and
   transfer features and a price placeholder.

## 7. Steps (proposed order)

| # | Step | Status |
|---|---|---|
| 1 | Packages tab (read-only): `PackageRoutesProviderInterface` (Sphinx, Eurosite), `PackageAdminView`, the tab and its empty state. It comes first because it shows each hotel's real route data before anything is written from it. | proposed |
| 2 | Feature groups: the group selector on every tab, other groups as optgroups, "Create the missing groups", "Move to <group>", the hotel selectboxes moved out of Settings. | proposed |
| 3 | Package features: `PackageFeatureFacts`, the writer (single checkbox included), the Packages tab table, Apply, and the run after each routes sync. | proposed |
| 4 | SEO: template sets in the engine, Travel › SEO Templates with type tabs, the Circuits set. | proposed |
| 5 | SEO: the Packages set (three fields, the hotel's text as fallback, reverted when routes end). | proposed |
| 6 | Later: stored package offers, then the price, airline and transfer features and placeholders. | later |
