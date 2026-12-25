# Feature groups, SEO templates and the Packages tab — plan

Three proposals that make hotels, circuits and packages equals in the admin:
one CS-Cart feature group per product type, SEO templates per product type,
and a read-only "Packages" tab on a hotel's product page like the circuits'
"Circuit" tab. Status: **decided** on 2026-12-06 (§6). Steps 1 (the Packages
tab), 2 (feature groups), 3 (package features), 4 (SEO template sets and
the circuits templates) and 5 (the packages templates) are built (§7).
Packages do not become CS-Cart product variations: a hotel stays one product
(§8, closed on 2026-12-10).

Mockup (the owner's canvas, private until shared):
https://claude.ai/artifact/GXkMKzvt7NESrNfKUqu49r

## 1. What exists today

| Area | Today |
|---|---|
| Hotel features | Settings › Travel Core › "Feature Mapping": 11 selectboxes (`feature_id_*` in `addon.xml`), each listing every CS-Cart feature (`fn_travel_core_get_feature_variants()`), with no grouping. The values, aliases and raw values are on Travel › Feature Mappings › Hotels (`travel_feature_mappings`). Step 2 moved the selectboxes to that page (§2). |
| Circuit features | Feature Mappings › Circuits (`travel_circuit_features.manage`): `CircuitFeatureConfig`, one JSON document in `?:storage_data` (`travel_core_circuit_features`), with a "Feature group for circuits" filter (gone since 2026-12-21, §2), 11 facts, transport and month values linked by hand, and "Apply to all circuits" (`CircuitFeatureAssigner`). |
| Package features | Feature Mappings › Packages (`travel_circuit_features.packages`): "Nothing to map for packages yet." Step 3 built it (§3). |
| Packages | **No product of their own.** Hotels and circuits become CS-Cart products because the suppliers list them (Sphinx `static/hotels`, `static/circuits`), each with its own id. There is no such list of packages: Sphinx lists package routes (`static/package-routes`: a transport, a departure city, a destination, dates and nights), and a package with its price exists only as the answer to a search for a date (`packages/search`). So a package is a way to buy a hotel: a Sphinx or Eurosite hotel product is sold accommodation only, by coach or by plane, "Doar cazare / Cu autocarul / Cu avionul" (board 16.2, `PackageModesProviderInterface`). The data is the saved routes: `?:sphinx_package_routes` (transport, departure id, name, IATA, arrival id, name, IATA, dates, nights), matched to the hotel's destination or the nearest place above it with routes of its own (`PackageDepartures::reaching()`, §9), and `?:eurosite_package_routes` (transport, departure city, destination city, zone and country, dates; nights from the add-on's package-nights setting). Offers (price, flights, transfers, services) are asked live when a guest searches and are not saved in the database. Sphinx's `packages_category_id` setting exists, but no package product is ever created. |
| SEO templates | One page per supplier add-on (Eurosite, Novoton, Sphinx), each under its own admin menu, all drawn by Travel Core (`components/seo_templates_page.tpl`, `functions/seo.php`), with a row of links to the other suppliers' pages at the top. Each is stored in `travel_core_seo_<addon>`. Six fields per language. **Hotels only.** A circuit product gets its name and the supplier's summary and description (`CircuitProductFactory`), with no page title, meta description or keywords. Only Sphinx sells circuits; Sphinx and Eurosite sell packages. Step 4 made them sets per supplier and type, step 5 added the packages: Sphinx's page has a Hotels, a Packages and a Circuits tab, Eurosite's a Hotels and a Packages tab (§4). |
| Circuit tab | `controllers/backend/products.post.php` + `CircuitAdminView` + `hooks/products/tabs_extra.post.tpl`, shown when `TravelProviderRegistry::resolveCircuit()` claims the product. |

## 2. Feature groups (canvas row 1) — built

- Hotels, circuits and packages are distinct products and share no feature
  (decision 7). Each type has its own CS-Cart group, created by hand in
  Products › Features (decision 2). A fact two types have, such as Transport
  or Nights, gets a feature in each type's group, with its own values.
- Feature Mappings itself chooses no group (decision 6). Every list offers
  every feature, one `<optgroup>` per CS-Cart group, and each row names the
  group its feature is in, with an Edit link to it in Products › Features.
  The page never creates or changes a CS-Cart feature: moving one changes the
  group it shows under on the storefront and the categories it applies to.
- The page keeps the types apart (decision 9): a feature another tab uses is
  greyed out in the lists, a row whose feature is used twice or cannot hold
  it says so, and each tab counts its details to check.
- **The 11 hotel selectboxes move** (decision 1) from the add-on settings to a
  "CS-Cart features for hotel details" card on Feature Mappings › Hotels.
  They keep the same `addons.travel_core.feature_id_*` values, so there is
  nothing to migrate. The settings section becomes a link to the page, and
  the "Choose feature" link under Needs attention, which opened the add-on's
  settings, points to the card.

As built:

- `FeatureCatalog` (was `CircuitFeatureMappingsPage`) lists every feature
  with its group; `FeatureOptgroups` lists them by group, by name, then the
  features in no group. The dropdown is one component on every tab,
  `components/feature_select.tpl`, and so is the end of each form,
  `components/feature_form_foot.tpl`: Save, with "Not saved yet" and Undo
  while a choice differs from what was loaded. `feature-mapping-form.js`
  shows them, and keeps each row's group and Edit link on the feature chosen
  now, before Save.
- Until 2026-12-21 each tab also chose a group of its own: that group came
  first in the lists, and a feature outside it was tagged. It changed nothing
  that is written, and each list and row already show a feature's group.
  Nothing reads what the tabs had saved: Travel Core's `Install\SchemaMigrator`
  deletes the Hotels tab's row, and `FeatureMappingDocument` ignores the
  `group_id` in the other two until the next save writes them without it.
- Hotels: `HotelFeatureSettings` (the 11 settings) and
  `HotelFeaturesCardView`. The card's Values column links to each detail's
  mapped values, and says when values are worked out from the facilities
  (travel group) or written by name (city, region).
- Settings: in `addon.xml` the 11 items are `hidden` and the old header is
  a `template` row (`settings/feature_mapping_link.tpl`) linking to the
  card. `SettingsMigrator::repairType()` applies both types to an installed
  store, values kept. The 11 dropdown callbacks in `func.php` stay for the
  one settings page drawn before that heal runs.
- Circuits: every feature is listed now, by group, where the tab showed only
  its group's.
- **Checks on the three tabs** (2026-12-22, decision 9):
  - `FeatureUses`: who writes each feature. A detail's row on any tab, and
    a hotel value with a feature of its own (its Edit page, or left from the
    detail's earlier feature). Two details may share one only when both are
    facility details of a hotel, which are written together.
  - `FeatureMappingChecks`: what keeps a detail from its products, from what
    is saved, by the rules the writers follow: no feature, a feature that no
    longer exists, one used by another detail, and one whose style cannot
    hold the detail (`FeatureValueWriter::STYLES`).
  - `FeatureTabView` puts them on the page: the "used by" note in the lists,
    the red lines under a row, "Needs attention", the number on each tab, and
    the Apply check: how many details "Apply" writes, which of them go to one
    feature (a product keeps at most one), and what it skips and why.
    `feature-mapping-form.js` follows the choices before Save, and holds
    Apply until they are saved, because Apply writes the saved ones. A hotel
    detail's values keep the feature they have when its row gets another, so
    the lists go on naming that one.
  - A feature another tab uses can't be chosen, except the one saved in the
    row: a browser does not send a disabled option, so Save would unmap it.
    Two rows of one tab are told, not stopped, so they can swap features.
  - The writers follow the same rules. A transport or month never
    writes a value of the feature chosen before
    (`FeatureValueWriter::ownLinks()`). Package facts
    are not written to a feature a hotel value uses, not only to the 11
    details'. A circuit's feature style is checked before anything is made.
    So is a hotel detail's, by Novoton, Sphinx and Eurosite alike
    (`CsCartFeatureAssignment::holdsWords()`), and by "Link variants": a
    feature the page flags gets no value and none is made in it. A brand is
    fine for all three.
  - The rest says so too. A detail's list of values gives the reason and
    offers no "Link variants", and a value that is new is not tied to a
    flagged feature, which it would keep after another is chosen. Sphinx's
    nightly `assign_boards` writes the hotels' other details, then fails with
    the reason (it is the job for the meal plan); the run that reaches the
    last hotel notes it in the sync log too. When another feature is chosen
    for the meal plan, a run that stopped at its time limit starts again from
    the first hotel. It and the diagnosis commands of Sphinx and Novoton take
    the reason from `HotelFeatureSettings::misfit()`.
  - A value with no feature of its own takes the one chosen for its detail
    the first time a sync gives a hotel that value, together with a variant
    there (`VariantResolver::ensureVariantExists()`), and is written in that
    same sync. Sphinx does so only for places and facilities. (It used to
    make no facility in a feature before one was linked there, so a new store
    with Sphinx alone never got any.) Its stars, property
    types, meal plans and travel groups get a variant in the chosen feature
    but no feature of their own. It links a value to the variant that has its
    name before it makes one.
  - A value the admin keeps as "Not mapped" is neither linked nor written, by
    all three.
  - A number list (CS-Cart's "Select box: Number") holds numbers, and its
    filter reads the number (`value_int`). So it is flagged, and not written,
    for a detail made of words: every hotel detail ("4 Stars" too), a
    transport, a month, a city, an airport, a tag. The nights, the
    difficulty, the group size and the stars of a circuit's hotels go there
    as numbers.
  - Not covered yet: Novoton writes every meal plan and facility, and Sphinx
    every facility, even to a list of one value, where Eurosite writes the
    first.
  - City and Region: with no feature chosen, the sync looked for one named
    "City" or "Region" and saved it by itself. That is gone
    (`FeatureMapper::getFeatureId()`): the feature is the one chosen on the
    page. Stores that have one saved keep it.

**City and Region, one name per place** (24 Dec 2026, the owner's choice).
The hotel details had Location, Region and City, and Location held the city a
second time. Location is gone (`PlaceValuesCleanup` removes its mapping rows,
`SettingsMigrator` its setting). City and Region are now written the same way
by Novoton, Sphinx and Eurosite (`CsCartFeatureAssignment::assignPlaceNames()`):

- By name, through the values of Feature Mappings, so a place is one value
  for all three: "GOLDEN SANDS", "Nisipurile de Aur" and "ЗЛАТНИ ПЯСЪЦИ" are
  one. `PlaceNames` ignores capitals, diacritics, punctuation and the
  alphabet, and lists the places whose names differ, found by comparing the
  suppliers' own lists: Bulgaria's, and the Turkish, Egyptian and Tunisian
  ones Novoton sends in Bulgarian. The Romanian name is used where Romanians
  have one, the international one otherwise ("Sunny Beach").
- A place no supplier sent before is added in the sync that meets it, and the
  hotel has it in that same sync (`FeatureMapper::resolveOrRegister()`). A
  place the admin switched off or keeps as "Not mapped" is not written.
- Two names nobody listed ("Agia Napa", "Ayia Napa") are two values until the
  admin gives both the same CS-Cart value on Feature Mappings › Hotels.
- Sphinx's regions were known by their number, from the whitelist
  (`fn_sphinx_holidays_seed_region_mappings()`). That is gone: a number says
  nothing to the other suppliers.
- Eurosite sends a city without its region. `PlaceRegions` takes the region
  the same city has at Novoton, else at Sphinx (`PlaceRegionSourceInterface`).
  When a supplier has the name in several regions, the hotel's coordinates
  choose, or where most of Novoton's hotels are; a city of that name more than
  50 km from the hotel is another one. If nothing settles it the region stays
  empty. Novoton goes first because Sphinx's list has a few cities in the
  wrong region (Borovets in Kyustendil, Gabrovo in Kardzhali).

**One name per place, airport and facility everywhere else** (24 Dec 2026,
the owner's choice). The same problem in the other lists, found by comparing
the suppliers' real data:

- **Departure city** (packages and circuits) goes through `PlaceNames` too,
  which now lists the Romanian towns with their letters: "Bucuresti",
  "Bucharest" and "București" are one value.
- **Countries visited** come in English from Sphinx. `WorldCountries` gives
  each country its two names, in Romanian as people say it ("Olanda").
- **Airports** are known by their code. `AirportNames` names each by the city
  it serves ("AYT – Antalya"). Before, the name was the resort sold with the
  flight, which gave 16 airports 183 values. Sphinx sends Oradea's code (OMR)
  for flights from Baia Mare; `PackageHotelRoutes` corrects it to BAY.
- `FeatureValueWriter::placeVariants()` first looks for a value the feature
  has under any of the place's names, then makes one, in both languages.
- **Facilities:** only known ones become values. A facility no list knows is
  no longer registered by itself (`FeatureMapper::handleUnmapped()`): it waits
  on Unmapped values, where the admin links it or makes a value of it. It
  stays on the hotel's page, which shows the supplier's own text. Eurosite's
  are free text: over its 898 hotels with a text, 201 list facilities, in 827
  different phrases, many of them sentences or a bar's own name.
  `EurositeFeatureAssigner::facilityKey()` leaves out remarks, prices and
  counts ("5 piscine exterioare", "Masaj (contra cost)"), and the seeder knows
  277 phrases: 927 of the 1,485 mentions get a value, up from 465. Parking,
  Wi-Fi and internet that cost extra are kept apart from the free ones.
- 17 standard values were added, and the standard values reach stores updated
  by pulling code, not only new ones (`Install\StandardValues`, run by
  `init.php` itself: some CS-Cart versions load it before `func.php`).
- Three mistakes: Novoton's facility 27, "All Inclusive", is a meal plan and
  no longer makes a facility called "27"; its "Parking" is no longer called
  free; Sphinx's "boarding-house" is a guest house.
- Values made in a store before this stay there until they are deleted.

**Room type is filled from the room lists** (25 Dec 2026, the owner's choice).
Until then nothing wrote it. Novoton (`FeatureMapper::roomTypes()`): each
room's own `<Type>` in the stored hotelinfo; "SGL STUDIO" is a studio sold to
one person, not a single room. Eurosite (`EurositeNormalizer`): the room's
name ("Dubla sea view", "Garsoniera"). Sphinx: not filled, its hotels come
without a room list. Three values were added, FAMILY, MAISONETTE and VILLA,
to the eight there were. On the suppliers' real lists: all 105 Novoton hotels
that had rooms (of 250 asked) and 1,205 of 1,212 Eurosite hotels get at least
one; 146 of Eurosite's 5,788 rooms say no type ("Premium room", spa packages)
and are left out, not listed as unmapped. A hotel can have several, so the
CS-Cart feature should be multiple checkboxes.

**What the price includes is no feature** (24 Dec 2026, the owner's choice).
"Included" and "Not included in the price" are gone from the Circuits tab.
Each circuit has its own texts (over 1,671 circuits, 1,789 different ones
included and 535 not), so no list could hold them and no filter could use
them. They stay two lists of their own in the database
(`?:sphinx_circuits.details_json`), which the circuits sync fills, and are
shown on the circuit's page and in its product's admin tab.

**Transport and month values fill themselves in** (24 Dec 2026, the owner's
choice, in place of the mockup's step 4 and of a "Link by name" button or
job). The admin creates the features and chooses them on the page, no more.
When a circuit or a package is written (a sync, a new product, Apply), its
transport and months are looked up in the chosen feature by name, in English
or Romanian (`TripValueNames`: "Flight", "Avion", "Plane"…; "May", "Mai"), and
a value the feature lacks is added in both languages, the months in calendar
order (`FeatureValueWriter::knownVariants()`). The lists under "Transport
values" and "Month values" stay, on "Automatic, by name": a value with another
name ("May 2027") can still be chosen there and wins.

**Dropped** (24 Dec 2026: the owner starts with a new, empty store, so no
product holds an old value). The mockup's step 3, board F: when a hotel detail
gets another feature, its values go with it, in the same Save. Until then the
feature of a hotel detail that has one should not be changed. Seen by running
the suppliers' code on a stand-in store:

- Save changes only the setting, and a value's own feature decides where it
  goes. So Novoton and Eurosite go on writing the old feature. Sphinx does so
  for the facilities, the city and the region; for the stars, the meal plan, the property
  type and the travel group it writes the old feature's variants under the
  new one. "Link variants" repairs none of it. No supplier writes the room
  type. (The city followed by itself then; it is a value like the others now.)
- Save has to give each value of the detail the new feature and the variant
  of its name there, also the values only Sphinx linked (a variant, no
  feature of their own). A value the admin keeps is listed, to choose again.
- Save sends every row of its tab, so an older page undoes a newer choice. It
  needs a check of what the page was loaded with.
- Nothing in the add-ons takes the old values off the products. That can only
  come after a sync has written the new ones, for the suppliers' products and
  the detail's own variants, so Save has to note the old feature and variant
  numbers.
- To decide: what happens to the old values (a button that first says how
  many there are, leave them, or take them off), and whether the facilities
  move the same way.

**Older bugs found on the way** (2026-12-24), in `main` before this branch too.
Fixed on it:

- Sphinx meal plans: the hotels are stored with Travel Core's codes (AI, HB,
  BB), and only the provider's names ("All Inclusive") were seeded, so only
  "Room Only" reached the hotels. The codes are seeded now too.
- Sphinx "Adults Only": `assign_boards` and `update_products` read the hotels
  without `is_adults_only`, so they took the travel group off again.
- Novoton, in a checkbox feature: a hotel whose stars or property type
  changes no longer keeps the old value beside the new one.
- A facility, a city or a region that is switched off ("Active" unticked) no
  longer comes back as a new value (`FeatureMapper::isSwitchedOff()`).
- Sphinx's `assign_boards` read the hotels without their region, so it could
  not fill one in.

Not fixed:

- Novoton: "Adults Only" stays on a hotel that no longer is.
- After a linked variant is deleted in CS-Cart, Sphinx goes on writing its
  number.
- With Romanian as the only active language, an old value is not taken off a
  checkbox feature: the writers read what the product has in English
  (`CsCartFeatureAssignment`).
- `assign_boards` stops after 5 minutes and the next night starts again from
  the first hotel, so in a big store the last ones may never be reached.

## 3. Package features (canvas: Feature Mappings › Packages) — built

A provider-neutral `PackageFeatureFacts` DTO in Travel Core, built from the
routes that reach the hotel (the `PackageRouteSet` the Packages tab reads).

| Fact | Sphinx | Eurosite | Feature styles |
|---|---|---|---|
| Transport | `transport_type` (flight, bus) | `transport` (plane, bus) | found by name, created when missing, as for circuits |
| Departure city | `departure_name` | `dep_city_name` | one value per city (`PlaceNames`), created when missing |
| Nights | route `duration` | the package-nights setting | Number (the shortest) or a list (each) |
| Departure month | `available_dates` from today | `dates_json` from today | found by name, created when missing, as for circuits |
| Package available | any date ahead | any date ahead | **single checkbox** (yes/no), new for this fact |
| Departure airport | `departure_iata` | — | one value per airport (`AirportNames`), created when missing |
| Arrival airport | `arrival_iata` | — | the same |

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

As built:

- `PackageFeatureConfig`: one JSON document in `?:storage_data`
  (`travel_core_package_features`), the same shape as the circuits'
  (`FeatureMappingDocument`): a feature per fact, and the transport (bus,
  flight) and month values.
- The tab (`PackageFeaturesPageView`, `travel_circuit_features.packages`):
  the feature lists and checks of §2. Each fact's row names the style it
  needs ("Package available" a single checkbox, Nights a number, a text or a
  list, the others a list). A feature that already holds a hotel detail is
  never written, or the hotel sync and the routes would overwrite each other.
  A last column names the suppliers that give the fact: Eurosite names no
  airport.
- `PackageFeatureFacts::fromRoutes()`, the same for every supplier: only a
  departure ahead counts, as on the hotel's page. Months run from this month
  to a year ahead. Airports come only from flights, by their code.
- The writer is `PackageFeatureAssigner` on `FeatureValueWriter`, which was
  taken out of `CircuitFeatureAssigner` (circuits use it too). Nights: a
  Number feature gets the shortest stay, a Text feature every stay,
  checkboxes each stay ("7 nights", created when missing), and a one-value
  list the shortest.
- Clearing: a fact the hotel lacks clears its feature (a hotel reached by
  coach only has no airport). A hotel with no departure ahead has every
  mapped package feature cleared, many products at once, and only those that
  hold a value are touched.
- Why a mapped fact was not written is counted per fact, as "nights:
  feature style cannot hold this detail (12 hotels)". It shows after Apply and in the sync's
  output.
- The suppliers implement `PackageFeatureSourceInterface::productRoutes()`.
  It lists every hotel product with the routes that reach it, grouped so
  that the hotels of one place share one set: one Sphinx destination, one
  Eurosite city. The routes are read in a few queries, and one group is
  built at a time.
- A product linked to several hotels takes its first hotel, as its page
  does: Sphinx can link duplicate hotels to one product.
- `PackageFeatures` runs it:
  - after each package routes sync (Sphinx `PackageRouteSyncService`,
    Eurosite's `package_routes` job), even when the API failed, because the
    facts change as dates pass;
  - for a hotel product as soon as it is made;
  - from "Apply to all hotels with packages", with CS-Cart's progress bar.
- The product's Packages tab lists "Features written": each fact, its
  feature, and the values the product holds now
  (`PackageFeaturesWrittenView`).

## 4. SEO templates (canvas row 2) — built: sets, circuits, packages

Today the settings are per supplier, for hotels only: three sets. Decided
(§6, decision 3): **A, one set per supplier and type** (six sets), **on each
supplier's page with type tabs (1)**; the menu is unchanged. The options
that were weighed:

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

**As built (step 4).**

- **Template sets.** A supplier's hotels are the set named after the add-on,
  as before (`sphinx_holidays`); another type is `<addon>:<type>`
  (`sphinx_holidays:circuits`). Each set has its own templates, ticks and
  overwrite mode: `travel_core_seo_<addon>` for the hotels (which still read
  and mirror the add-on's old Settings rows), `travel_core_seo_<addon>_<type>`
  for another type. `fn_travel_core_apply_seo_fields()`,
  `fn_travel_core_seo_localize()`, `fn_travel_core_seo_bulk_apply()` and the
  page functions take the set.
- **What a supplier declares.** `fn_<addon>_seo_page()` names its `types`
  (Sphinx: hotels, circuits); `fn_<addon>_seo_defaults($type)` and
  `fn_<addon>_seo_placeholders($type)` are given the type. A type the add-on
  does not name gets nothing, never its hotels' templates. Eurosite and
  Novoton name none: one page, unchanged.
- **The page.** A row of type tabs under the supplier links
  (`sphinx_seo_templates.manage?type=circuits`); each tab is its own form,
  with its own preview sample (the first circuit with a product), texts
  ("Sample circuit: …") and "Apply templates now".
- **Words by language.** A placeholder value can be a closure the engine
  calls with each language (`fn_travel_core_seo_placeholders_in()`); the
  preview gets each language's sample (`samples` in the page's script
  config). The duration, transport, difficulty, next date and months use it.
- **Circuits placeholders** (`Seo\CircuitSeoPlaceholders`, from the stored
  circuit as `CircuitFeatures::facts()` reads it, and its departures from
  today on): name, duration ("8 zile, 7 nopți" / "8 days, 7 nights"), days,
  nights, transport ("cu avionul" / "by plane", "cu autocarul" / "by coach"),
  difficulty_label, group_size, stars ("4", "3-4"), tags, circuit_id,
  description (Sphinx's summary and description), route, countries,
  departure_cities (these three in the page's language, see "The places"
  below), next_departure ("29 aprilie 2027"), months (a year
  ahead), min_price (the lowest departure, total for 2 adults, as the store
  sells it, rounded), currency, year.
- **Built-in circuit templates.** Name and address `{{name}}`; page title
  `{{name}} - {{duration}}`; meta description "Circuit {{duration}}
  {{transport}}: {{route}}. Departures from {{departure_cities}}." ("Plecări
  din …" in Romanian); keywords `{{name}}, {{countries}}, {{route}}, circuit
  {{transport}}`; Full description empty. The price and the next date are
  offered but left out of the defaults: they change between two applies.
- **What is missing leaves no trace.** Most of Sphinx's circuits have no
  places (122 of the 129 on sale on its test server, 25 December 2026), so
  their description ended "cu avionul: ." and their keywords had ", ,". The
  engine (`fn_travel_core_render_seo_template()` and its copy in
  `seo-templates.js`) now drops the colon, every extra comma, and a sentence
  whose placeholders are all empty.
- **The places, in the page's language** (`PlaceTexts`): "București",
  "Pitești", "Roma" on a Romanian page, "Bucharest" and "Rome" on an English
  one, for the circuits' and the packages' texts, the circuit's page and its
  booking. For text only: Sphinx also has a Naples in Florida, so the cities
  abroad are not in `PlaceNames`, which names the hotels' City and Region.
- **Romanian only for now** (owner's decision, 25 December 2026): the store
  sells to Romanians, and Sphinx sends circuits only in Romanian. English
  comes later, with a translation service.
- **When they are applied.** `CircuitProductFactory` renders them for a new
  product (its first language, then each other language), and "Apply
  templates now" writes every circuit with a product, its departures read
  once per page of 200.
- **The Full description and the circuits sync.** The sync keeps a circuit
  product's short and full descriptions in step with Sphinx
  (`CircuitProductFactory::refreshDescriptions()`). In a language where the
  circuits' Full description template is not empty (and ticked), only the
  short description follows Sphinx: the template's text stays until the next
  "Apply templates now".

**As built (step 5).**

- **Where.** A Packages tab on Sphinx's page (Hotels, Packages, Circuits) and
  on Eurosite's (Hotels, Packages): the sets `sphinx_holidays:packages` and
  `eurosite:packages`. Novoton sells no packages: one page, unchanged.
- **Three fields, no mode.** The tab shows and writes only the page title,
  meta description and keywords (`fn_travel_core_seo_set_fields()`), with no
  overwrite mode (`fn_travel_core_seo_set_has_mode()`). The hotel's name,
  SEO name (its URL) and description stay the Hotels templates' own, so a
  hotel's link never changes with its routes.
- **Placeholders.** The package group first (`PackageSeoPlaceholders`, from
  the routes that reach the hotel, the same the hotel's page and the package
  features use): transport ("cu avionul" / "by plane"; two transports joined
  by "sau" / "or"), departure_cities (the most dates first), nights ("7",
  "3-14"), season (the months with a departure, each run of months in a row
  as a range: "mai – septembrie", "decembrie, aprilie – octombrie", so a
  Christmas flight does not read as a winter season), months,
  next_departure, and year (the year most departures fall in: "2027" in
  December 2026, in place of the hotel's {{year}}, today's). Then the
  hotel's own placeholders, as its Hotels templates have them
  (`PackageSeoSourceInterface::hotelSeoPlaceholders()`).
- **The country in the page's language.** {{country}} is the supplier's
  name ("Turkey" from Sphinx), the one a hotel's address and category are
  made from, so it does not change. {{country_translated}} is the store's
  own name for the hotel's country code in the page's language (CS-Cart's
  country list: "Turcia" in Romanian), the supplier's name where the store
  has none (`CountryNames`). The built-in Hotels and Packages templates of
  Sphinx and Eurosite use it in the page title, description and keywords;
  the address still uses {{country}}.
- **Built-in templates** (Romanian, with English as the other language's
  default): page title "{{name}} … - {{city}}, {{country_translated}} -
  sejur {{transport}}"; meta description "Sejur la {{name}} în {{city}}:
  {{transport}} din {{departure_cities}}, {{nights}} nopți, plecări
  {{season}}. Sau doar cazare." (the country is in the title; Serenis
  Hotel's is 150 characters, about what Google shows); keywords "{{name}},
  sejur {{city}}, sejur {{country_translated}} {{transport}}, {{city}}
  {{year}}". The next date is offered but left out: it changes every day.
- **Which hotels.** A hotel product with a departure ahead: a route that
  reaches it with a known transport, nights and a date from today on.
- **The writer** (Travel Core's `PackageSeo`): for each such product and
  language, each field gets its Packages template; a template that is empty
  or renders empty gives the hotel's Hotels text. Only fields that change
  are written, straight to `?:product_descriptions`, in the languages the
  product has.
- **Held products** (`?:travel_package_seo`: product, supplier, the three
  fields per language as they were before, when): a product the Packages
  templates have written. The Hotels templates leave its three fields alone
  (`fn_travel_core_apply_seo_fields()` for a product), so "Apply templates
  now" on the Hotels tab does not undo them.
- **Given back.** A held product with no departure ahead, or whose hotel is
  no longer stored, gets its Hotels texts back: the Hotels template's render
  (in "Fill empty fields only" mode, the text before when there was one);
  when that renders empty, the text before. Then it is let go. With no
  Packages template in any language, every held product is given back.
- **When.** After each package routes sync (Sphinx's sync, Eurosite's
  `package_routes` job, also on a run whose calls all failed), for a hotel
  product as soon as it is made, and with the tab's "Apply templates now".
  The tab's preview shows a hotel with a departure ahead (one written
  lately first).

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
  at, each with how many routes go there; every route that reaches the
  hotel, even one whose dates have passed; when the routes were last
  synced). Sphinx (`PackageHotelRoutes`: the hotel's destination and each
  one above it, the routes its page takes, §9) and Eurosite
  (`PackageHotelRoutes`: the hotel's city) implement it.
- A departure is a transport, a city and a date, as the hotel's page offers
  it: two routes from one city on one date (two stays, or two places) are one
  departure. A route without a stay offers none.
- Shown on every hotel of a supplier that sells packages. One that no route
  reaches, or whose routes have no date ahead, shows "Accommodation only",
  why, and the places looked at. A Novoton hotel gets no tab.
- Differences from the mockup: "Hotel's destination" and "Routes go to" are
  one row, "Places checked", with the number of routes to each place.
- The "Features written" table came with step 3 (§3): each package fact,
  the feature it is mapped to, and the values the product holds, with a link
  to Feature Mappings › Packages.
- Later: a "Check offers now" button (one live package search for a date),
  and stored prices once offers are kept.

## 6. Decisions (2026-12-06)

1. The 11 hotel feature selectboxes move from Settings to Feature Mappings ›
   Hotels. **Yes.**
2. The three feature groups are created by hand in Products › Features. The
   page creates none, and links to a feature to change its group (§2).
3. SEO templates: **one set per supplier and type** (Sphinx hotels,
   circuits, packages; Eurosite hotels, packages; Novoton hotels), **each on
   its supplier's SEO Templates page, with a tab per type**; the menu is
   unchanged (§4, A and 1).
4. Packages stay part of the hotel product. **Yes.**
5. Store Sphinx's package offers every night. **Yes** (step 6).

The order of the steps below is agreed.

Added on 2026-12-21 (mockup, private until shared:
https://claude.ai/artifact/QsUFcinM1hy6hcx5AeZEb9):

6. The tabs' own feature group choice is removed: it changed nothing that is
   written (§2).
7. Hotels, circuits and packages share no feature. A fact two of them have
   gets one feature per type, in that type's CS-Cart group, so each keeps its
   own values.
8. The page does not create a missing feature either: features are made by
   hand in Products › Features, as the groups are (decision 2).

Added on 2026-12-22:

9. The page checks the mapping before it is written: a feature another tab
   uses can't be chosen, what is wrong shows on its row and on its tab, and
   "Apply" says what it writes and skips (§2). **Yes, built.**

Still open: which categories the Packages group applies to.

## 7. Steps

| # | Step | Status |
|---|---|---|
| 1 | Packages tab (read-only): `PackageRoutesProviderInterface` (Sphinx, Eurosite), `PackageRouteSet`, `PackageAdminView`, the tab and its empty state. It comes first because it shows each hotel's real route data before anything is written from it. | built |
| 2 | Feature groups: every feature listed by its CS-Cart group on the Hotels and Circuits tabs, a link to edit the chosen one, the hotel selectboxes moved out of Settings. (The tabs' own group choice came with it and went on 2026-12-21.) | built |
| 3 | Package features: `PackageFeatureFacts`, the Packages tab's feature lists, the writer (single checkbox included), the Packages tab's "Features written" table, Apply, and the run after each routes sync. | built |
| 4 | SEO: template sets in the engine (`sphinx_holidays:circuits`…), type tabs on each supplier's SEO Templates page, the circuits templates. | built |
| 5 | SEO: the packages templates (three fields, the hotel's text as fallback, given back when routes end; §4). | built |
| 6 | Stored Sphinx package offers (nightly), then the price, airline and transfer features and placeholders. | next |
| 7 | Package landing categories (below). | proposed |

Before step 5: the Sphinx routes that reach a hotel, fixed (§9). Built.

**Step 7, package landing categories.** A hotel sold both as accommodation
only and as a package is one product with one main category: Sphinx's
"Hoteluri" › country (`hotels_category_id`), Eurosite's root › country ›
city, as today; its URL and breadcrumbs stay. The proposal: landing
categories per transport and destination under Sphinx's
`packages_category_id`, unused today (for example Sejururi › Cu avionul ›
Turcia › Side), each with its own name, description and SEO. A hotel with a
departure ahead is added to them as an extra category (`category_ids`, never
its main one), from the routes that reach it, after each routes sync, and
taken out of them when its last departure has passed, as its package
features and texts are. Shoppers already filter a country's hotels by
transport with the package features (step 3).

## 8. Packages as CS-Cart product variations — closed: not used

**Decided on 2026-12-10: one product per hotel**, with no variations,
options or package products of its own. A variation is a product of its own,
with nothing to book and no price on its page until the hotel lookup, the
catalog price and the cart learn to follow a variation group (1 and 2
below); the three pages would share one description and set of photos; and
a mode out of season would keep a page with nothing to sell. A hotel's
package wording goes on its own page instead (its page title, meta
description and keywords while it has a departure ahead, step 5), and
landing pages per transport and destination are categories (step 7). The
analysis below is kept for the record.

The question (2026-12-06): make each transport a CS-Cart variation of the
hotel product (Doar cazare, Cu autocarul, Cu avionul), so each has a page and
SEO of its own.

What CS-Cart documents (4.22 user guide: Product variations, Feature
attributes, the Product Variations add-on; developer guide: the
`product_variations` and `product_variation_groups` API entities):

- Every variation is a product of its own. Products are grouped by a
  feature whose purpose is "Variations as separate products" (each one its
  own position in the catalog; CS-Cart's help text says such products
  "differ visibly by a feature, and have different names") or "Variations
  as one product" (one position, the choice made on the product page).
- The other variations "inherit many of their properties" from the default
  one. The docs do not say which: name, page title, meta description, SEO
  name and description are not listed, nor is a canonical link for a
  variation. The add-on's own settings cover only images, feature values,
  the default variation and quantity discounts.
- Groups and variations can be created through the REST API
  (`product_variations_groups`, `generate_product_variations`).

What it would take here:

1. **A variation page finds no hotel today.** The hotel page, the catalog
   price and the cart look the hotel up by the product: Sphinx by
   `?:sphinx_hotels.product_id`, then by the product code (`<ISO-2><id>`);
   Eurosite by `?:eurosite_hotels.product_id`; Novoton by the code
   (`NVT<id>`). A variation has its own product id, so its page has no
   booking form and no price: always for Eurosite, and for Sphinx and
   Novoton unless CS-Cart kept the hotel's product code.
   `resolveProductOwner()` would follow the variation group to the hotel and
   read the variation's transport value, and the booking form would open on
   that mode.
2. **No price in the catalog** for a package until its offers are stored
   (decision 5 stores Sphinx's; Eurosite's are asked live only).
3. **Seasonal routes**: a mode with no departure ahead keeps its page
   ("no departures this season"), so its link never breaks.
4. **SEO**: step 5 would write the package templates to the variation's own
   name, page title, meta description and SEO name, instead of the hotel's
   meta. That works only if CS-Cart does not copy those fields from the
   default variation, which is the first thing to test.
5. **Content**: the pages share the hotel's description, photos and
   facilities; what sets a package page apart is its routes (departure
   cities, nights, season), which the package placeholders supply.

Recommendation (2026-12-06): keep the plan (packages stay on the hotel page)
through steps 3 and 4. Both are needed either way: the transport feature and
its values, the Packages feature group, the package placeholders. Before
step 5, test on one hotel on a local store:

- one feature for every hotel, named for example "Transport" (not one per
  hotel), purpose "Variations as separate products", variants Doar cazare,
  Cu autocarul, Cu avionul, no category limit (a feature limited to one
  category can group only that category's hotels), in the Packages group;
- give the hotel product "Doar cazare" and generate the other two;
- check: does a variation keep its own name, page title, meta description
  and SEO name after the default variation is saved? What canonical link
  does a variation page print? (Expected today: no booking form on it.)

If the first answer is yes, step 5 writes the package templates to the
variations and a step is added to resolve a variation to its hotel and mode.
Not on the live store before that: each variation would go live without a
booking form or a price.

## 9. Sphinx package routes: which reach a hotel (2026-12-10)

Read from Sphinx's `static/package-routes` on 2026-12-10: 29,202 routes
(22,718 by coach, 6,484 by plane), with the place types of
`static/destinations`.

- **Departures.** Each route is listed from its city and again from the
  city's county and its country ("Cluj-Napoca", "Judetul Cluj", "Romania"):
  10,713 routes, each the exact sum of its cities' routes (same transport,
  destination, nights and dates). Serenis, in Side, showed 28 departure
  "cities" for 14. The sync now leaves out a route whose departure is a
  continent, a country or a region in `?:sphinx_destinations`, and removes
  the ones saved before (`PackageRouteRepository::AREA_TYPES`,
  `deleteFromAreas()`). The package search form's departures are cities
  only from then on.
- **Destinations.** A route is listed to a place and again to every place
  above it. Of the 1,769 routes to a region or a country (from a city),
  1,754 repeat the routes to the places below them (all but two exactly);
  every place with routes has them at each level above it. The other 15 are
  the supplier's word for a whole area: flights to Cyprus, Tunisia, the
  Maldives, Mauritius and Lapland. Taking every route to the hotel's place or
  one above it gave a hotel in Limenas, on Thassos, 24 flight departures
  "to Greece", which go to Crete, Rhodes, Corfu and Zakynthos.
- **The rule** (`PackageDepartures::reaching()`, used by the hotel's page,
  the Packages tab and the package features): for each transport, the routes
  to the hotel's own place; when it has none, those to the nearest place
  above it, unless that place's routes are the sum of the routes to the
  places below it (`sums()`: a place right below has routes of that
  transport). Countries and regions are treated alike.
- **Checked live** (`packages/search` for one hotel, from Bucharest, 7
  nights): the coach to the Olympus Riviera sold Grand Platon, which Sphinx
  places in "riviera olimpului" (4 offers), and none of the hotels tried in
  Leptokarya and Paralia (the same coast, placed in the region) or in
  Pefkochori (Halkidiki). The coach to Thassos sold 32 hotels, all in
  Limenas, the place its routes go to; none of those tried in Potos or
  Theologos.
- Sphinx's tree is flat: most resorts sit right under their region (Potos,
  Theologos and Limenaria under East Macedonia and Thrace, not under
  "Insula Thassos"). A hotel placed in a resort with no routes of its own is
  accommodation only, even when a coach goes to a resort nearby, as the
  live searches show.
