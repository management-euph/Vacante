<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * What a hotel's product is missing, and filling only that: name, page
 * title, meta fields and description in every store language, a category,
 * photos. The part the suppliers' "Complete products" jobs share, for
 * products that existed before the add-on filled them, such as a CSV import
 * that brought only the product code and the SEO name from an old store.
 *
 * Nothing already there is changed, whatever the SEO Templates page's
 * overwrite mode says, and the SEO name is never written, empty or not: the
 * imported address is what keeps the old links working.
 *
 * Every text field is its own UPDATE that repeats "is empty" in its WHERE, so
 * a text saved while this runs is kept.
 */
final class ProductGaps
{
    /** ?:product_descriptions columns filled, in the order they are reported. */
    public const array TEXT_FIELDS = ['product', 'page_title', 'meta_description', 'meta_keywords', 'full_description'];

    /** What a product is not complete without; the meta fields may stay empty (no template). */
    private const array NEEDED = ['product', 'full_description'];

    private ?string $realCategorySql = null;

    /** @param string $seoSet the supplier's SEO Templates set: 'novoton_holidays', 'eurosite' */
    public function __construct(private readonly string $seoSet)
    {
    }

    /**
     * SQL: product p has something to fill. The page title counts while the
     * SEO Templates page writes it.
     *
     * @param bool $withCategory whether a product in no category counts (there is a root to put it under)
     */
    public function incompleteSql(bool $withCategory): string
    {
        $empty = static fn (string $column): string => "pd.{$column} IS NULL OR TRIM(pd.{$column}) = ''";
        $texts = [$empty('product'), 'pd.product = p.product_code', $empty('full_description')];
        if (TypeCoerce::toString(fn_travel_core_seo_settings($this->seoSet)['seo_field_page_title'] ?? '') !== 'N') {
            $texts[] = $empty('page_title');
        }
        $missing = [
            'EXISTS (SELECT 1 FROM ?:product_descriptions pd WHERE pd.product_id = p.product_id AND (' . implode(' OR ', $texts) . '))',
            "NOT EXISTS (SELECT 1 FROM ?:images_links il WHERE il.object_type = 'product' AND il.object_id = p.product_id)",
        ];
        if ($withCategory) {
            $missing[] = 'NOT EXISTS (' . $this->realCategorySql() . 'pc.product_id = p.product_id)';
        }

        return '(' . implode(' OR ', $missing) . ')';
    }

    /**
     * The product's texts per store language, '' for an empty one; a name
     * that is only the product code counts as empty. A language with no row
     * yet gets one.
     *
     * @param list<string> $languages the store's languages
     *
     * @return array<string, array<string, string>> lang_code => column => text
     */
    public function texts(int $productId, string $productCode, array $languages): array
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
        foreach ($languages as $langCode) {
            if (!isset($rows[$langCode])) {
                db_query('INSERT IGNORE INTO ?:product_descriptions ?e', ['product_id' => $productId, 'lang_code' => $langCode]);
                $rows[$langCode] = array_fill_keys(self::TEXT_FIELDS, '');
            }
        }
        foreach ($rows as $langCode => $row) {
            if ($row['product'] === $productCode) {
                $rows[$langCode]['product'] = '';
            }
        }

        return $rows;
    }

    /**
     * Write the empty texts from the SEO templates; the name and the
     * description from the fallback where no template writes them.
     *
     * @param array<string, array<string, string>> $rows texts()
     * @param \Closure(string): array<string, mixed> $placeholders lang_code => the templates' placeholders
     * @param array{product: string, full_description: string} $fallback
     *
     * @return array{filled: list<string>, missing: list<string>}
     */
    public function fillTexts(int $productId, string $productCode, string $itemId, array $rows, \Closure $placeholders, array $fallback): array
    {
        $filled = [];
        $missing = [];
        foreach ($rows as $langCode => $row) {
            if (!in_array('', $row, true)) {
                continue;
            }
            // As for a new product (id 0): every field the templates write,
            // whatever the overwrite mode. Only the empty ones are used.
            $rendered = fn_travel_core_apply_seo_fields($this->seoSet, $placeholders($langCode), 0, $itemId, $langCode);
            foreach (self::TEXT_FIELDS as $field) {
                if ($row[$field] !== '') {
                    continue;
                }
                $value = trim(TypeCoerce::toString($rendered[$field] ?? ''));
                $value = $value !== '' ? $value : trim($fallback[$field] ?? '');
                if ($value !== '') {
                    self::fill($productId, $langCode, $field, $value, $productCode);
                    $filled[$field] = true;
                } elseif (in_array($field, self::NEEDED, true)) {
                    $missing[$field] = true;
                }
            }
        }

        return [
            'filled' => array_values(array_intersect(self::TEXT_FIELDS, array_keys($filled))),
            'missing' => array_values(array_intersect(self::TEXT_FIELDS, array_keys($missing))),
        ];
    }

    /** One field in one language, only while it is empty. */
    private static function fill(int $productId, string $langCode, string $field, string $value, string $productCode): void
    {
        $empty = "{$field} IS NULL OR TRIM({$field}) = ''";
        if ($field === 'product') {
            $empty .= db_quote(' OR product = ?s', $productCode);
        }
        db_query(
            "UPDATE ?:product_descriptions SET {$field} = ?s WHERE product_id = ?i AND lang_code = ?s AND (?p)",
            $value,
            $productId,
            $langCode,
            $empty,
        );
    }

    public function hasCategory(int $productId): bool
    {
        return TypeCoerce::toInt(db_get_field($this->realCategorySql() . 'pc.product_id = ?i LIMIT 1', $productId)) > 0;
    }

    /** No seo_name in the data, so the SEO add-on keeps the address. */
    public function putInCategory(int $productId, int $categoryId): void
    {
        fn_update_product(['main_category' => $categoryId, 'category_ids' => [$categoryId]], $productId, CART_LANGUAGE);
    }

    public function hasPhotos(int $productId): bool
    {
        return TypeCoerce::toInt(db_get_field(
            "SELECT pair_id FROM ?:images_links WHERE object_type = 'product' AND object_id = ?i LIMIT 1",
            $productId,
        )) > 0;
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
}
