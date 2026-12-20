# SEO 404 Monitor & Redirect Manager — plan

A new add-on in `addon-seo-404-monitor-redirect-manager/`. It logs the URLs
that end in "Page not found", suggests the closest product, category or page
for each, and answers old URLs with exact, wildcard or regex rules (301, 302
or 410). It works next to the core SEO add-on: core SEO answers first, and
only rules marked **Override** can take a URL that core SEO or a live page
would answer. It also has CSV import and export, migration presets and a
URL test tool. It is modelled on the feature list of the marketplace add-on
"404 Monitor & Redirect Manager" 1.0.3. It is our own design, and it reuses
core SEO's privileges, redirect form and pickers.

Status: **proposed** on 2026-12-20. No code yet. The open questions are in
§10.

Mockup (the owner's canvas, private until shared):
https://claude.ai/artifact/K5p49gYiThCGWr8TvPGwzb

## 1. What exists today

| Area | Today |
|---|---|
| Core SEO redirects | `?:seo_redirects` (src, dest, type p/c/a/s/e, object_id, company_id, lang_code). Always 301, no hit counter, no wildcard or regex. Answered in `fn_seo_get_route()` (hook `get_route`, seo priority 1800) once no SEO name matched. When a product's, category's or page's SEO name changes, core adds a 301 from the old name by default. This also happens when `fn_update_product()` is called by Travel Core's SEO templates. |
| Core SEO privileges | `view_seo_rules` / `manage_seo_rules` (section website, group seo), installed by the seo add-on. |
| 404 log | None. No add-on logs 404s. |
| Closed-hotel redirects | Travel Core: `controllers/frontend/products.pre.php` asks `ClosedHotelRedirects::urlFor()` and answers a 301 (`fn_redirect(…, false, true)`) to a chosen product or the resort category. Data: `?:travel_hotel_availability.redirect_to` / `redirect_from`, active map cached in `storage_data` `travel_core_closed_redirects`, refreshed daily. Policy (`docs/novoton-availability-gaps-plan.md` §7.4): never 404 or 410 for a hotel page with backlinks. |
| URLs that die without a redirect | Sphinx `DeduplicateCommand` deletes duplicate products (core then drops their SEO names and 301s); the destination whitelists (Eurosite, Sphinx, Novoton) and Novoton's bulk disable set products to D; Novoton uninstall can delete every hotel; the old `*_booking.search?hotel_id=` URLs now 404 on purpose (`docs/hotel-page-design-a-plan.md`). |
| Other redirects | Booking, checkout, payment (NETOPIA) and login redirects. They are flow, not SEO, and stay where they are. |
| Server rules | None: `docker/fullstore/apache-cscart.conf` only turns on mod_rewrite. |

## 2. Identity — proposed

| Item | Proposal |
|---|---|
| Folder | `addon-seo-404-monitor-redirect-manager/` |
| Add-on id | `euph_seo404`. Functions `fn_euph_seo404_*`, tables `?:euph_seo404_*`, namespace `Tygh\Addons\EuphSeo404\`, `.po` keys `euph_seo404.*` |
| Name | SEO 404 Monitor & Redirect Manager / Monitor 404 SEO și manager de redirecționări |
| Compatibility | **CS-Cart 4.22.1 or newer** (decided by the owner on 2026-12-20), PHP 8.3, no `<max>`. All editions; Multi-Vendor vendors are refused. |
| Dependencies | `<dependencies>seo</dependencies>`, `<priority>2100</priority>` (after seo) |
| Privileges | None of its own: every page uses `view_seo_rules` (GET) and `manage_seo_rules` (POST), so administrators in a user group get in. |
| Model to copy | `Addon-euph-profile_types` (src/ + `Db\Database` + FakeDatabase tests + per-mode permissions + `.po` self-heal), `addon-euph-pages-in-blocks` (README, install guard tests, docs/screens). |

## 3. How a storefront URL is answered — proposed

Canvas artboard 7. Order the administrator sees: **override rule → live page
→ core 301 → add-on rules (exact, then wildcard and regex by priority) →
404, logged, or 410**.

| Step | Hook | What it does |
|---|---|---|
| 0 | `get_route` at priority 1500 (before seo) | Saves the raw `REQUEST_URI` and the language from its prefix. Core seo rewrites `REQUEST_URI` later, so every later step reads this saved copy. |
| 1 | same | **Override rules** only (GET/HEAD, storefront, not AJAX). 301/302: `$result = [INIT_STATUS_REDIRECT, url, false, is301, otherHost]`, `$is_allowed_url = true`. 410: `$req = ['dispatch' => '_no_page']` **and** `$is_allowed_url = true`, so seo cannot resolve the live page again. |
| 2 | seo `get_route` (1800) | Core, unchanged: lower-case 301, live SEO name, core 301, else `_no_page`. |
| 3 | `get_route_runtime` | Only when the dispatch is `_no_page` and core gave no redirect (a pure lower-case fix may be replaced). Exact rules are looked up by hash, then patterns by priority. Object targets go out in dispatch form through `fn_generate_seo_url_from_schema()`, with `$req['sl']` set, because `CART_LANGUAGE` does not exist yet. |
| 4 | `before_dispatch` / `dispatch_before_send_response` | A product, category or page that 404s inside its controller (disabled product on a live SEO name). Exact and override rules on the saved URI redirect only if no header and no output were sent yet; otherwise the URL is only logged. 410 status, `X-Robots-Tag: noindex`, `Cache-Control: no-store` and `X-Cache-TTL: 0` on 404 and 410. |
| 5 | shutdown function (`fastcgi_finish_request()` first) | Log upsert, rule hit upsert, 1-in-200 maintenance tick. `fn_redirect()` ends in `exit`, so the `complete` hook cannot count redirect hits. |

Every storefront hook body runs inside `try/catch (\Throwable)`: on error the
store behaves as core does, and the error is logged at most once an hour.

## 4. Rules — proposed

- **Match:** exact (hash lookup), wildcard (`*` → `$1`…), regex (body
  without delimiters, case option). Query mode: ignore, pass through (default;
  tracking keys dropped) or exact (for WooCommerce `?p=123`).
- **Answer:** 301 (default), 302 (sent with `no-store`), 410 (no target).
- **New URL**, as in the core "New Redirect" form: Custom, Category,
  Product, Page, Blog category, Article, plus **Same SEO name** (`$1` is
  looked up in `?:seo_names`) and **No new URL** (410). The `+` buttons open
  core's own pickers: Select categories, Add products, Add pages and Add blog
  categories, with articles using the pages picker for blog posts. Object
  targets follow the object's current SEO name.
- **Scope:** storefront (`company_id`, 0 = all) and language (`''` = all).
  Priority, Override, note, status.
- **Checks on save** (form, CSV, presets and bulk): invalid or unsafe regex
  (length cap, banned constructs, timed probe; any `preg` error at runtime
  skips the rule), self-redirect, loops (up to 10 hops through our rules, core
  301s and Travel Core), missing, inactive or not-shared target, external host
  without permission. Warnings: chain (offer to point straight at the end),
  shadowed by a core 301, "live page and Override off, so it never runs", and
  "Travel Core already redirects this page".
- **Captures are cleaned** before substitution: no leading `/` or `\`, no
  CR/LF. The URL is parsed again after substitution, and a host change skips
  the rule. This blocks `//evil.com` open redirects.
- **Plain 301s stay in core:** an exact 301 to a URL or object can be saved
  with "Save as a core SEO redirect" (`fn_seo_update_redirect()`). The add-on
  never writes `?:seo_redirects` without that explicit action.
- **Compiled bundle** per storefront: exact map, override patterns, normal
  patterns bucketed by first segment. Kept in the Registry cache with a
  version stamp that is bumped on every rule write. Hit counters live in their
  own table, so a redirect never invalidates the cache.

## 5. 404 log — proposed

- One row per (storefront, language, normalised URL). Each row holds
  visitor hits, search-bot hits, first and last seen, the last referrer (host
  plus masked path, no query), status (new / ignored / redirected / fixed /
  gone) and the suggestion with its score. **No IP address and no user
  agent** are stored.
- **Traffic:** search engine bots (Googlebot, Bingbot, YandexBot,
  DuckDuckBot, Baiduspider, Applebot, Seznam, PetalBot, Qwant) are counted
  apart. Other bots, SEO and AI crawlers, HTTP libraries and scanners are
  skipped. So are probe paths (`/wp-*`, `/.env*`, `/.git*`, `xmlrpc.php`,
  `*.php` other than `index.php`) and assets. Core's `CRAWLER` constant is
  not used, because it also matches curl and monitors.
- **Exclusions from other add-ons:** schema `euph_seo404/exclusions`. The
  travel add-ons declare their booking, balance, export, tools and cron
  dispatches, which never log and never redirect.
- **URL normaliser** (one class, used by the log, rules, CSV, presets and
  the tester): decode, collapse slashes, strip the language prefix, lower
  case, strip core pagination, drop tracking parameters. It is idempotent.
- **Flood guards:** URL length cap, `max_rows` (default 20,000 per
  storefront), new URLs per minute (when APCu is present). Writes happen after
  the response. Emails and long tokens in paths and referrers are masked.
- **Retention:** 90 days (redirected rows are kept while their rule exists),
  through the lazy maintenance tick, a "Run maintenance now" button and an
  optional `cron.php` (repo convention).
- A redirected URL that 404s again reopens, marked "rule stopped working".

## 6. Suggestions — proposed

Computed in the admin only, never on the storefront 404. Bands: 100 exact
SEO name; 92 suffix or language variant; 70–89 fuzzy match on `seo_names`
(LIKE on the longest tokens, `similar_text`/Levenshtein on up to 200
candidates); 50–69 product, category or page name search; 40 parent segment
is a category. Only active objects shared with the storefront, in the row's
language, are candidates. Computed in AJAX chunks while the log page shows,
by a "Compute suggestions" task, and in the maintenance tick. Bulk redirect
uses ≥ 80 by default. Travel Core can add a provider (`euph_seo404_suggest`)
that slugifies the old URL with `fn_travel_core_slugify()`, for slugs written
before the diacritics fix.

## 7. Screens — proposed (canvas artboards 1–6)

Menu: Website › **404 & redirects** (position 510), and the add-on
settings from the gear. The layout is the CS-Cart 4.22 admin: sidebar, back
arrow and title, gear and blue button on the right, gray tab bar (404 log ·
Redirect rules · Import / export · Test a URL), and forms with labels on the
left.

| # | Screen | Notes |
|---|---|---|
| 1 | 404 log | Tiles, filters (status, visitors/bots, has suggestion), per row: URL and referrer, hits split, first and last seen, suggestion chip with score, "Redirect 301" or "Edit…"; bulk bar (redirect to suggestions, 410, ignore, delete). |
| 2 | Redirect rules | "Core SEO first" banner with the core 301 count and link; priority, match chip, Override chip, target chip, code, scope, hits, origin (manual, 404 log, CSV, preset, Travel Core read-only), status; chain, self and loop badges. |
| 3 | Add / edit rule | The core "New Redirect" form extended (§4), "Try this rule" with captures, checks panel, "Save as a core SEO redirect" for plain exact 301s. |
| 4 | Test a URL | Live answer hop by hop (curl, no redirect following, only the storefront's own hosts, 5 s timeout, not logged), how each hop was decided, "Fix the chain", "Copy as cURL". |
| 5 | Import / export | Presets (Shopify, WooCommerce, .html on/off) with preview, CSV check-only run then import, row results, error download, batch undo; export of rules, the log and core 301s (read-only). Cells that start with `= + - @` get a leading quote. |
| 6 | Add-on settings | Apply rules (master switch), default code, chain warning, automatic redirects, logging, bots, query string, ignored URLs, retention, suggestions; status, version, requirements. |

## 8. Redirects already in the other add-ons — proposed (canvas artboard 8)

The owner asked whether existing SEO rules and redirects can move here so
everything is in one place.

| Found | Decision |
|---|---|
| Travel Core closed-hotel 301 | **Step 1:** listed read-only in the rules list, the test tool and the chain checks, through a provider that reads Travel Core's active map; no Travel Core change. **Step 2, if the owner wants it (Q2):** storage, answering and hit counts move here as override rules. Travel Core keeps its conditions (automatic mode, Hidden, no future bookings, open balances, grace months) and calls `RedirectRegistrar::sync('travel_core', …)`. Its `products.pre.php` stays as the fallback while this add-on is off. 410 is refused for hotel products either way. |
| SEO names re-rendered by the SEO templates and syncs | Core already adds the 301 (§1). Nothing to move; the add-on lists, exports and chain-checks those core 301s. To confirm once on a 4.22.1 store with a bulk "Apply templates now". |
| Duplicate deleted (Sphinx) | Small call before the delete: `captureObjectUrls()` + `register()` → 301 to the product kept. |
| Product disabled by a whitelist or bulk disable | Optional setting (off): 301 to the main category, removed when enabled again. Off: the 404 log catches it with a suggestion. |
| Old `*_booking.search?hotel_id=` URLs | Migration preset "Travel: old hotel-search URLs" (GET only, never AJAX); each supplier resolves its hotel id through hook `euph_seo404_resolve_target`. |
| Booking, checkout, payment, login redirects; SEO templates themselves | Stay where they are. |

The door for other add-ons is one service with `register`, `unregister`
and `sync(originAddon, rules)`. Rules owned by another add-on are read-only
here, and each caller checks `class_exists` first.

## 9. Data model — proposed (InnoDB, utf8mb4, commented columns)

- `?:euph_seo404_rules`: rule_id, company_id, lang_code, match_type,
  source, source_norm, source_hash, query_mode, http_code, target_type,
  target_value, object_id, is_external, priority, is_override, status, flags,
  origin, origin_ref, active_from, batch_id, note, created/updated at/by.
  `UNIQUE(company_id, lang_code, match_type, source_hash)`.
- `?:euph_seo404_rule_hits`: rule_id, day, hits.
- `?:euph_seo404_log`: log_id, company_id, lang_code, url_hash, url,
  hits_visitors, hits_bots, first_seen, last_seen, ref_host, ref_path,
  ref_internal, status, rule_id, suggest_type, suggest_object_id,
  suggest_score, suggested_at. `UNIQUE(company_id, lang_code, url_hash)`.
- `?:euph_seo404_batches`: imports, presets and bulk runs, for undo.
- Uninstall drops these tables and the `euph_seo404_%` storage keys. It
  never touches `?:seo_redirects` or `?:privileges`.

## 10. Open questions for the owner

1. **Version** — decided: CS-Cart 4.22.1 or newer. The local docker store is
   4.21.2, so a 4.22.1 store is needed for the hook smoke test and the curl
   scenarios.
2. **Travel Core closed-hotel 301:** step 1 only (read-only here), or step 2
   as well (move storage and answering here)?
3. **Add-on id** `euph_seo404`, menu item "404 & redirects" under Website?
4. **Same SEO name as a global fallback** (any 404 whose last segment is a
   live SEO name gets a 301): off by default?
5. **Controller-level 404s** (disabled product on a live URL), step 4 in §3:
   on by default once checked on a 4.22.1 store?
6. **External targets** off by default; other own storefronts allowed?
7. **Retention** 90 days, 20,000 URLs per storefront; referrer kept as host
   plus masked path?
8. **"Save as a core SEO redirect"** and a CSV "import into core" option:
   wanted?
9. **Full Page Cache (Varnish):** used on the live store? If so, we need one
   install to confirm its purge API; until then the add-on shows a "clear the
   cache" notice after an override or 410 rule is saved.
10. **Supplier hooks** (dedup, whitelist disable, hotel-search preset):
    in the first release, or later?

## 11. Steps

| # | Step | Status |
|---|---|---|
| 0 | Decisions (§10), mockups approved, hook smoke test on 4.22.1 (override 410, saved URI, late redirect headers) | next |
| 1 | Skeleton: addon.xml, SQL, `.po` en/ro, permissions on the core SEO privileges, menu and tabs, empty pages, CI registration (ci.yml job + qodana needs + lint, composer scripts, phpstan, php-cs-fixer, rector, qodana paths, package/deploy/link scripts) | proposed |
| 2 | 404 log: saved URI, classifier, upsert after the response, flood guard, retention, log page | proposed |
| 3 | Rules engine: normaliser, matcher, bundle, steps 1–3 of §3, 301/302/410, hit counters, rules list and editor with core pickers and checks, one-click from the log | proposed |
| 4 | Suggestions, bulk redirect, batches and undo | proposed |
| 5 | CSV import/export and the presets | proposed |
| 6 | Test tool (trace and live) | proposed |
| 7 | Controller-level 404s, cache notice, Travel Core provider, "Save as a core SEO redirect", README and screens | proposed |
| 8 | Supplier hooks (§8) and, if chosen, moving the closed-hotel 301 | proposed |

Each step runs the gates in `CLAUDE.md` before a push. The PR is checked on
Qodana after each push.
