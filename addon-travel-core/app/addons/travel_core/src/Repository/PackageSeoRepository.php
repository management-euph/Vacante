<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Repository;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The hotel products whose page title, meta description and keywords the
 * Packages templates write (SEO Templates › Packages;
 * docs/packages-features-seo-plan.md §4): those that had a departure ahead
 * at the last pass (PackageSeo).
 *
 * ?:travel_package_seo keeps one row per such product: its supplier, and
 * the three fields as they were before, per language, so that they can be
 * given back when its departures end (an admin's own text, which the Hotels
 * templates keep under "fill only empty fields"). While a product is held
 * here, the Hotels templates leave those three fields alone
 * (fn_travel_core_apply_seo_fields()).
 *
 * It also reads and writes the three fields themselves, in
 * ?:product_descriptions.
 */
final class PackageSeoRepository
{
    /** Same statement as addon.xml's install/upgrade items (PackageSeoTableTest pins it). */
    public const string CREATE_SQL = 'CREATE TABLE IF NOT EXISTS `?:travel_package_seo` (
        `product_id` INT UNSIGNED NOT NULL COMMENT \'The hotel product\',
        `provider`   VARCHAR(32)  NOT NULL COMMENT \'Registry name: sphinx, eurosite\',
        `previous`   MEDIUMTEXT   NOT NULL COMMENT \'JSON: language => page_title, meta_description, meta_keywords as they were before\',
        `marked_at`  DATETIME     NOT NULL COMMENT \'When the Packages templates first wrote it\',
        PRIMARY KEY (`product_id`),
        KEY `idx_provider` (`provider`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    /** The product fields the Packages templates write, as ?:product_descriptions names them. */
    public const array FIELDS = ['page_title', 'meta_description', 'meta_keywords'];

    /** Rows per multi-row statement. */
    private const int CHUNK = 500;

    private static bool $ensured = false;

    /** Creates the table when missing; once per request. */
    public static function ensureTable(): void
    {
        if (!self::$ensured) {
            db_query(self::CREATE_SQL);
            self::$ensured = true;
        }
    }

    /** Lets a test run the heal again (it runs once per request). */
    public static function resetEnsured(): void
    {
        self::$ensured = false;
    }

    /** Whether the Packages templates write this product's three fields. */
    public function holds(int $productId): bool
    {
        if ($productId <= 0) {
            return false;
        }
        self::ensureTable();

        return TypeCoerce::toInt(db_get_field('SELECT COUNT(*) FROM ?:travel_package_seo WHERE product_id = ?i', $productId)) > 0;
    }

    /**
     * A supplier's products held, or only those of $productIds, each with
     * its three fields as they were before.
     *
     * @param list<int>|null $productIds null: all the supplier's
     *
     * @return array<int, array<string, array<string, string>>> product id => language => field => text
     */
    public function held(string $provider, ?array $productIds = null): array
    {
        if ($productIds === []) {
            return [];
        }
        self::ensureTable();
        $held = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT product_id, previous FROM ?:travel_package_seo WHERE provider = ?s ?p',
            $provider,
            $productIds !== null ? db_quote('AND product_id IN (?n)', $productIds) : '',
        )) as $row) {
            $held[TypeCoerce::toInt($row['product_id'] ?? 0)] = self::decode(TypeCoerce::toString($row['previous'] ?? ''));
        }

        return $held;
    }

    /**
     * A few of a supplier's products held, the last marked first: where the
     * Packages tab looks for its preview's hotel.
     *
     * @return list<int>
     */
    public function recent(string $provider, int $limit): array
    {
        self::ensureTable();

        return TypeCoerce::toIntList(db_get_fields(
            'SELECT product_id FROM ?:travel_package_seo WHERE provider = ?s ORDER BY marked_at DESC, product_id LIMIT ?i',
            $provider,
            max(1, $limit),
        ));
    }

    /**
     * The Packages templates now write these products' three fields; each
     * comes with them as they were before. A product already held keeps
     * what it had before the first time.
     *
     * @param array<int, array<string, array<string, string>>> $previous product id => language => field => text
     * @param string $now Y-m-d H:i:s
     */
    public function hold(string $provider, array $previous, string $now): void
    {
        if ($previous === []) {
            return;
        }
        self::ensureTable();
        $rows = [];
        foreach ($previous as $productId => $fields) {
            $rows[] = db_quote(
                '(?i, ?s, ?s, ?s)',
                $productId,
                $provider,
                (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $now,
            );
        }
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            db_query('INSERT IGNORE INTO ?:travel_package_seo (product_id, provider, previous, marked_at) VALUES ?p', implode(', ', $chunk));
        }
    }

    /**
     * The Packages templates no longer write these products' three fields.
     *
     * @param list<int> $productIds
     */
    public function release(array $productIds): void
    {
        if ($productIds === []) {
            return;
        }
        self::ensureTable();
        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            db_query('DELETE FROM ?:travel_package_seo WHERE product_id IN (?n)', $chunk);
        }
    }

    /**
     * These products' three fields, per language, as the store has them now.
     *
     * @param list<int> $productIds
     * @param list<string> $languages
     *
     * @return array<int, array<string, array<string, string>>> product id => language => field => text
     */
    public function current(array $productIds, array $languages): array
    {
        if ($productIds === [] || $languages === []) {
            return [];
        }
        $current = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT product_id, lang_code, page_title, meta_description, meta_keywords FROM ?:product_descriptions
             WHERE product_id IN (?n) AND lang_code IN (?a)',
            $productIds,
            $languages,
        )) as $row) {
            $productId = TypeCoerce::toInt($row['product_id'] ?? 0);
            $language = TypeCoerce::toString($row['lang_code'] ?? '');
            foreach (self::FIELDS as $field) {
                $current[$productId][$language][$field] = TypeCoerce::toString($row[$field] ?? '');
            }
        }

        return $current;
    }

    /**
     * Writes some of a product's three fields in one language; the other
     * fields of $fields are left out.
     *
     * @param array<string, string> $fields field => text
     */
    public function write(int $productId, string $language, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::FIELDS));
        if ($productId <= 0 || $fields === []) {
            return;
        }
        db_query('UPDATE ?:product_descriptions SET ?u WHERE product_id = ?i AND lang_code = ?s', $fields, $productId, $language);
    }

    /**
     * @return array<string, array<string, string>> language => field => text
     */
    private static function decode(string $json): array
    {
        $decoded = $json !== '' ? json_decode($json, true) : null;
        $previous = [];
        foreach (is_array($decoded) ? $decoded : [] as $language => $fields) {
            if (!is_string($language) || !is_array($fields)) {
                continue;
            }
            foreach (self::FIELDS as $field) {
                if (isset($fields[$field]) && is_scalar($fields[$field])) {
                    $previous[$language][$field] = (string) $fields[$field];
                }
            }
        }

        return $previous;
    }
}
