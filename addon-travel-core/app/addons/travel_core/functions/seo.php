<?php

declare(strict_types=1);
/***************************************************************************
 *                                                                          *
 *   (c) 2024-2026 VacanteLitoral.ro                                       *
 *                                                                          *
 *   Location: app/addons/travel_core/functions/seo.php                    *
 *                                                                          *
 ***************************************************************************/

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

/**
 * SEO template subsystem — placeholder rendering, per-language template
 * resolution, and the per-product / bulk write paths. Shared by every
 * provider add-on; extracted from functions/hotels.php (god-file ratchet).
 *
 * Everything works by template set: what one tab of a supplier's SEO
 * Templates page edits. "sphinx_holidays" is Sphinx's hotels (a set is
 * named after its add-on, as before types came), "sphinx_holidays:circuits"
 * its circuits. See "Template sets" below.
 */

/**
 * Apply a text modifier to a value.
 *
 * Supported modifiers: lower, upper, title, capitalize, trim, slug,
 * first, last, abs, round, strip_tags.
 *
 * Usage in templates: {{name|upper}}, {{price|round}}, {{city|title}}
 *
 * @param string $value The raw placeholder value
 * @param string $modifier Modifier name (case-insensitive)
 * @return string Modified value
 */
function fn_travel_core_apply_modifier(string $value, string $modifier): string
{
    return match (strtolower($modifier)) {
        'lower' => mb_strtolower($value, 'UTF-8'),
        'upper' => mb_strtoupper($value, 'UTF-8'),
        'title' => mb_convert_case($value, MB_CASE_TITLE, 'UTF-8'),
        'capitalize' => mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($value, 1, null, 'UTF-8'),
        'trim' => trim($value),
        'slug' => fn_travel_core_slugify($value),
        'first' => mb_substr($value, 0, 1, 'UTF-8'),
        'last' => mb_substr($value, -1, 1, 'UTF-8'),
        'abs' => (string) abs((float) $value),
        'round' => (string) round((float) $value),
        'strip_tags' => strip_tags($value),
        default => $value,
    };
}

/**
 * Truncate a string at a word boundary, appending ellipsis if needed.
 *
 * @param string $value The string to truncate
 * @param int $maxLength Maximum length (0 = no limit)
 * @param string $ellipsis Suffix when truncated (default: empty)
 * @return string Truncated string
 */
function fn_travel_core_truncate_seo(string $value, int $maxLength, string $ellipsis = ''): string
{
    if ($maxLength <= 0 || mb_strlen($value, 'UTF-8') <= $maxLength) {
        return $value;
    }

    $cut = mb_substr($value, 0, $maxLength - mb_strlen($ellipsis, 'UTF-8'), 'UTF-8');
    // Find last space to avoid cutting mid-word
    $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
    if ($lastSpace !== false && $lastSpace > $maxLength * 0.6) {
        $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
    }

    return rtrim($cut, ' .,;:-') . $ellipsis;
}

/**
 * Build a star rating emoji string (e.g., 4 → "★★★★").
 *
 * @param int $stars Number of stars (0-5)
 * @return string Unicode star characters
 */
function fn_travel_core_build_star_emoji(int $stars): string
{
    return str_repeat('★', max(0, min(5, $stars)));
}

/**
 * Render an SEO template by replacing {{placeholder}} tokens with values.
 *
 * Supports pipe modifiers: {{name|upper}}, {{city|lower}}, {{price|round}}.
 * Arrays are joined as comma-separated (first 3 items).
 * Leftover unreplaced tokens are removed, and a sentence left with no value at all.
 * Dangling separators are cleaned up.
 * Extra spaces are collapsed.
 *
 * @param string $pattern Template string with {{placeholder}} tokens
 * @param array<string, mixed> $placeholders Key => value map (keys without braces)
 * @return string Rendered string, trimmed
 */
function fn_travel_core_render_seo_template(string $pattern, array $placeholders): string
{
    if ($pattern === '') {
        return '';
    }

    // Resolve array placeholders to strings upfront
    $resolved = [];
    foreach ($placeholders as $key => $value) {
        if (is_array($value)) {
            $resolved[$key] = implode(', ', array_slice(array_filter(array_map(
                static fn ($item): string => trim(TypeCoerce::toString($item)),
                $value,
            )), 0, 3));
        } else {
            $resolved[$key] = TypeCoerce::toString($value);
        }
    }

    // A sentence whose placeholders are all empty says nothing ("Departures from .")
    $pattern = (string) preg_replace_callback(
        '/[^.!?<>]*\{\{[^.!?<>]*[.!?]/',
        static function (array $sentence) use ($resolved): string {
            preg_match_all('/\{\{([a-z_][a-z0-9_]*)/', $sentence[0], $keys);
            foreach ($keys[1] as $key) {
                if (($resolved[$key] ?? '') !== '') {
                    return $sentence[0];
                }
            }

            return '';
        },
        $pattern,
    );

    // Replace {{key}} and {{key|modifier}} in one pass
    $result = (string) preg_replace_callback(
        '/\{\{([a-z_][a-z0-9_]*)(?:\|([a-z_]+))?}}/',
        function ($m) use ($resolved) {
            $value = $resolved[$m[1]] ?? '';
            if (isset($m[2])) {
                $value = fn_travel_core_apply_modifier($value, $m[2]);
            }
            return $value;
        },
        $pattern,
    );

    // Clean up dangling separators left by empty placeholders
    $result = (string) preg_replace('/,(?:\s*,)+/', ',', $result);      // "a, , , b" → "a, b"
    $result = (string) preg_replace('/\s*-\s*,/', ',', $result);        // "- ," → ","
    $result = (string) preg_replace('/,\s*-\s*/', ' - ', $result);      // ", -" → " - "
    $result = (string) preg_replace('/^\s*[-,]\s*/', '', $result);       // leading separator
    $result = (string) preg_replace('/\s*[-,]\s*$/', '', $result);       // trailing separator
    $result = (string) preg_replace('/\(\s*\)/', '', $result);           // empty parentheses
    $result = (string) preg_replace('/\s*-\s*-\s*/', ' - ', $result);   // double dashes
    $result = (string) preg_replace('/\s*:\s*([.,;!?]|$)/', '$1', $result); // "by plane: ." → "by plane."

    // Collapse multiple spaces and trim
    return trim((string) preg_replace('/\s{2,}/', ' ', $result));
}

/**
 * Render an SEO template and convert the result to a URL-safe slug.
 *
 * @param string $pattern Template string with {{placeholder}} tokens
 * @param array<string, mixed> $placeholders Key => value map (keys without braces)
 * @param string $langCode the address's language: "&" reads "si" in Romanian, "and" otherwise
 * @return string URL-safe slug
 */
function fn_travel_core_render_seo_slug(string $pattern, array $placeholders, string $langCode = ''): string
{
    $rendered = fn_travel_core_render_seo_template($pattern, $placeholders);
    if ($rendered === '') {
        return '';
    }

    return fn_travel_core_slugify($rendered, null, $langCode);
}

/**
 * A URL-safe address for $value, as CS-Cart makes one: letters with marks
 * become plain ones ("Gözde Çalış Țărănesc" → "gozde-calis-taranesc"),
 * "&" a word ("and", "si"), quotes go, spaces and other signs dashes; then CS-Cart's own
 * fn_generate_name() (app/functions/fn.common.php) sees it, for its
 * generate_name hooks.
 *
 * The address is made whole first: fn_generate_name() converts letters
 * only through its literal_converter table, and drops whatever is left
 * outside a-z 0-9 - . (a space becomes a dash only if the table says so).
 * The generator used to be looked up as fn_generate_seo_name(), which
 * CS-Cart does not define: marked letters were cut out ("g-zde").
 *
 * @param (callable(string): mixed)|null $generate CS-Cart's generator; null = fn_generate_name when defined
 * @param string $langCode the address's language: "&" reads "si" in Romanian ("hotel-si-spa"), "and" otherwise
 */
function fn_travel_core_slugify(string $value, ?callable $generate = null, string $langCode = ''): string
{
    $plain = class_exists(\Transliterator::class)
        ? \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($value)
        : null;
    if (!is_string($plain)) {
        $plain = strtr($value, [
            'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
            'Ă' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ş' => 'S', 'Ț' => 'T', 'Ţ' => 'T',
            'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'İ' => 'I', 'ö' => 'o', 'ü' => 'u',
            'Ç' => 'C', 'Ğ' => 'G', 'Ö' => 'O', 'Ü' => 'U', 'ä' => 'a', 'Ä' => 'A', 'ß' => 'ss',
        ]);
    }
    // CS-Cart's own punctuation (literal_converter/general.php): "&" is a
    // word ("and"; "si" in a Romanian address), quotes go, so a name stays
    // one word ("O'Hara" → "ohara", "McDonald's" → "mcdonalds"), with the
    // signs suppliers type for an apostrophe (` ´ ʼ; ’ ‘ are ' by now).
    $and = strtolower(substr($langCode, 0, 2)) === 'ro' ? 'si' : 'and';
    $plain = strtr($plain, ['&' => '-' . $and . '-', "'" => '', '"' => '', '`' => '', '´' => '', 'ʼ' => '']);
    $slug = (string) preg_replace('/[^a-z0-9-]+/', '-', mb_strtolower($plain, 'UTF-8'));
    $slug = trim((string) preg_replace('/-{2,}/', '-', $slug), '-');

    if ($generate === null && function_exists('fn_generate_name')) {
        $generate = static fn (string $text): mixed => fn_generate_name($text);
    }
    if ($generate !== null && $slug !== '') {
        $name = TypeCoerce::toString($generate($slug));
        if ($name !== '') {
            return $name;
        }
    }

    return $slug;
}

// ============================================================================
// Template sets
// ============================================================================
//
// A template set is a supplier's product type: its hotels, named after the
// add-on ("sphinx_holidays", as before types came), or another type,
// "<addon>:<type>" ("sphinx_holidays:circuits"). Each set has its own
// templates, ticks and overwrite mode, stored on their own (below), and its
// own built-in templates and placeholders: the add-on's
// fn_<addon>_seo_defaults() and fn_<addon>_seo_placeholders(), called with
// the type for a type's set ("circuits"). The types are those the add-on's
// fn_<addon>_seo_page() names ('types'); the hotels alone when it names none.
// A supplier's "packages" set is its hotels' with a departure ahead: it
// writes only their page title, meta description and keywords (PackageSeo).

/**
 * A set's add-on and type: "sphinx_holidays" → [sphinx_holidays, hotels],
 * "sphinx_holidays:circuits" → [sphinx_holidays, circuits].
 *
 * @return array{0: string, 1: string}
 */
function fn_travel_core_seo_set_parts(string $set): array
{
    $parts = explode(':', $set, 2);
    $type = strtolower(trim($parts[1] ?? ''));

    return [trim($parts[0]), $type === '' ? 'hotels' : $type];
}

/** The set of an add-on's type: the add-on's own name for its hotels. */
function fn_travel_core_seo_set(string $addon, string $type): string
{
    return $type === '' || $type === 'hotels' ? $addon : $addon . ':' . $type;
}

/**
 * The types an add-on's SEO Templates page has a tab for, in its order
 * (fn_<addon>_seo_page()['types']); the hotels alone when it names none.
 *
 * @return non-empty-list<string>
 */
function fn_travel_core_seo_types(string $addon): array
{
    $types = [];
    foreach (TypeCoerce::toStringList(_travel_core_seo_page_of($addon)['types'] ?? []) as $type) {
        if (preg_match('/^[a-z][a-z_]*$/', $type) === 1 && !in_array($type, $types, true)) {
            $types[] = $type;
        }
    }

    return $types === [] ? ['hotels'] : $types;
}

/**
 * The type a provider's page shows: the one asked for ($_REQUEST['type'])
 * when the add-on has it, else its first.
 *
 * @param array<mixed> $request
 */
function fn_travel_core_seo_page_type(string $addon, array $request): string
{
    $types = fn_travel_core_seo_types($addon);
    $asked = strtolower(TypeCoerce::toString($request['type'] ?? ''));

    return in_array($asked, $types, true) ? $asked : $types[0];
}

/**
 * What a set's provider function gives: fn_<addon>_seo_<what>(), with the
 * type for a type's set. null when the add-on has no such function, or no
 * such type: a type the add-on does not name never gets its hotels' answer.
 */
function _travel_core_seo_call(string $set, string $what): mixed
{
    [$addon, $type] = fn_travel_core_seo_set_parts($set);
    $fn = 'fn_' . $addon . '_seo_' . $what;
    if ($addon === '' || !function_exists($fn)) {
        return null;
    }
    if ($type === 'hotels') {
        return $fn();
    }

    return in_array($type, fn_travel_core_seo_types($addon), true) ? $fn($type) : null;
}

/**
 * The placeholders as one language reads them. A value given as a closure,
 * fn (string $langCode): mixed, is that language's own ("iunie" for a
 * Romanian page, "June" for an English one); every other value is the same
 * in every language.
 *
 * @param array<string, mixed> $placeholders
 * @return array<string, mixed>
 */
function fn_travel_core_seo_placeholders_in(array $placeholders, string $langCode): array
{
    foreach ($placeholders as $key => $value) {
        if ($value instanceof \Closure) {
            $placeholders[$key] = $value($langCode);
        }
    }

    return $placeholders;
}

// ============================================================================
// SEO settings store — one per template set
// ============================================================================
//
// The overwrite mode, the six "Apply" ticks and every "<key>__<lang>" template
// live in CS-Cart's ?:storage_data as JSON: key travel_core_seo_<addon> for a
// supplier's hotels, travel_core_seo_<addon>_<type> for another type.
// The hotels' used to be written only through Settings::updateValue(), but
// these rows are declared in no addon.xml, and on live stores such writes land
// in the registry cache at best: a reload showed the built-in defaults again
// (the same failure the booking colors had, see
// fn_travel_core_save_appearance_colors). Those old Settings rows are still
// read for the hotels; a stored value wins over them.

function _travel_core_seo_storage_key(string $set): string
{
    [$addon, $type] = fn_travel_core_seo_set_parts($set);

    return 'travel_core_seo_' . $addon . ($type === 'hotels' ? '' : '_' . $type);
}

/**
 * The stored JSON map (one ?:storage_data read).
 *
 * @return array<string, string>
 */
function _travel_core_seo_stored(string $set): array
{
    $stored = [];
    if (function_exists('fn_get_storage_data')) {
        $raw = fn_get_storage_data(_travel_core_seo_storage_key($set));
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $stored[$key] = (string) $value;
            }
        }
    }

    return $stored;
}

/**
 * A set's saved SEO settings: the SEO store, over the add-on's old Settings
 * rows for its hotels (a type's set never had any: the add-on's settings
 * hold its hotels' templates).
 *
 * @return array<string, mixed>
 */
function fn_travel_core_seo_settings(string $set): array
{
    [$addon, $type] = fn_travel_core_seo_set_parts($set);

    return array_merge(
        $type === 'hotels' ? TypeCoerce::toStringMap(\Tygh\Registry::get('addons.' . $addon)) : [],
        _travel_core_seo_stored($set),
    );
}

/**
 * Merge values into the set's SEO store. A supplier's hotels' values are
 * also mirrored into the Registry (this request) and, best effort, into
 * the add-on's Settings, where they used to live.
 *
 * @param array<string, string> $values
 */
function _travel_core_seo_store(string $set, array $values): void
{
    if ($values === []) {
        return;
    }

    if (function_exists('fn_set_storage_data')) {
        $merged = array_merge(_travel_core_seo_stored($set), $values);
        fn_set_storage_data(
            _travel_core_seo_storage_key($set),
            (string) json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    [$addon, $type] = fn_travel_core_seo_set_parts($set);
    if ($type !== 'hotels') {
        return;
    }
    $settings = class_exists(\Tygh\Settings::class) ? \Tygh\Settings::instance() : null;
    if (is_object($settings) && method_exists($settings, 'updateValue')) {
        foreach ($values as $key => $value) {
            // auto_create: these settings aren't declared in addon.xml.
            $settings->updateValue($key, $value, $addon, true);
        }
    }
    $existing = \Tygh\Registry::get('addons.' . $addon);
    \Tygh\Registry::set('addons.' . $addon, array_merge(is_array($existing) ? $existing : [], $values));
}

// ============================================================================
// SEO Field Application — shared by all provider addons
// ============================================================================

/**
 * Field mapping: setting key → [template registry key, product_data key].
 */
/** @return array<string, array{0: string, 1: string}> */
function _travel_core_seo_field_map(): array
{
    return [
        'seo_field_product_name' => ['seo_product_name',     'product'],
        'seo_field_page_title' => ['seo_page_title',       'page_title'],
        'seo_field_meta_description' => ['seo_meta_description', 'meta_description'],
        'seo_field_meta_keywords' => ['seo_meta_keywords',    'meta_keywords'],
        'seo_field_name_slug' => ['seo_name_slug',        'seo_name'],
        'seo_field_full_description' => ['seo_full_description', 'full_description'],
    ];
}

/**
 * The "Apply" ticks of the fields a set writes (seo_field_page_title…): all
 * six, but a supplier's packages only their page title, meta description
 * and keywords (PackageSeo: a hotel's name, address and description stay
 * its Hotels templates').
 *
 * @return list<string>
 */
function fn_travel_core_seo_set_fields(string $set): array
{
    $map = _travel_core_seo_field_map();
    if (fn_travel_core_seo_set_parts($set)[1] !== 'packages') {
        return array_keys($map);
    }

    return array_keys(array_filter(
        $map,
        static fn (array $pair): bool => in_array($pair[1], \Tygh\Addons\TravelCore\Repository\PackageSeoRepository::FIELDS, true),
    ));
}

/**
 * Whether a set has an overwrite mode: a supplier's packages have none, they
 * write while a hotel has a departure ahead and give the Hotels texts back
 * after (PackageSeo).
 */
function fn_travel_core_seo_set_has_mode(string $set): bool
{
    return fn_travel_core_seo_set_parts($set)[1] !== 'packages';
}

/**
 * A set's overwrite mode: saved, else built in, else "override all".
 *
 * @param array<mixed> $settings fn_travel_core_seo_settings()
 * @param array<mixed> $defaults _travel_core_seo_defaults_of()
 */
function _travel_core_seo_mode_of(array $settings, array $defaults): \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode
{
    return \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode::tryFrom(
        TypeCoerce::toString(($settings['seo_overwrite_mode'] ?? '') ?: (($defaults['seo_overwrite_mode'] ?? '') ?: 'override_all')),
    ) ?? \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode::OverrideAll;
}

/** A set's overwrite mode (the Hotels tab's "fill only empty fields"…). */
function fn_travel_core_seo_overwrite_mode(string $set): \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode
{
    return _travel_core_seo_mode_of(fn_travel_core_seo_settings($set), _travel_core_seo_defaults_of($set));
}

/**
 * Resolve the template pattern for one field in one language.
 *
 * Templates are per-language ONLY: the admin-saved language value
 * (seo_page_title__ro) wins, then the set's built-in per-language default
 * (seo_page_title__ro in fn_<addon>_seo_defaults()), then the built-in base
 * default. Language-less STORED settings are deliberately not consulted —
 * the per-language keys are the single source of admin truth.
 *
 * @param array<mixed> $settings
 * @param array<mixed> $defaults
 */
function _travel_core_seo_template_for(array $settings, array $defaults, string $templateKey, string $langCode): string
{
    $stored = $settings[$templateKey . '__' . $langCode] ?? '';
    if (is_string($stored) && $stored !== '') {
        return $stored;
    }

    foreach ([$templateKey . '__' . $langCode, $templateKey] as $key) {
        $value = $defaults[$key] ?? '';
        if (is_string($value) && $value !== '') {
            return $value;
        }
    }

    return '';
}

/**
 * The template a set writes one product field with in one language (the
 * field as fn_travel_core_apply_seo_fields() returns it: 'full_description',
 * 'page_title'…). '' when its tick is off or its template is empty: the
 * field is then left to whoever else writes it (the Sphinx circuits sync
 * keeps an empty Full description in step with Sphinx's text).
 */
function fn_travel_core_seo_field_template(string $set, string $field, string $langCode): string
{
    $settings = fn_travel_core_seo_settings($set);
    $defaults = _travel_core_seo_defaults_of($set);
    $written = fn_travel_core_seo_set_fields($set);
    foreach (_travel_core_seo_field_map() as $toggleKey => [$templateKey, $productKey]) {
        if ($productKey !== $field || !in_array($toggleKey, $written, true)) {
            continue;
        }
        // As fn_travel_core_apply_seo_fields() reads the tick: saved, else built in, else on.
        $tick = TypeCoerce::toString($settings[$toggleKey] ?? '');
        if ($tick === '') {
            $tick = $defaults[$toggleKey] ?? '';
        }

        return $tick === '' || $tick === 'Y' ? _travel_core_seo_template_for($settings, $defaults, $templateKey, $langCode) : '';
    }

    return '';
}

/**
 * Apply SEO template fields to a product, respecting overwrite mode and field toggles.
 *
 * Returns only the product_data keys that should be written — callers merge
 * this into their own product data array before calling fn_update_product()
 * FOR THE SAME LANGUAGE they rendered for.
 *
 * Only the fields the set writes (fn_travel_core_seo_set_fields()). A hotel
 * product the Packages templates hold (PackageSeoRepository::holds(): it
 * has a departure ahead) keeps its page title, meta description and
 * keywords: its Hotels set leaves them out.
 *
 * @param string $set The template set: 'sphinx_holidays' (its hotels), 'sphinx_holidays:circuits'
 * @param array<string, mixed> $placeholders Key => value map for template rendering (a closure: per language, fn_travel_core_seo_placeholders_in)
 *        "_slug" => key => value map: what the address uses in place of those keys
 * @param int $productId 0 = new product (all enabled fields applied), >0 = existing
 * @param string|null $itemId The supplier's id of the hotel or circuit: appended to an address another product holds
 * @param string $langCode Storefront language to render for ('' = CART_LANGUAGE)
 * @return array<string, mixed> Product data keys to merge into fn_update_product()
 */
function fn_travel_core_apply_seo_fields(string $set, array $placeholders, int $productId = 0, ?string $itemId = null, string $langCode = ''): array
{
    if ($langCode === '') {
        $langCode = defined('CART_LANGUAGE') ? TypeCoerce::toString(CART_LANGUAGE) : 'en';
    }
    $settings = fn_travel_core_seo_settings($set);
    $placeholders = fn_travel_core_seo_placeholders_in($placeholders, $langCode);

    // Built-in template defaults exposed by the provider addon's func.php
    // (fn_<addon>_seo_defaults, given the type for a type's set). func.php is
    // loaded in every AREA — including the storefront cron context that
    // creates products — so these defaults are available even when the
    // templates were never saved. Used only as a fallback for blank/absent
    // settings; an admin-saved template always takes precedence.
    $defaults = _travel_core_seo_defaults_of($set);

    $fillIfEmpty = fn_travel_core_seo_set_has_mode($set) && $productId > 0
        && _travel_core_seo_mode_of($settings, $defaults) === \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode::FillIfEmpty;
    $written = fn_travel_core_seo_set_fields($set);
    // A hotel with a departure ahead has its page title, meta description
    // and keywords from its Packages templates (PackageSeo): its Hotels
    // templates leave them alone until its departures end.
    $packageFields = fn_travel_core_seo_set_parts($set)[1] === 'hotels' && $productId > 0
        && (new \Tygh\Addons\TravelCore\Repository\PackageSeoRepository())->holds($productId)
        ? \Tygh\Addons\TravelCore\Repository\PackageSeoRepository::FIELDS
        : [];

    // Load current product values once (only when needed for fill_if_empty)
    $current = [];
    $currentSlug = '';
    if ($fillIfEmpty) {
        $current = TypeCoerce::toStringMap(db_get_row(
            'SELECT product, page_title, meta_description, meta_keywords, full_description
             FROM ?:product_descriptions
             WHERE product_id = ?i AND lang_code = ?s',
            $productId,
            $langCode,
        ));
        $currentSlug = TypeCoerce::toString(db_get_field(
            "SELECT name FROM ?:seo_names WHERE object_id = ?i AND type = 'p' LIMIT 1",
            $productId,
        ));
    }

    $result = [];
    $fieldMap = _travel_core_seo_field_map();

    foreach ($fieldMap as $toggleKey => [$templateKey, $productKey]) {
        if (!in_array($toggleKey, $written, true) || in_array($productKey, $packageFields, true)) {
            continue;
        }
        // Check field toggle (default Y for backward compat)
        $enabled = ($settings[$toggleKey] ?? '') ?: (($defaults[$toggleKey] ?? '') ?: 'Y');
        if ($enabled !== 'Y') {
            continue;
        }

        // Fill-if-empty: skip if existing value is non-empty
        if ($fillIfEmpty) {
            $existingValue = ($productKey === 'seo_name')
                ? $currentSlug
                : TypeCoerce::toString($current[$productKey] ?? '');
            if (trim($existingValue) !== '') {
                continue;
            }
        }

        // Per-language pattern: stored language override → stored shared
        // setting → built-in language default → built-in base default.
        $template = _travel_core_seo_template_for($settings, $defaults, $templateKey, $langCode);

        // Render the field
        if ($productKey === 'seo_name') {
            // "_slug": values the address uses instead, so it does not change
            // when a text placeholder starts reading differently per language.
            $slugValues = is_array($placeholders['_slug'] ?? null) ? $placeholders['_slug'] : [];
            $rendered = fn_travel_core_render_seo_slug($template, [...$placeholders, ...TypeCoerce::toStringMap($slugValues)], $langCode);
            // Another product holding this address (two hotels of the same
            // name in one city) gets the hotel's (or circuit's) id appended.
            // This check used to need fn_generate_seo_name(), which CS-Cart
            // does not define: it never ran, and CS-Cart appended "-en" with
            // a notice instead.
            if ($itemId !== null && $rendered !== '') {
                $existing = db_get_field(
                    "SELECT object_id FROM ?:seo_names WHERE name = ?s AND type = 'p' AND object_id != ?i LIMIT 1",
                    $rendered,
                    $productId,
                );
                if ($existing) {
                    $rendered .= '-' . preg_replace('/[^a-z0-9]/', '', strtolower($itemId));
                }
            }
            $result[$productKey] = $rendered;
        } elseif ($productKey === 'full_description') {
            // An empty template means "the API description as it is". With no
            // description at hand either (e.g. a bulk apply that doesn't fetch
            // it), write nothing: an empty string would wipe the product's.
            $rendered = $template !== ''
                ? fn_travel_core_render_seo_template($template, $placeholders)
                : TypeCoerce::toString($placeholders['description'] ?? '');
            if (trim($rendered) === '') {
                continue;
            }
            $result[$productKey] = $rendered;
        } else {
            // Skip empty templates — don't write blank strings that would erase
            // values an admin or a previous run already populated.
            if ($template === '') {
                continue;
            }
            $result[$productKey] = fn_travel_core_render_seo_template($template, $placeholders);
        }
    }

    return $result;
}

/**
 * The six template setting keys (without toggles/mode) — the per-language
 * dimension applies exactly to these.
 *
 * @return list<string>
 */
function _travel_core_seo_template_keys(): array
{
    return array_map(
        static fn (array $pair): string => $pair[0],
        array_values(_travel_core_seo_field_map()),
    );
}

/**
 * Per-language form data for one tab (template set) of a provider's SEO
 * Templates admin page: the installed storefront languages plus each
 * language's EFFECTIVE template per field (stored override → shared legacy
 * value → built-in default), so the admin edits exactly what would render.
 *
 * @param array<string, mixed> $defaults The set's built-in templates (_travel_core_seo_defaults_of)
 * @return array{languages: array<string, string>, values: array<string, array<string, string>>}
 */
function fn_travel_core_seo_lang_form_data(string $set, array $defaults): array
{
    $languages = [];
    if (function_exists('fn_get_translation_languages')) {
        foreach ((array) fn_get_translation_languages() as $lc => $langRow) {
            $languages[TypeCoerce::toString($lc)] = TypeCoerce::toString(
                is_array($langRow) ? ($langRow['name'] ?? $lc) : $lc,
            );
        }
    }
    if ($languages === []) {
        $lc = defined('CART_LANGUAGE') ? TypeCoerce::toString(CART_LANGUAGE) : 'en';
        $languages = [$lc => strtoupper($lc)];
    }

    $settings = fn_travel_core_seo_settings($set);
    $values = [];
    foreach (array_keys($languages) as $langKey) {
        foreach (_travel_core_seo_template_keys() as $key) {
            $values[$langKey][$key] = _travel_core_seo_template_for($settings, $defaults, $key, $langKey);
        }
    }

    return ['languages' => $languages, 'values' => $values];
}

/**
 * Persist the per-language template fields posted as seo_lang[<lang>][<key>].
 *
 * Writes each value as "<key>__<lang>" into the set's SEO store
 * (_travel_core_seo_store: ?:storage_data; a supplier's hotels' also
 * mirrored into the Registry so the same request renders the fresh values).
 * Unknown languages and keys are ignored.
 *
 * @param array<mixed, mixed> $seoLang
 */
function fn_travel_core_seo_save_lang_templates(string $set, array $seoLang): void
{
    $validLangs = [];
    if (function_exists('fn_get_translation_languages')) {
        $validLangs = array_map(strval(...), array_keys((array) fn_get_translation_languages()));
    }

    $merged = [];
    foreach ($seoLang as $lcRaw => $fields) {
        $lc = TypeCoerce::toString($lcRaw);
        if (!is_array($fields) || ($validLangs !== [] && !in_array($lc, $validLangs, true))) {
            continue;
        }
        foreach (_travel_core_seo_template_keys() as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $merged[$key . '__' . $lc] = TypeCoerce::toString($fields[$key]);
        }
    }

    if ($merged !== []) {
        _travel_core_seo_store($set, $merged);
    }
}

/**
 * Render + write the per-language SEO fields for ONE existing product.
 *
 * Each language resolves its own templates (see
 * _travel_core_seo_template_for) and fill-if-empty inspects that language's
 * own current values. $extraFields (e.g. a provider's language-less
 * short_description) are merged into every language's write.
 *
 * @param string $set The template set ('sphinx_holidays', 'sphinx_holidays:circuits')
 * @param array<string, mixed> $placeholders
 * @param string|null $itemId The supplier's id of the hotel or circuit (fn_travel_core_apply_seo_fields)
 * @param list<string>|null $languages null = every storefront language
 * @param array<string, mixed> $extraFields
 * @return bool Whether any language produced fields and was written
 */
function fn_travel_core_seo_localize(string $set, array $placeholders, int $productId, ?string $itemId, ?array $languages = null, array $extraFields = []): bool
{
    if ($languages === null) {
        $languages = [defined('CART_LANGUAGE') ? TypeCoerce::toString(CART_LANGUAGE) : 'en'];
        if (function_exists('fn_get_translation_languages')) {
            $allLangs = fn_get_translation_languages();
            if (is_array($allLangs) && !empty($allLangs)) {
                $languages = array_keys($allLangs);
            }
        }
    }

    $wroteAny = false;
    foreach ($languages as $lang) {
        $lang = TypeCoerce::toString($lang);
        $seoFields = fn_travel_core_apply_seo_fields($set, $placeholders, $productId, $itemId, $lang);
        if ($seoFields === []) {
            continue;
        }
        fn_update_product(array_merge($extraFields, $seoFields), $productId, $lang);
        $wroteAny = true;
    }

    return $wroteAny;
}

/**
 * Bulk-apply a template set to all its existing products (a supplier's
 * linked hotels, or its circuits).
 *
 * Respects overwrite mode and field toggles. Uses fn_set_progress() (fn_travel_core_progress) for
 * CS-Cart's native progress bar in the admin panel.
 *
 * Provider addons supply their own data-fetching and placeholder-building
 * callables, keeping travel_core free of addon-specific SQL and class refs.
 * A row has the product_id, the supplier's id (hotel_id, or circuit_id) and
 * a name for the progress bar (hotel_name or name).
 *
 * @param string $set The template set ('sphinx_holidays', 'sphinx_holidays:circuits')
 * @param callable $fetcher fn(int $offset, int $batchSize): array — returns the rows
 * @param callable $placeholderBuilder fn(array $row): array — returns placeholder map
 * @return array{updated: int, skipped: int, total: int}
 */
function fn_travel_core_seo_bulk_apply(string $set, callable $fetcher, callable $placeholderBuilder): array
{
    $updated = 0;
    $skipped = 0;
    $total = 0;
    $batchSize = 200;
    $offset = 0;

    // Apply to every installed storefront language so RO and EN (or whatever
    // is configured) both get the rendered SEO data — not just whatever the
    // admin happens to have selected in the top-right language dropdown.
    $languages = [TypeCoerce::toString(CART_LANGUAGE)];
    if (function_exists('fn_get_translation_languages')) {
        $allLangs = fn_get_translation_languages();
        if (is_array($allLangs) && !empty($allLangs)) {
            $languages = array_map(strval(...), array_keys($allLangs));
        }
    }

    while (true) {
        $rows = TypeCoerce::toRowList($fetcher($offset, $batchSize));

        if (empty($rows)) {
            break;
        }

        foreach ($rows as $row) {
            $total++;
            $productId = TypeCoerce::toInt($row['product_id'] ?? 0);
            $placeholders = TypeCoerce::toStringMap($placeholderBuilder($row));
            $idValue = $row['hotel_id'] ?? $row['circuit_id'] ?? null;
            $itemId = $idValue !== null ? TypeCoerce::toString($idValue) : null;

            // Render PER LANGUAGE: each storefront language resolves its own
            // templates (and fill-if-empty checks ITS OWN current values),
            // so RO and EN get their own copy instead of one shared render.
            $wroteAny = fn_travel_core_seo_localize($set, $placeholders, $productId, $itemId, $languages);
            $wroteAny ? $updated++ : $skipped++;

            fn_travel_core_progress('echo', TypeCoerce::toString($row['hotel_name'] ?? $row['name'] ?? $itemId ?? '') . ' — ' . ($wroteAny ? 'updated' : 'skipped'));
        }

        $offset += $batchSize;
    }

    return ['updated' => $updated, 'skipped' => $skipped, 'total' => $total];
}

// ============================================================================
// SEO Templates admin page — shared by every provider add-on
// ============================================================================
//
// Each provider keeps its own page (and its own stored templates), with a
// tab per type of product it sells; this is the code they share. A provider
// supplies, in its func.php:
//   fn_<addon>_seo_defaults()      built-in templates (already required above)
//   fn_<addon>_seo_placeholders()  group => [placeholder, …] (or [placeholder => label key])
//   fn_<addon>_seo_page()          ['name' => 'Sphinx', 'dispatch' => '...', 'types' => ['hotels', 'circuits']]
// (the first two take the type for a type's tab: fn_sphinx_holidays_seo_defaults('circuits'))
// and a thin controller calling fn_travel_core_seo_page_type(),
// fn_travel_core_seo_page_save(), fn_travel_core_seo_page_bulk_apply() and
// fn_travel_core_seo_page_assign() with the tab's template set.
// A "packages" tab writes a hotel's page title, meta description and keywords
// while it has a departure ahead, and has no overwrite mode: its "Apply
// templates now" is fn_travel_core_seo_page_package_apply() (PackageSeo).
// The page itself is components/seo_templates_page.tpl + seo-templates.js.

/**
 * The modifiers fn_travel_core_apply_modifier() understands, in the order the
 * page lists them.
 *
 * @return list<string>
 */
function fn_travel_core_seo_modifiers(): array
{
    return ['lower', 'upper', 'title', 'capitalize', 'trim', 'slug', 'strip_tags', 'first', 'last', 'abs', 'round'];
}

/**
 * A set's placeholders, grouped: group => [placeholder => label lang key].
 * Providers list bare keys (labelled travel_core.seo_ph_<key>) or key => label.
 *
 * @return array<string, array<string, string>>
 */
function fn_travel_core_seo_placeholder_groups(string $set): array
{
    $listed = _travel_core_seo_call($set, 'placeholders');
    if (!is_array($listed)) {
        return [];
    }
    $groups = [];
    foreach ($listed as $group => $items) {
        if (!is_array($items)) {
            continue;
        }
        foreach ($items as $key => $label) {
            // A bare key uses the shared label travel_core.seo_ph_<key>.
            if (is_int($key)) {
                $key = TypeCoerce::toString($label);
                $label = 'travel_core.seo_ph_' . $key;
            }
            $groups[TypeCoerce::toString($group)][TypeCoerce::toString($key)] = TypeCoerce::toString($label);
        }
    }

    return $groups;
}

/**
 * Every placeholder key a set offers.
 *
 * @return list<string>
 */
function fn_travel_core_seo_placeholder_keys(string $set): array
{
    $keys = [];
    foreach (fn_travel_core_seo_placeholder_groups($set) as $items) {
        foreach (array_keys($items) as $key) {
            $keys[] = $key;
        }
    }

    return array_values(array_unique($keys));
}

/**
 * What in a template the engine would silently swallow: a placeholder the
 * provider doesn't offer (renders empty), an unknown modifier (ignored), a
 * second modifier or unbalanced braces (the token isn't recognised at all).
 * Each entry is [lang key, value]; seo-templates.js runs the same checks.
 *
 * @param list<string> $keys
 * @return list<array{0: string, 1: string}>
 */
function fn_travel_core_seo_template_problems(string $template, array $keys): array
{
    $problems = [];
    $modifiers = fn_travel_core_seo_modifiers();
    preg_match_all('/\{\{([a-z_][a-z0-9_]*)(?:\|([a-z_]+))?}}/', $template, $matches, PREG_SET_ORDER);
    foreach ($matches as $m) {
        if (!in_array($m[1], $keys, true)) {
            $problems['p' . $m[1]] = ['travel_core.seo_problem_unknown_placeholder', '{{' . $m[1] . '}}'];
        }
        if (isset($m[2]) && !in_array($m[2], $modifiers, true)) {
            $problems['m' . $m[2]] = ['travel_core.seo_problem_unknown_modifier', '|' . $m[2]];
        }
    }
    if (preg_match('/\{\{[^{}]*\|[^{}]*\|[^{}]*}}/', $template) === 1) {
        $problems['one'] = ['travel_core.seo_problem_one_modifier', ''];
    }
    if (substr_count($template, '{{') !== substr_count($template, '}}')) {
        $problems['braces'] = ['travel_core.seo_problem_unbalanced', ''];
    }

    return array_values($problems);
}

/**
 * An add-on's entry for the SEO Templates pages (fn_<addon>_seo_page():
 * name, dispatch, types); [] when it has none.
 *
 * @return array<string, mixed>
 */
function _travel_core_seo_page_of(string $addon): array
{
    $fn = 'fn_' . $addon . '_seo_page';

    return $addon !== '' && function_exists($fn) ? TypeCoerce::toStringMap($fn()) : [];
}

/**
 * The add-ons that have an SEO Templates page, for the tab row at the top of
 * each page. Only active add-ons load their func.php, so an add-on that is
 * off simply has no fn_<addon>_seo_page() and no tab.
 *
 * @return list<array{addon: string, name: string, url: string, current: bool}>
 */
function fn_travel_core_seo_page_providers(string $currentAddon): array
{
    $addons = \Tygh\Registry::get('addons');
    $providers = [];
    foreach (array_keys(is_array($addons) ? $addons : []) as $id) {
        $id = TypeCoerce::toString($id);
        $page = _travel_core_seo_page_of($id);
        $dispatch = TypeCoerce::toString($page['dispatch'] ?? '');
        if ($dispatch === '') {
            continue;
        }
        $providers[] = [
            'addon'   => $id,
            'name'    => TypeCoerce::toString($page['name'] ?? $id),
            'url'     => function_exists('fn_url') ? TypeCoerce::toString(fn_url($dispatch)) : $dispatch,
            'current' => $id === $currentAddon,
        ];
    }
    usort($providers, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

    return $providers;
}

/**
 * The type tabs of an add-on's page: one per type it sells (hotels,
 * circuits), each opening its page on that type.
 *
 * @return list<array{type: string, label: string, url: string, current: bool}>
 */
function fn_travel_core_seo_page_types(string $addon, string $currentType): array
{
    $dispatch = TypeCoerce::toString(_travel_core_seo_page_of($addon)['dispatch'] ?? '');
    $tabs = [];
    foreach (fn_travel_core_seo_types($addon) as $type) {
        $href = $dispatch . (str_contains($dispatch, '?') ? '&' : '?') . 'type=' . $type;
        $tabs[] = [
            'type'    => $type,
            'label'   => TypeCoerce::toString(__('travel_core.seo_type_' . $type)),
            'url'     => function_exists('fn_url') ? TypeCoerce::toString(fn_url($href)) : $href,
            'current' => $type === $currentType,
        ];
    }

    return $tabs;
}

/**
 * The set's built-in templates (fn_<addon>_seo_defaults(), given the type
 * for a type's set).
 *
 * @return array<string, string>
 */
function _travel_core_seo_defaults_of(string $set): array
{
    $defaults = [];
    foreach (TypeCoerce::toStringMap(_travel_core_seo_call($set, 'defaults')) as $key => $value) {
        $defaults[$key] = TypeCoerce::toString($value);
    }

    return $defaults;
}

/**
 * Save the page (one template set): the overwrite mode, the six "Apply"
 * ticks and every language's templates. Warns (without refusing) about
 * placeholders the engine would drop.
 *
 * @param array<mixed> $request $_REQUEST
 */
function fn_travel_core_seo_page_save(string $set, array $request, bool $notify = true): void
{
    $submitted = TypeCoerce::toStringMap($request['seo'] ?? []);
    $toSave = [];
    if (fn_travel_core_seo_set_has_mode($set)) {
        $mode = \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode::tryFrom(TypeCoerce::toString($submitted['seo_overwrite_mode'] ?? ''));
        $toSave['seo_overwrite_mode'] = ($mode ?? \Tygh\Addons\TravelCore\Enums\SeoOverwriteMode::OverrideAll)->value;
    }
    // The templates are per language (seo_lang below); only the ticks are
    // global. A tick missing from the POST is an unticked box: the page shows
    // those of the fields the set writes.
    foreach (fn_travel_core_seo_set_fields($set) as $toggleKey) {
        $toSave[$toggleKey] = !empty($submitted[$toggleKey]) ? 'Y' : 'N';
    }

    _travel_core_seo_store($set, $toSave);

    $seoLang = is_array($request['seo_lang'] ?? null) ? $request['seo_lang'] : [];
    fn_travel_core_seo_save_lang_templates($set, $seoLang);

    if (!$notify || !function_exists('fn_set_notification')) {
        return;
    }
    fn_set_notification('N', __('notice'), __('travel_core.seo_templates_saved'));

    $keys = fn_travel_core_seo_placeholder_keys($set);
    if ($keys === []) {
        return;
    }
    foreach ($seoLang as $lc => $fields) {
        if (!is_array($fields)) {
            continue;
        }
        foreach ($fields as $key => $template) {
            foreach (fn_travel_core_seo_template_problems(TypeCoerce::toString($template), $keys) as [$langKey, $value]) {
                fn_set_notification('W', __('warning'), strtoupper(TypeCoerce::toString($lc)) . ' · '
                    . TypeCoerce::toString(__('travel_core.' . TypeCoerce::toString($key))) . ': '
                    . str_replace('[value]', $value, TypeCoerce::toString(__($langKey))));
            }
        }
    }
}

/**
 * "Apply templates now": saves what is on the page first (so what the admin
 * sees is what gets applied), then re-renders every product of the set in
 * every language, with CS-Cart's progress bar.
 *
 * @param array<mixed> $request $_REQUEST
 * @param callable(int, int): array<mixed> $fetcher
 * @param callable(array<mixed>): array<mixed> $builder
 * @return array<mixed> the controller's return value
 */
function fn_travel_core_seo_page_bulk_apply(string $set, array $request, callable $fetcher, callable $builder, string $redirect): array
{
    fn_travel_core_seo_page_save($set, $request, false);

    return fn_travel_core_run_long_task(
        TypeCoerce::toString(__('travel_core.seo_bulk_apply_progress')),
        static fn (): array => fn_travel_core_seo_bulk_apply($set, $fetcher, $builder),
        $redirect,
        static function (array $result): void {
            fn_set_notification('N', __('notice'), str_replace(
                ['[updated]', '[total]'],
                [TypeCoerce::toString($result['updated'] ?? 0), TypeCoerce::toString($result['total'] ?? 0)],
                TypeCoerce::toString(__('travel_core.seo_bulk_apply_done')),
            ));
        },
    );
}

/**
 * The Packages tab's "Apply templates now": saves what is on the page first,
 * then writes the Packages templates to every hotel product of the supplier
 * with a departure ahead and gives the others their Hotels texts back
 * (PackageSeo), with CS-Cart's progress bar.
 *
 * @param string $set the supplier's Packages set ('sphinx_holidays:packages')
 * @param string $provider the supplier's registry name ('sphinx')
 * @param array<mixed> $request $_REQUEST
 * @return array<mixed> the controller's return value
 */
function fn_travel_core_seo_page_package_apply(string $set, string $provider, array $request, string $redirect): array
{
    fn_travel_core_seo_page_save($set, $request, false);

    return fn_travel_core_run_long_task(
        TypeCoerce::toString(__('travel_core.seo_bulk_apply_progress')),
        static fn (): array => (new \Tygh\Addons\TravelCore\Services\PackageSeo(
            progress: static fn (string $line) => fn_travel_core_progress('echo', $line),
        ))->applyProvider($provider, date('Y-m-d')),
        $redirect,
        static function (array $result): void {
            fn_set_notification('N', __('notice'), str_replace(
                ['[held]', '[written]', '[reverted]'],
                [
                    TypeCoerce::toString($result['held'] ?? 0),
                    TypeCoerce::toString($result['written'] ?? 0),
                    TypeCoerce::toString($result['reverted'] ?? 0),
                ],
                TypeCoerce::toString(__('travel_core.seo_package_apply_done')),
            ));
        },
    );
}

/**
 * Everything components/seo_templates_page.tpl shows for one tab (template
 * set), as one array.
 *
 * @param string $set The tab's template set ('sphinx_holidays', 'sphinx_holidays:circuits')
 * @param array<string, mixed>|null $sample Placeholders of one real hotel (or circuit), for the preview
 * @param array{save: string, apply: string, title?: string} $dispatch
 * @return array<string, mixed>
 */
function fn_travel_core_seo_page_data(string $set, ?array $sample, array $dispatch): array
{
    [$addon, $type] = fn_travel_core_seo_set_parts($set);
    $defaults = _travel_core_seo_defaults_of($set);
    $current = fn_travel_core_seo_settings($set);

    $values = ['seo_overwrite_mode' => _travel_core_seo_mode_of($current, $defaults)->value];
    foreach (array_keys(_travel_core_seo_field_map()) as $toggleKey) {
        $values[$toggleKey] = (($current[$toggleKey] ?? '') ?: (($defaults[$toggleKey] ?? '') ?: 'Y')) === 'N' ? 'N' : 'Y';
    }
    // The fields the tab shows: those the set writes (template key => true).
    $fieldMap = _travel_core_seo_field_map();
    $shown = array_fill_keys(array_map(
        static fn (string $toggleKey): string => $fieldMap[$toggleKey][0],
        fn_travel_core_seo_set_fields($set),
    ), true);

    $langData = fn_travel_core_seo_lang_form_data($set, $defaults);
    $builtIn = [];
    foreach (array_keys($langData['languages']) as $lc) {
        foreach (_travel_core_seo_template_keys() as $key) {
            $builtIn[$lc][$key] = _travel_core_seo_template_for([], $defaults, $key, $lc);
        }
    }

    $groups = [];
    foreach (fn_travel_core_seo_placeholder_groups($set) as $group => $items) {
        $rows = [];
        foreach ($items as $key => $labelKey) {
            $rows[] = ['key' => $key, 'label' => TypeCoerce::toString(__($labelKey))];
        }
        $groups[] = ['label' => TypeCoerce::toString(__('travel_core.seo_group_' . $group)), 'items' => $rows];
    }

    // The sample as each language reads it: a closure value (a month's
    // name, the transport) is per language.
    $samples = [];
    if ($sample !== null && $sample !== []) {
        foreach (array_keys($langData['languages']) as $lc) {
            $samples[$lc] = fn_travel_core_seo_placeholders_in($sample, $lc);
        }
    }
    $firstSample = $samples === [] ? null : array_values($samples)[0];
    $sampleName = $firstSample === null ? '' : TypeCoerce::toString($firstSample['name'] ?? '');

    $label = static fn (string $key): string => TypeCoerce::toString(__('travel_core.' . $key));
    // The words that name what the tab writes: the hotels' own keys,
    // "<key>_<type>" for another type ("Sample circuit: …").
    $typed = static fn (string $key): string => $label($key . ($type === 'hotels' ? '' : '_' . $type));
    $storeUrl = TypeCoerce::toString(\Tygh\Registry::get('config.http_host'));
    $config = [
        'keys'      => fn_travel_core_seo_placeholder_keys($set),
        'modifiers' => fn_travel_core_seo_modifiers(),
        'sample'    => $firstSample,
        'samples'   => $samples === [] ? null : $samples,
        'store_url' => $storeUrl,
        'labels'    => [
            'target_none'          => $label('seo_target_none'),
            'target_into'          => $label('seo_target_into'),
            'target_fallback'      => $label('seo_target_fallback'),
            'modifier_needs_field' => $label('seo_modifier_needs_field'),
            'modifier_needs_token' => $label('seo_modifier_needs_token'),
            'modifier_replaced'    => $label('seo_modifier_replaced'),
            'restored'             => $label('seo_restored'),
            'counter_title'        => $typed('seo_counter_title'),
            'preview_kept'         => $label('seo_preview_kept'),
            'unknown_placeholder'  => $label('seo_problem_unknown_placeholder'),
            'unknown_modifier'     => $label('seo_problem_unknown_modifier'),
            'one_modifier'         => $label('seo_problem_one_modifier'),
            'unbalanced'           => $label('seo_problem_unbalanced'),
        ],
    ];

    $providers = fn_travel_core_seo_page_providers($addon);
    $types = fn_travel_core_seo_page_types($addon, $type);

    return [
        'addon'          => $addon,
        'set'            => $set,
        'type'           => $type,
        'save_dispatch'  => $dispatch['save'],
        'save_url'       => function_exists('fn_url') ? TypeCoerce::toString(fn_url($dispatch['save'])) : $dispatch['save'],
        'apply_url'      => function_exists('fn_url') ? TypeCoerce::toString(fn_url($dispatch['apply'])) : $dispatch['apply'],
        'title'          => $dispatch['title'] ?? '',
        'providers'      => $providers,
        'show_providers' => count($providers) > 1,
        'types'          => $types,
        'show_types'     => count($types) > 1,
        'fields'         => $shown,
        'show_mode'      => fn_travel_core_seo_set_has_mode($set),
        'text'           => [
            'hint'           => $typed('seo_templates_hint'),
            'tip_1'          => $typed('seo_tip_1'),
            'preview_sample' => str_replace('[name]', $sampleName, $typed('seo_preview_sample')),
            'preview_none'   => $typed('seo_preview_none'),
            'apply_desc'     => $typed('seo_bulk_apply_desc'),
            'apply_confirm'  => $typed('seo_bulk_apply_confirm'),
        ],
        'groups'         => $groups,
        'modifiers'      => fn_travel_core_seo_modifiers(),
        'defaults'       => $builtIn,
        'sample_name'    => $sampleName,
        'config_json'    => (string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'values'         => $values,
        'languages'      => $langData['languages'],
        'lang_values'    => $langData['values'],
    ];
}

/**
 * Assign the page data to the view (manage mode of a provider's controller).
 *
 * @param string $set The tab's template set (fn_travel_core_seo_set(), with fn_travel_core_seo_page_type())
 * @param array<string, mixed>|null $sample
 * @param array{save: string, apply: string, title?: string} $dispatch
 */
function fn_travel_core_seo_page_assign(string $set, ?array $sample, array $dispatch): void
{
    $data = fn_travel_core_seo_page_data($set, $sample, $dispatch);
    $view = \Tygh\Tygh::$app['view'] ?? null;
    if (is_object($view) && method_exists($view, 'assign')) {
        $view->assign('seo_page', $data);
        $view->assign('seo_values', $data['values']);
        $view->assign('seo_languages', $data['languages']);
        $view->assign('seo_lang_values', $data['lang_values']);
    }
}
