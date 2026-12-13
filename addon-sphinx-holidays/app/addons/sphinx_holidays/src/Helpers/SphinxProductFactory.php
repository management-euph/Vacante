<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Helpers;

use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;
use Tygh\Addons\SphinxHolidays\Repository\HotelRepository;
use Tygh\Addons\SphinxHolidays\Repository\HotelSkipRepository;
use Tygh\Addons\SphinxHolidays\Services\ConfigProvider;
use Tygh\Addons\SphinxHolidays\Services\SphinxFeatureAssigner;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\CountryNames;
use Tygh\Addons\TravelCore\Services\PackageFeatures;
use Tygh\Addons\TravelCore\Services\PackageSeo;

/**
 * Creates CS-Cart products from Sphinx hotel data.
 *
 * Category strategy (2 levels):
 *   Level 1: Root category set in addon settings (e.g. "Hoteluri")
 *   Level 2: Country — dynamically created under root (e.g. "Turkey")
 *
 * Region and City are assigned as product features (filters), not categories.
 */
class SphinxProductFactory implements SphinxProductFactoryInterface
{
    private HotelRepository $hotelRepo;
    private SphinxFeatureAssigner $featureAssigner;
    private HotelSkipRepository $skipRepo;

    /** @var array<string, int> Country name → category_id cache (under root) */
    private array $categoryCache = [];

    /** @var array<string, string> Valid CS-Cart country codes (loaded once) */
    private array $validCountryCodes = [];

    public function __construct(
        HotelRepository $hotelRepo,
        SphinxFeatureAssigner $featureAssigner,
        HotelSkipRepository $skipRepo,
    ) {
        $this->hotelRepo = $hotelRepo;
        $this->featureAssigner = $featureAssigner;
        $this->skipRepo = $skipRepo;
    }

    /**
     * Load valid CS-Cart country codes (call once before processing batches).
     */
    #[\Override]
    public function loadValidCountryCodes(): void
    {
        if (empty($this->validCountryCodes)) {
            $codes = [];
            foreach (TypeCoerce::toStringMap(db_get_hash_single_array(
                "SELECT code, code FROM ?:countries WHERE status = 'A'",
                ['code', 'code'],
            )) as $code => $value) {
                $codes[$code] = TypeCoerce::toString($value);
            }
            $this->validCountryCodes = $codes;
        }
    }

    /**
     * {@inheritdoc}
     * @param array<string, mixed> $hotel
     * @param array<string, mixed> $hierarchy
     * @return array{status: string, product_id: int, reason: string}
     */
    #[\Override]
    public function createFromHotel(array $hotel, array $hierarchy): array
    {
        $hotelId = TypeCoerce::toString($hotel['hotel_id'] ?? '');
        $cc = is_string($hotel['country_code']) ? strtoupper($hotel['country_code']) : '';

        // Country code validation
        if ($cc !== '' && !isset($this->validCountryCodes[$cc])) {
            $this->skipRepo->markSkipped($hotelId, 'invalid_country');
            fn_log_event('general', 'runtime', [
                'message' => "Sphinx: country code '{$cc}' not found in CS-Cart countries. Hotel {$hotelId} skipped.",
            ]);
            return ['status' => 'skipped', 'product_id' => 0, 'reason' => "invalid country: {$cc}"];
        }

        // Product code: country-code prefix + hotel id (e.g. HR59843). In practice
        // every synced hotel has a country_code; in the rare case it's missing the
        // code is just the bare hotel id (no prefix).
        $productCode = $cc . $hotelId;

        // Check if product already exists (re-run after partial failure)
        $existingProductId = TypeCoerce::toInt(db_get_field(
            'SELECT product_id FROM ?:products WHERE product_code = ?s',
            $productCode,
        ));
        if ($existingProductId > 0) {
            $this->hotelRepo->linkToProduct($hotelId, $existingProductId);
            return ['status' => 'linked', 'product_id' => $existingProductId, 'reason' => 'existing'];
        }

        // Resolve root category from addon settings
        $rootCategoryId = ConfigProvider::getHotelsCategoryId();
        if ($rootCategoryId <= 0) {
            $this->skipRepo->markSkipped($hotelId, 'no_root_category');
            return ['status' => 'skipped', 'product_id' => 0, 'reason' => 'hotels_category_id not configured'];
        }

        // Resolve country name and create country sub-category
        $countryName = $this->resolveCountryName($hotel, $hierarchy);
        if ($countryName === '') {
            $this->skipRepo->markSkipped($hotelId, 'no_destination');
            return ['status' => 'skipped', 'product_id' => 0, 'reason' => 'no country resolved'];
        }

        $cacheKey = $rootCategoryId . '/' . $countryName;
        if (empty($this->categoryCache[$cacheKey])) {
            $this->categoryCache[$cacheKey] = fn_travel_core_get_or_create_child_category($rootCategoryId, $countryName);
        }
        $categoryId = $this->categoryCache[$cacheKey];

        if ($categoryId === 0) {
            $this->skipRepo->markSkipped($hotelId, 'category_failed');
            return ['status' => 'failed', 'product_id' => 0, 'reason' => "category: {$countryName} under root {$rootCategoryId}"];
        }

        // Skip hotels without description if setting is enabled
        if (ConfigProvider::shouldSkipNoDescription()) {
            $description = TypeCoerce::toString($hotel['description'] ?? '');
            if ($description === '') {
                $this->skipRepo->markSkipped($hotelId, 'no_description');
                return ['status' => 'skipped', 'product_id' => 0, 'reason' => 'no description'];
            }
        }

        // Skip hotels without star classification (0 stars) if setting is enabled
        if (ConfigProvider::shouldSkipUnratedHotels()) {
            $classification = TypeCoerce::toInt($hotel['classification'] ?? 0);
            if ($classification < 1 || $classification > 5) {
                $this->skipRepo->markSkipped($hotelId, 'unrated');
                return ['status' => 'skipped', 'product_id' => 0, 'reason' => 'no star classification'];
            }
        }

        // Deduplicate: same hotel can appear under different IDs from different suppliers.
        // Three-tier detection — each tier checks if a duplicate already has a CS-Cart product.
        $destId = TypeCoerce::toInt($hotel['destination_id'] ?? 0);
        $lat = TypeCoerce::toFloat($hotel['latitude'] ?? 0);
        $lng = TypeCoerce::toFloat($hotel['longitude'] ?? 0);
        $regionId = TypeCoerce::toInt($hotel['region_id'] ?? 0);
        $propType = TypeCoerce::toString($hotel['property_type'] ?? 'hotel');
        $classif = TypeCoerce::toInt($hotel['classification'] ?? 0);

        $dupeProductId = 0;

        // Tier 1: name + property_type + classification + region_id + country_code
        if ($regionId > 0) {
            $dupeProductId = TypeCoerce::toInt(db_get_field(
                'SELECT product_id FROM ?:sphinx_hotels
                 WHERE name = ?s AND property_type = ?s AND classification = ?i
                   AND region_id = ?i AND country_code = ?s
                   AND product_id IS NOT NULL AND product_id > 0 AND hotel_id != ?s
                 LIMIT 1',
                $hotel['name'],
                $propType,
                $classif,
                $regionId,
                $cc,
                $hotelId,
            ));
        }

        // Tier 2: name + coordinates with ROUND(,3) tolerance (~110m).
        // Bound as ?s decimal strings — Tygh's ?d would round the bound value
        // to ~2 dp BEFORE MySQL's ROUND(,3) comparison runs.
        if ($dupeProductId === 0 && $lat !== 0.0 && $lng !== 0.0) {
            $dupeProductId = TypeCoerce::toInt(db_get_field(
                'SELECT product_id FROM ?:sphinx_hotels
                 WHERE name = ?s
                   AND ROUND(latitude, 3) = ROUND(?s, 3) AND ROUND(longitude, 3) = ROUND(?s, 3)
                   AND product_id IS NOT NULL AND product_id > 0 AND hotel_id != ?s
                 LIMIT 1',
                $hotel['name'],
                TypeCoerce::toDecimalString($lat, 8),
                TypeCoerce::toDecimalString($lng, 8),
                $hotelId,
            ));
        }

        // Tier 3: name + property_type + classification + destination_id (fallback)
        if ($dupeProductId === 0 && $destId > 0) {
            $dupeProductId = TypeCoerce::toInt(db_get_field(
                'SELECT product_id FROM ?:sphinx_hotels
                 WHERE name = ?s AND property_type = ?s AND classification = ?i
                   AND destination_id = ?i
                   AND product_id IS NOT NULL AND product_id > 0 AND hotel_id != ?s
                 LIMIT 1',
                $hotel['name'],
                $propType,
                $classif,
                $destId,
                $hotelId,
            ));
        }

        if ($dupeProductId > 0) {
            $this->hotelRepo->linkToProduct($hotelId, $dupeProductId);
            return ['status' => 'linked', 'product_id' => $dupeProductId, 'reason' => 'duplicate hotel'];
        }

        // Build placeholder map and apply SEO templates (respects overwrite mode + field toggles)
        $placeholders = self::buildPlaceholders($hotel, $hierarchy);
        $seoFields = fn_travel_core_apply_seo_fields('sphinx_holidays', $placeholders, 0, $hotelId);

        $productData = array_merge([
            'product_code' => $productCode,
            'price' => 0,
            'amount' => ConfigProvider::getDefaultProductQuantity(),
            'status' => 'A',
            'company_id' => ConfigProvider::getCompanyId(),
            'main_category' => $categoryId,
            'category_ids' => [$categoryId],
            'short_description' => $hotel['short_description'] ?? '',
        ], $seoFields);

        $configuredLanguages = ConfigProvider::getProductLanguages();
        $primaryLang = TypeCoerce::toString(!empty($configuredLanguages) ? reset($configuredLanguages) : CART_LANGUAGE);

        $productName = $productData['product'] ?? '';
        if (!is_string($productName) || trim($productName) === '') {
            $productData['product'] = $hotel['name'];
        }

        $productId = TypeCoerce::toInt(fn_update_product($productData, 0, $primaryLang));
        if ($productId === 0) {
            fn_log_event('general', 'runtime', [
                'message' => 'Sphinx: fn_update_product() returned 0 — product not created',
                'hotel_id' => $hotelId,
                'product_code' => $productData['product_code'],
                'product_name' => $productData['product'],
                'category_id' => $categoryId,
                'company_id' => $productData['company_id'],
                'lang' => $primaryLang,
            ]);
            $this->skipRepo->markSkipped($hotelId, 'product_creation_failed');
            return ['status' => 'failed', 'product_id' => 0, 'reason' => 'product creation'];
        }

        // Seed the other configured languages with the primary render as a
        // baseline (covers language-less fields like short_description and
        // any SEO field whose toggle is off)…
        $otherLanguages = array_values(array_diff($configuredLanguages, [$primaryLang]));
        $fullDescription = $productData['full_description'] ?? '';
        $pageTitle = $productData['page_title'] ?? '';
        $metaDesc = $productData['meta_description'] ?? '';
        $metaKeywords = $productData['meta_keywords'] ?? '';
        foreach ($otherLanguages as $lc) {
            db_query(
                'INSERT INTO ?:product_descriptions (product_id, lang_code, product, full_description, short_description, page_title, meta_description, meta_keywords)
                 VALUES (?i, ?s, ?s, ?s, ?s, ?s, ?s, ?s)
                 ON DUPLICATE KEY UPDATE product = ?s, full_description = ?s, short_description = ?s, page_title = ?s, meta_description = ?s, meta_keywords = ?s',
                $productId,
                $lc,
                $productData['product'],
                $fullDescription,
                $hotel['short_description'] ?? '',
                $pageTitle,
                $metaDesc,
                $metaKeywords,
                $productData['product'],
                $fullDescription,
                $hotel['short_description'] ?? '',
                $pageTitle,
                $metaDesc,
                $metaKeywords,
            );
        }
        // …then overwrite the SEO fields with each language's OWN template
        // render, so RO/EN storefronts carry their own copy.
        $otherLangStrings = array_map(strval(...), $otherLanguages);
        if ($otherLangStrings !== []) {
            fn_travel_core_seo_localize('sphinx_holidays', $placeholders, $productId, $hotelId, $otherLangStrings);
        }

        // Link hotel → product
        $this->hotelRepo->linkToProduct($hotelId, $productId);

        // Assign features (non-fatal) — includes region & city as product features
        try {
            $this->featureAssigner->assignAll($productId, $hotel);
        } catch (\Throwable $e) {
            fn_log_event('general', 'runtime', [
                'message' => "Sphinx: feature assignment failed for hotel {$hotelId}: " . $e->getMessage(),
            ]);
        }

        // Its package features (Feature Mappings › Packages) and its Packages
        // SEO texts, from the routes already saved, without waiting for the
        // next package routes sync.
        try {
            (new PackageFeatures())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'), [$productId]);
        } catch (\Throwable $e) {
            fn_log_event('general', 'runtime', [
                'message' => "Sphinx: package features failed for hotel {$hotelId}: " . $e->getMessage(),
            ]);
        }
        try {
            (new PackageSeo())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'), [$productId]);
        } catch (\Throwable $e) {
            fn_log_event('general', 'runtime', [
                'message' => "Sphinx: package SEO texts failed for hotel {$hotelId}: " . $e->getMessage(),
            ]);
        }

        return ['status' => 'added', 'product_id' => $productId, 'reason' => ''];
    }

    /**
     * {@inheritdoc}
     * @param array<string, mixed> $hotel
     * @param array<string, mixed> $hierarchy
     */
    #[\Override]
    public function resolveCountryName(array $hotel, array $hierarchy): string
    {
        $countryName = ($hierarchy['country'] ?? '') ?: ($hotel['country_name'] ?? '');
        return TypeCoerce::toString($countryName ?: ($hotel['country_code'] ?? ''));
    }

    /**
     * Build the placeholder map for SEO template rendering from Sphinx hotel data.
     *
     * {{country}} is Sphinx's name ("Turkey"), the one the address and the
     * category are made from; {{country_translated}} the store's name in the
     * page's language ("Turcia"), from the hotel's country code.
     *
     * @param array<string, mixed> $hotel Hotel row from sphinx_hotels table
     * @param array<string, mixed> $hierarchy Destination hierarchy (country, region, city)
     * @return array<string, string|array<int, string>|(\Closure(string): string)> Key => value map (keys without braces); a closure is called with the page's language
     */
    public static function buildPlaceholders(array $hotel, array $hierarchy = []): array
    {
        $cityName = TypeCoerce::toString(($hierarchy['city'] ?? '') ?: ($hotel['destination_name'] ?? ''));
        $countryName = TypeCoerce::toString(($hierarchy['country'] ?? '') ?: ($hotel['country_name'] ?? ''));

        // Extract facility names from JSON
        $facilities = [];
        if (!empty($hotel['facilities_json'])) {
            $facilitiesData = is_string($hotel['facilities_json']) ? json_decode($hotel['facilities_json'], true) : $hotel['facilities_json'];
            if (is_array($facilitiesData)) {
                foreach ($facilitiesData as $f) {
                    $name = is_array($f) ? TypeCoerce::toString($f['name'] ?? $f['title'] ?? '') : TypeCoerce::toString($f);
                    if ($name !== '') {
                        $facilities[] = $name;
                    }
                }
            }
        }

        // Extract board names from JSON
        $boards = [];
        if (!empty($hotel['boards_json'])) {
            $boardsData = is_string($hotel['boards_json']) ? json_decode($hotel['boards_json'], true) : $hotel['boards_json'];
            if (is_array($boardsData)) {
                $boards = TypeCoerce::toStringList($boardsData);
            }
        }

        return [
            'name' => TypeCoerce::toString($hotel['name'] ?? ''),
            'classification' => TypeCoerce::toString($hotel['classification'] ?? ''),
            'stars_emoji' => fn_travel_core_build_star_emoji(TypeCoerce::toInt($hotel['classification'] ?? 0)),
            'city' => $cityName,
            'country' => $countryName,
            'country_translated' => CountryNames::placeholder(TypeCoerce::toString($hotel['country_code'] ?? ''), $countryName),
            'region' => TypeCoerce::toString($hotel['region_name'] ?? ''),
            'property_type' => TypeCoerce::toString($hotel['property_type'] ?? 'hotel'),
            'description' => TypeCoerce::toString($hotel['description'] ?? ''),
            'rating' => TypeCoerce::toString($hotel['rating'] ?? ''),
            'facilities' => $facilities,
            'boards' => $boards,
            'board_types' => $boards,
            'latitude' => TypeCoerce::toString($hotel['latitude'] ?? ''),
            'longitude' => TypeCoerce::toString($hotel['longitude'] ?? ''),
            'image_url' => TypeCoerce::toString($hotel['image_url'] ?? ''),
            'address' => TypeCoerce::toString($hotel['address'] ?? ''),
            'phone' => TypeCoerce::toString($hotel['phone'] ?? ''),
            'email' => TypeCoerce::toString($hotel['email'] ?? ''),
            'website' => TypeCoerce::toString($hotel['website'] ?? ''),
            'year' => date('Y'),
        ];
    }
}
