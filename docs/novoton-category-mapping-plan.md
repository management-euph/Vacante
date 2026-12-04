# Novoton hotel categories under one root — plan

**Status:** Agreed 2026-12-04. Phase 1 done; phases 2 and 3 to do.
**Scope:** Novoton only. Sphinx and Eurosite already put hotels under a root
category of their own (`hotels_category_id`); they can move onto the shared
parts later (§5).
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

### Phase 2 — Novoton → Categories page (screen 1)

- The root category and the per-language option on one page. They are still
  saved as the settings above.
- The destinations sold, by country, with their resorts, product counts and
  categories. Badges: AUTO (created by the add-on), SAME PLACE (already
  where the rule puts it) and NOT YET (created with the destination's first
  hotel).
- Warnings for a disabled category, and for a destination whose remembered
  category has left the root.
- "Test a hotel": shows where a hotel code would go, without creating
  anything.
- Saving never moves a product.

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

## 6. Checking it on a store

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
