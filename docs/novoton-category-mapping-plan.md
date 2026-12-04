# Novoton hotel categories under one root — plan

**Status:** Agreed 2026-12-04. Phases 1 and 2 done; phase 3 to do.
**Scope:** Novoton only. Sphinx and Eurosite already put hotels under a root
category of their own (`hotels_category_id`); they can move onto the shared
parts later (§4, Later).
**Mockups:** the design canvas "Novoton — Dynamic Category Mapping"
(<https://claude.ai/artifact/XyBPbivLKZ4evJuifiAYDG>). Screen 1 is the
Categories page (phase 2), screen 2 moves existing products (phase 3), and
screen 3 shows how a hotel finds its category (phase 1).

Paths are relative to `addon-novoton-holidays/app/addons/novoton_holidays/`
unless they start with another add-on's folder.

---

## 1. The problem

Until now a hotel's category came from the setting "Country → Category
mapping": a text box of `COUNTRY:category_id` lines
(`ConfigProvider::getCategoryForCountry()`). A country without a line went
to `{country}/Litoral {country}`, found or created by name at the top of the
category tree (`Constants::PRODUCT_CATEGORY_TEMPLATE`).

- **Countries only.** Every hotel of a country landed in one category, so
  Sunny Beach was mixed with Albena.
- **The typed ID was not checked.** A mistyped or deleted category made
  product creation fail.
- **Found by name.** Renaming a created category made the next run create a
  new one with the old name.
- **Typed by hand.** Each new country needed a line.

## 2. Decisions (2026-12-04)

| Question | Decision |
|---|---|
| Where does a hotel go? | `{root_category} › {country} › {resort}`, every hotel, always. No overrides and no per-country or per-resort options. |
| The root category | You create it by hand (for example "Hotel") in Products → Categories, then choose it from a list of every category: the same list Sphinx and Eurosite use. The add-on never changes it. |
| Country and resort categories | Created automatically below the root, by the first hotel that needs them. |
| Checks | Only one: is a root category chosen? |
| No root chosen | No hotels are added as products. A warning shows on every Novoton admin page and on the add-on's settings page, and each product run prints one warning line. Prices and offers of existing products keep updating, and a hotel whose product already exists (same product code) is still linked to it. |
| Existing products | Moved by a separate step you confirm (phase 3). The new category replaces the old one; you are starting from scratch. Old categories left empty are deleted afterwards. |
| Country names | In each store language by default (RO Grecia, EN Greece). An option turns this off; then every language gets Novoton's name. |
| "Also list in" extra categories | Not now. |
| Other suppliers | Novoton only for now. |

## 3. How a hotel finds its category

1. **Is a root category chosen, and does it still exist?** No: the hotel is
   not added. The run prints why, and the admin pages show a warning until
   you choose one.
2. **Country.** The run uses the category it remembered for the country if
   that category still exists inside the root. Otherwise it looks for a
   category directly under the root that has the country's name in any
   language. If none exists, it creates one. Either way, it remembers the
   result.
3. **Resort.** The same steps, one level down, under the country's category.
   Spellings that differ only in punctuation or "&" / "AND" are one resort,
   so they share one category. For example, `ST.CONSTANTINE & ELENA` and
   `ST. CONSTANTINE AND ELENA` go to the same place.
4. **The product** is created with that category as its only category. A
   hotel without a resort goes to its country's category.

Categories are remembered by ID in `?:novoton_categories`. That means:

- You can rename a category, or move it anywhere inside the root, and it
  stays in use.
- A category that was deleted, or moved out of the root, is created again
  inside the root with the next hotel that needs it.
- A disabled category is still used. Phase 2's page warns about it.
- If you choose another root, its levels are found by name or created below
  it. The old categories are left alone.

**Names.** Each country is named in each store language from a list in code,
`Categories\CountryNames`. It covers the 12 countries Novoton sells, in
English and Romanian. Other languages get the English name, and a country
not in the list gets Novoton's name in title case. Each resort gets Novoton's
name in title case (`SUNNY BEACH` becomes "Sunny Beach") in every language.
You can rename any of them afterwards.

## 4. Phases

### Phase 1 — one lookup, the root category setting, the table (done)

- **Settings → Novoton Holidays → Products**
  - **Root category for hotels** (`hotels_category_id`): a dropdown of every
    category, built by Travel Core's `CategoryOptions::build()` like
    Sphinx's and Eurosite's. The default is None.
  - **Country names per language** (`country_names_per_language`): on by
    default.
  - **Country → Category mapping** (`country_category_map`) is removed, both
    from addon.xml and from stores that already have it (Travel Core's
    `SettingsMigrator::RETIRED`). The `{country}/Litoral {country}` fallback
    goes too.
- **`?:novoton_categories`**: maps (country, resort key) to a category ID.
  New installs get the table from addon.xml. Stores that already have the
  add-on get it from `CategoryMemoryRepository`, once per `TABLE_VERSION`
  (stamped in storage data), as `DestinationWhitelistRepository` does.
- **`Services/Categories/HotelCategoryResolver`** does the lookup in §3. It
  is used by all three paths that create products:
  - add_hotels_as_products (`AddProductsCommand`);
  - offers_update (`OffersUpdateCommand`);
  - the admin run (`AdminCronService::addProducts`).

  CS-Cart's categories sit behind `CategoryTreeInterface`
  (`CsCartCategoryTree`), and the table behind
  `CategoryMemoryRepositoryInterface`, so the rules are unit-tested with
  in-memory fakes.
- **No root chosen**
  - Each of the three runs prints one warning line, links the hotels whose
    product already exists, and lists the rest as waiting.
  - Every Novoton admin page and the add-on's settings page show a warning
    with the number of priced hotels waiting in the destinations sold
    (`Categories\WaitingHotels`).

### Phase 2 — Novoton → Categories page (screen 1) (done)

Novoton Holidays → **Categories** (`novoton_categories.manage`), in the
add-on's menu and in the tabs of its pages.

- **The settings.** The root category and "Country names per language" on
  one page, saved as the same two settings (read back after saving: a
  setting row that is not there yet would otherwise drop the value
  silently). Changing them lists the change, shows the save bar and asks
  before leaving; Undo puts the saved values back. Until they are saved, a
  note says the examples and the list are for the saved root.
- **Where hotels go.** The pattern with the chosen root, and three examples
  from the destinations sold: a resort whose category exists, a new resort,
  a new country.
- **The destinations sold**, by country, as a product run takes them (the
  whitelist, or the selected countries minus the excluded resorts), with
  their resorts, hotels, products and the category each goes to, from the
  resolver's dry run (`HotelCategoryResolver::preview()`, which creates and
  remembers nothing):
  - AUTO: remembered by ID;
  - FOUND: not remembered yet, but its parent has a category with that
    name, which the first hotel uses;
  - NOT YET: created with the destination's first hotel;
  - SAME PLACE: another spelling of a resort, sharing its category;
  - NOT ADDED: no root category.

  "To move" counts the products whose main category is not the one the rule
  gives them; phase 3 moves them. Search by country or resort; filters for
  Not created yet, Needs a look and To move.
- **Needs a look**: a disabled or hidden category, and a remembered one that
  was deleted or moved out of the root (shown with where it is now).
- **Test a hotel**: a code (NVT10482) or part of a name; shows each level,
  where the hotel goes, and where its product is now. Nothing is created.
- Saving never moves a product.
- The "no root category" warning on the other Novoton pages and the settings
  page now links to this page.

### Phase 3 — move existing products (screen 2)

- By country, with counts. Products someone placed by hand stay where they
  are unless that box is ticked.
- Replace the category (the default), or add the new one and keep the old
  one as an extra category.
- Runs in batches of 50, writes each move to the sync log, then deletes the
  old categories left empty.
  - Products always move first, and only empty categories are deleted:
    deleting a category takes its products with it. CS-Cart sends a product
    whose only category is deleted to the Trash, and Multi-Vendor deletes it.
- If the SEO settings put the category in product URLs, moved products get
  new URLs. Check that the SEO add-on redirects the old ones before moving.

### Later

- Sphinx and Eurosite on the same resolver.
- "Also list in" extra categories.

## 5. Phase 1 — what changed

| File | Change |
|---|---|
| `addon.xml` | The two settings; the textarea removed; `?:novoton_categories` created at install and dropped at uninstall |
| `var/langs/{en,ro}/addons/novoton_holidays.po` | Setting labels and the warnings |
| `func.php` | `fn_settings_variants_addons_novoton_holidays_hotels_category_id()` |
| `src/Services/ConfigProvider.php` | `getHotelsCategoryId()`, `isCountryNamesPerLanguage()`; `getCategoryForCountry()` removed |
| `Constants.php`, `functions/hotels.php`, `src/Helpers/ProductFactory*.php` | The `{country}/Litoral {country}` path helpers removed |
| `src/Services/Categories/` | `HotelCategoryResolver`, `CategoryTreeInterface`, `CsCartCategoryTree`, `CountryNames`, `WaitingHotels` |
| `src/Repository/CategoryMemoryRepository*.php` | The remembered categories |
| `src/Repository/HotelSearchRepository*.php` | `countUnlinkedWithPrices()` for the warning |
| `src/Cron/Commands/AddProductsCommand.php`, `src/Cron/Commands/OffersUpdateCommand.php`, `src/Services/AdminCronService.php` | Use the resolver; with no root, link existing products and list the rest as waiting |
| `hooks/cart_hooks.php` | The warning on Novoton admin pages and on the settings page |
| `js/addons/novoton_holidays/func.js` | The textarea's styling removed |
| `addon-travel-core/.../src/Install/SettingsMigrator.php` | Retire `country_category_map` |
| `tests/` | The resolver (store fakes in `tests/Support`), country names, the waiting count, the settings and table shape, the warning, and a product run with no root |

## 6. Phase 2 — what changed

| File | Change |
|---|---|
| `controllers/backend/novoton_categories.php` | The page (`manage`) and saving the two settings (`save`) |
| `design/backend/templates/addons/novoton_holidays/views/novoton_categories/manage.tpl`, `components/category_level.tpl`, `components/category_test.tpl` | The page; Travel Core's destination picker styles for the layout, summary, chips and save bar |
| `design/backend/css/addons/novoton_holidays/categories.css`, `js/addons/novoton_holidays/categories.js` | The page's own styles; the search, filters, opening a country and the unsaved changes |
| `src/Services/Categories/HotelCategoryResolver.php` | `preview()`: the lookup without creating or remembering; `categoryFor()` shares its steps |
| `src/Services/Categories/CategoryTreeInterface.php`, `CsCartCategoryTree.php` | `describe()`: name, status and path of several categories in one query |
| `src/Services/Categories/CategoriesPage.php`, `CategoryPaths.php` | The page's data, built from plain data and tested without a store |
| `src/Repository/CategoryPageRepository.php` | The products' places, and the hotels "Test a hotel" finds |
| `schemas/menu/menu.post.php`, `schemas/menu/actions.post.php`, `schemas/permissions/admin.post.php` | The menu item, the tab, `manage_catalog` for both modes |
| `hooks/cart_hooks.php` | The warning links to the page, and is not shown on it |
| `var/langs/{en,ro}/addons/novoton_holidays.po` | The page's words |
| `tests/`, `tests/js/novoton-categories.test.mjs` (repo root) | The dry run matches what a run does, the page data, the repository, the warning, and the page's script |

## 7. Checking it on a store

1. **No root chosen.** Run `mode=add_hotels_as_products`. The output starts
   with the warning, hotels whose product exists are LINKED, the others are
   WAITING, and nothing is created. The Novoton pages and the settings page
   show the warning with the number of hotels waiting.
2. **Choose "Hotel" as the root.** The next run creates Hotel › Bulgaria ›
   Sunny Beach and the products in it. A second run creates no categories.
3. **Rename "Sunny Beach".** Its next hotel still goes to the renamed
   category.
4. **Delete Hotel › Bulgaria › Sunny Beach.** Its next hotel creates it
   again, inside the root.
5. **Open Novoton → Categories.** The destinations sold are listed with
   their categories: AUTO with an ID where they exist, NOT YET where the
   first hotel creates them. "Test a hotel" with a hotel code shows the same
   path the next run uses, and creates nothing (compare Products →
   Categories before and after).
6. **Disable a resort's category.** The page counts it under Needs a look
   and says its hotels do not show in the store.
7. **Choose another root on the page, without saving.** The pattern
   follows, the save bar appears, and leaving the page asks first. Save: the
   settings page shows the same root, and no product moved.
