<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Repository;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * ?:novoton_categories, the categories HotelCategoryResolver remembers.
 *
 * Existing stores get the table here, not from init.php (which must never
 * run DDL) and not by reinstalling: the project deploys by pulling code, and
 * CS-Cart reads addon.xml only at install. The CREATE runs once per
 * TABLE_VERSION, stamped in storage data, as DestinationWhitelistRepository
 * does for its table.
 */
final class CategoryMemoryRepository implements CategoryMemoryRepositoryInterface
{
    public const string TABLE_VERSION = '1';

    /** Keep in step with the novoton_categories CREATE in addon.xml. */
    public const string CREATE_TABLE = "CREATE TABLE IF NOT EXISTS ?:novoton_categories (
            `country` varchar(100) NOT NULL COMMENT 'As Novoton sends it: BULGARIA',
            `resort_key` varchar(100) NOT NULL DEFAULT '' COMMENT 'The folded resort name; empty for the country',
            `category_id` int(11) unsigned NOT NULL DEFAULT 0,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`country`, `resort_key`),
            KEY `idx_category` (`category_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Novoton country and resort categories below the root category'";

    private const string STAMP = 'novoton_categories_schema';

    private static bool $ensured = false;

    #[\Override]
    public function find(string $country, string $resortKey): int
    {
        $this->ensureTable();

        return TypeCoerce::toInt(db_get_field(
            'SELECT category_id FROM ?:novoton_categories WHERE country = ?s AND resort_key = ?s',
            $country,
            $resortKey,
        ));
    }

    #[\Override]
    public function remember(string $country, string $resortKey, int $categoryId): void
    {
        $this->ensureTable();
        db_query(
            'INSERT INTO ?:novoton_categories (country, resort_key, category_id, updated_at)
             VALUES (?s, ?s, ?i, ?s)
             ON DUPLICATE KEY UPDATE category_id = VALUES(category_id), updated_at = VALUES(updated_at)',
            $country,
            $resortKey,
            $categoryId,
            date('Y-m-d H:i:s'),
        );
    }

    private function ensureTable(): void
    {
        if (self::$ensured) {
            return;
        }
        self::$ensured = true;

        if (!function_exists('fn_get_storage_data') || !function_exists('fn_set_storage_data')) {
            return;
        }
        if (fn_get_storage_data(self::STAMP) === self::TABLE_VERSION) {
            return;
        }

        try {
            db_query(self::CREATE_TABLE);
            fn_set_storage_data(self::STAMP, self::TABLE_VERSION);
        } catch (\Throwable $e) {
            error_log('novoton_holidays: could not create ?:novoton_categories — ' . $e->getMessage());
        }
    }
}
