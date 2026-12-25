<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\NovotonHolidays\Api\Contracts\HotelApiClientInterface;
use Tygh\Addons\NovotonHolidays\Api\Refusal;
use Tygh\Addons\NovotonHolidays\Helpers\HotelDescription;
use Tygh\Addons\NovotonHolidays\Helpers\ProductFactory;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Fills what a hotel's product is missing: name, page title, meta fields and
 * description in every store language, category and photos. For products that
 * exist before the add-on fills them, such as a CSV import that brought only
 * the product code and the SEO name from an old store.
 *
 * Nothing already there is changed, whatever the SEO Templates page's
 * overwrite mode says, and the SEO name is never written, empty or not: the
 * imported address is what keeps the old links working. The status, price
 * and quantity are left alone too.
 *
 * Every text field is its own UPDATE that repeats "is empty" in its WHERE, so
 * a text saved while this runs is kept.
 */
class ProductCompleter
{
    /** ?:product_descriptions columns filled, in the order they are reported. */
    public const array TEXT_FIELDS = ['product', 'page_title', 'meta_description', 'meta_keywords', 'full_description'];

    public const string CATEGORY = 'category';

    public const string PHOTOS = 'photos';

    /** What a product is not complete without; the meta fields may stay empty (no template). */
    private const array NEEDED = ['product', 'full_description'];

    private ?string $realCategorySql = null;

    public function __construct(
        private readonly HotelApiClientInterface $api,
        private readonly HotelCategoryResolver $categories,
        private readonly ?HotelImageSync $photos = null,
    ) {
    }

    /**
     * SQL: product p has something this class fills. The page title counts
     * while the SEO Templates page writes it, the category while there is a
     * root category to put it under.
     */
    public function incompleteSql(): string
    {
        $empty = static fn (string $column): string => "pd.{$column} IS NULL OR TRIM(pd.{$column}) = ''";
        $texts = [$empty('product'), 'pd.product = p.product_code', $empty('full_description')];
        if (self::writesPageTitle()) {
            $texts[] = $empty('page_title');
        }
        $missing = [
            'EXISTS (SELECT 1 FROM ?:product_descriptions pd WHERE pd.product_id = p.product_id AND (' . implode(' OR ', $texts) . '))',
            "NOT EXISTS (SELECT 1 FROM ?:images_links il WHERE il.object_type = 'product' AND il.object_id = p.product_id)",
        ];
        if ($this->hasRoot()) {
            $missing[] = 'NOT EXISTS (' . $this->realCategorySql() . 'pc.product_id = p.product_id)';
        }

        return '(' . implode(' OR ', $missing) . ')';
    }

    /**
     * @param array<string, mixed> $hotel its ?:novoton_hotels row
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     *                                                                            what was filled, what is still empty, and whether Novoton
     *                                                                            answered everything it was asked
     */
    public function complete(array $hotel, int $productId): array
    {
        $texts = $this->completeTexts($hotel, $productId);
        $category = $this->completeCategory($hotel, $productId);
        $photos = $this->completePhotos(TypeCoerce::toString($hotel['hotel_id'] ?? ''), $productId);

        return [
            'filled' => [...$texts['filled'], ...$category['filled'], ...$photos['filled']],
            'missing' => [...$texts['missing'], ...$category['missing'], ...$photos['missing']],
            'answered' => $texts['answered'] && $photos['answered'],
        ];
    }

    /**
     * @param array<string, mixed> $hotel
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     */
    private function completeTexts(array $hotel, int $productId): array
    {
        $hotelId = TypeCoerce::toString($hotel['hotel_id'] ?? '');
        $code = 'NVT' . $hotelId;
        $rows = $this->textRows($productId, $code);

        $answered = true;
        $description = '';
        if (array_filter($rows, static fn (array $row): bool => $row['full_description'] === '') !== []) {
            try {
                $reply = $this->api->getHotelDescription($hotelId, 'UK');
                $answered = Refusal::reason($reply) === null;
                $description = $answered ? HotelDescription::fromResponse($reply) : '';
            } catch (\Exception $e) {
                $answered = false;
                self::log("description of hotel {$hotelId}", $e);
            }
        }

        $name = TypeCoerce::toString($hotel['hotel_name'] ?? '');
        $displayName = function_exists('fn_novoton_holidays_format_hotel_display_name')
            ? TypeCoerce::toString(fn_novoton_holidays_format_hotel_display_name($name, TypeCoerce::toString($hotel['property_type'] ?? '')))
            : $name;
        $placeholders = ProductFactory::buildNovotonPlaceholders($hotel, $displayName, $description);

        $filled = [];
        $missing = [];
        foreach ($rows as $langCode => $row) {
            if (!in_array('', $row, true)) {
                continue;
            }
            // As for a new product (id 0): every field the templates write,
            // whatever the overwrite mode. Only the empty ones are used.
            $rendered = fn_travel_core_apply_seo_fields('novoton_holidays', $placeholders, 0, $hotelId, $langCode);
            $fallback = ['product' => $displayName, 'full_description' => $description];
            foreach (self::TEXT_FIELDS as $field) {
                if ($row[$field] !== '') {
                    continue;
                }
                $value = trim(TypeCoerce::toString($rendered[$field] ?? ''));
                $value = $value !== '' ? $value : trim($fallback[$field] ?? '');
                if ($value !== '') {
                    $this->fill($productId, $langCode, $field, $value, $code);
                    $filled[$field] = true;
                } elseif (in_array($field, self::NEEDED, true)) {
                    $missing[$field] = true;
                }
            }
        }

        return ['filled' => array_keys($filled), 'missing' => array_keys($missing), 'answered' => $answered];
    }

    /**
     * The product's texts per store language, '' for an empty one; a name
     * that is only the product code counts as empty. A language with no row
     * yet gets one.
     *
     * @return array<string, array<string, string>> lang_code => column => text
     */
    private function textRows(int $productId, string $code): array
    {
        $rows = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT lang_code, product, page_title, meta_description, meta_keywords, full_description
             FROM ?:product_descriptions WHERE product_id = ?i',
            $productId,
        )) as $row) {
            foreach (self::TEXT_FIELDS as $field) {
                $rows[TypeCoerce::toString($row['lang_code'] ?? '')][$field] = trim(TypeCoerce::toString($row[$field] ?? ''));
            }
        }
        foreach (ProductFactory::otherStorefrontLanguages('') as $langCode) {
            if (!isset($rows[$langCode])) {
                db_query('INSERT IGNORE INTO ?:product_descriptions ?e', ['product_id' => $productId, 'lang_code' => $langCode]);
                $rows[$langCode] = array_fill_keys(self::TEXT_FIELDS, '');
            }
        }
        foreach ($rows as $langCode => $row) {
            if ($row['product'] === $code) {
                $rows[$langCode]['product'] = '';
            }
        }

        return $rows;
    }

    /** One field in one language, only while it is empty. */
    private function fill(int $productId, string $langCode, string $field, string $value, string $code): void
    {
        $empty = "{$field} IS NULL OR TRIM({$field}) = ''";
        if ($field === 'product') {
            $empty .= db_quote(' OR product = ?s', $code);
        }
        db_query(
            "UPDATE ?:product_descriptions SET {$field} = ?s WHERE product_id = ?i AND lang_code = ?s AND (?p)",
            $value,
            $productId,
            $langCode,
            $empty,
        );
    }

    /**
     * {root} › {country} › {resort}, for a product in no category.
     *
     * @param array<string, mixed> $hotel
     *
     * @return array{filled: list<string>, missing: list<string>}
     */
    private function completeCategory(array $hotel, int $productId): array
    {
        if (!$this->hasRoot() || TypeCoerce::toInt(db_get_field($this->realCategorySql() . 'pc.product_id = ?i LIMIT 1', $productId)) > 0) {
            return ['filled' => [], 'missing' => []];
        }
        $categoryId = $this->categories->categoryFor(TypeCoerce::toString($hotel['country'] ?? ''), TypeCoerce::toString($hotel['city'] ?? ''));
        if ($categoryId <= 0) {
            return ['filled' => [], 'missing' => [self::CATEGORY]];
        }
        // No seo_name in the data, so the SEO add-on keeps the address.
        fn_update_product(['main_category' => $categoryId, 'category_ids' => [$categoryId]], $productId, CART_LANGUAGE);

        return ['filled' => [self::CATEGORY], 'missing' => []];
    }

    /**
     * Novoton's photos, for a product with no image at all.
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     */
    private function completePhotos(string $hotelId, int $productId): array
    {
        $has = db_get_field("SELECT pair_id FROM ?:images_links WHERE object_type = 'product' AND object_id = ?i LIMIT 1", $productId);
        if (TypeCoerce::toInt($has) > 0) {
            return ['filled' => [], 'missing' => [], 'answered' => true];
        }

        try {
            $paths = HotelImageSync::paths($this->api->getHotelImages($hotelId));
            $added = ($this->photos ?? new HotelImageSync())->sync($hotelId, $productId, $paths, date('Y-m-d H:i:s'))['added'];
        } catch (\Exception $e) {
            self::log("photos of hotel {$hotelId}", $e);

            return ['filled' => [], 'missing' => [self::PHOTOS], 'answered' => false];
        }

        return $added > 0
            ? ['filled' => [self::PHOTOS], 'missing' => [], 'answered' => true]
            : ['filled' => [], 'missing' => [self::PHOTOS], 'answered' => $paths !== null];
    }

    private function hasRoot(): bool
    {
        return $this->categories->rootProblem() === HotelCategoryResolver::ROOT_OK;
    }

    /**
     * "SELECT … WHERE " for a product's categories. CS-Cart versions that
     * put a product imported without a category in a default one mark it
     * is_default: that one does not count.
     */
    private function realCategorySql(): string
    {
        return $this->realCategorySql ??= 'SELECT pc.category_id FROM ?:products_categories pc
            JOIN ?:categories c ON c.category_id = pc.category_id WHERE '
            . (TypeCoerce::toString(db_get_field("SHOW COLUMNS FROM ?:categories LIKE 'is_default'")) !== '' ? "c.is_default != 'Y' AND " : '');
    }

    private static function writesPageTitle(): bool
    {
        return TypeCoerce::toString(fn_travel_core_seo_settings('novoton_holidays')['seo_field_page_title'] ?? '') !== 'N';
    }

    private static function log(string $what, \Exception $e): void
    {
        fn_log_event('general', 'runtime', ['message' => "Novoton: no answer for the {$what}", 'error' => $e->getMessage()]);
    }
}
