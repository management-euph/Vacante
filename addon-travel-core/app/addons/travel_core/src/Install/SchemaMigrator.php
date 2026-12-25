<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Install;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\AlternativeRequestRepository;
use Tygh\Addons\TravelCore\Repository\BalanceRepository;
use Tygh\Addons\TravelCore\Repository\CircuitDepartureRepository;
use Tygh\Addons\TravelCore\Repository\HotelAvailabilityRepository;
use Tygh\Addons\TravelCore\Repository\PackageSeoRepository;

/**
 * The tables, columns and indexes a store set up earlier does not have:
 * addon.xml creates them only when the add-on is installed. Runs at install
 * and, once per deployed version of this file, from init.php in the admin
 * area. Safe to repeat.
 *
 * A class, not a function of func.php: on some CS-Cart versions init.php
 * runs before func.php is loaded, and there the update never reached the
 * store, without a word.
 */
final class SchemaMigrator
{
    public static function ensure(string $tablePrefix): void
    {
        $columns = db_get_fields('SHOW COLUMNS FROM ?:travel_feature_map');
        if (!is_array($columns)) {
            return;
        }
        self::featureMapColumns(array_map(TypeCoerce::toString(...), $columns));
        self::aliasKey($tablePrefix . 'travel_api_alias');
        self::bookingColumns($tablePrefix . 'travel_bookings');
        self::tables();

        // Feature Mappings no longer chooses a feature group: the Hotels tab's
        // saved choice has no reader left (an empty value deletes the row).
        if (function_exists('fn_set_storage_data')) {
            fn_set_storage_data('travel_core_hotel_features', '');
        }
    }

    /** @param array<array-key, string> $columns the columns the table has */
    private static function featureMapColumns(array $columns): void
    {
        if (!in_array('variant_source', $columns, true)) {
            db_query("ALTER TABLE ?:travel_feature_map ADD COLUMN `variant_source` ENUM('auto','manual') DEFAULT 'auto' COMMENT 'manual = admin-locked' AFTER `cscart_variant_id`");
        }
        if (!in_array('mapping_source', $columns, true)) {
            db_query("ALTER TABLE ?:travel_feature_map ADD COLUMN `mapping_source` ENUM('seed','auto','manual') DEFAULT 'seed' COMMENT 'How this row was created' AFTER `variant_source`");
        }
        if (!in_array('last_used_at', $columns, true)) {
            db_query("ALTER TABLE ?:travel_feature_map ADD COLUMN `last_used_at` TIMESTAMP DEFAULT NULL COMMENT 'Last time resolve() matched this row' AFTER `status`");
        }
    }

    /**
     * The aliases' unique key includes map_id. The old key (api_source,
     * api_value) let a facility's alias silently overwrite a star rating's
     * with the same number (Sphinx's facility '4' = water_bottle overwrote
     * star '4' = 4 stars). The new one lets both exist: findByAlias()
     * filters by feature_type.
     */
    private static function aliasKey(string $table): void
    {
        if (!self::tableExists($table) || self::indexHas($table, 'uq_source_value', 'map_id')) {
            return;
        }
        db_query('ALTER TABLE ?:travel_api_alias DROP INDEX `uq_source_value`');
        db_query('ALTER TABLE ?:travel_api_alias ADD UNIQUE KEY `uq_source_value` (`api_source`, `api_value`, `map_id`)');
    }

    private static function bookingColumns(string $table): void
    {
        if (!self::tableExists($table)) {
            return;
        }
        // The bookings grid sorts by created_at DESC: without the index every
        // load of it sorts the whole table.
        if (!self::indexHas($table, 'idx_created_at', 'created_at')) {
            db_query('ALTER TABLE ?:travel_bookings ADD KEY `idx_created_at` (`created_at`)');
        }
        // When each booking got its order (the order card's "Linked to
        // order"). Bookings linked before the column existed keep NULL: their
        // link time is unknown, and the card leaves it out.
        $hasLinkedAt = TypeCoerce::toInt(db_get_field(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?s
               AND COLUMN_NAME = 'linked_at'",
            $table,
        ));
        if ($hasLinkedAt === 0) {
            db_query("ALTER TABLE ?:travel_bookings ADD COLUMN `linked_at` DATETIME DEFAULT NULL COMMENT 'When order_id was set (TravelBookingMirror)' AFTER `updated_at`");
        }
    }

    /** The tables added since the first release (each repository holds its own). */
    private static function tables(): void
    {
        db_query(
            'CREATE TABLE IF NOT EXISTS `?:travel_unmapped_values` (
                `unmapped_id`    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `api_source`     VARCHAR(50)  NOT NULL,
                `feature_type`   VARCHAR(50)  NOT NULL,
                `api_value`      VARCHAR(191) NOT NULL,
                `api_label`      VARCHAR(255) DEFAULT NULL,
                `hotel_count`    INT UNSIGNED DEFAULT 1,
                `first_seen_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
                `last_seen_at`   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_source_type_value` (`api_source`, `feature_type`, `api_value`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );
        // Balances owed on deposit bookings (the storefront also creates it lazily)
        db_query(BalanceRepository::CREATE_SQL);
        // Hotel availability records and their change log
        HotelAvailabilityRepository::ensureTables();
        // The shared availability requests and the hotel page's "notify me" columns
        AlternativeRequestRepository::ensureTable();
        // The circuits' departures, which each supplier's sync writes (docs/circuit-page-plan.md)
        CircuitDepartureRepository::ensureTable();
        // The hotel products the Packages templates write (PackageSeo)
        PackageSeoRepository::ensureTable();
    }

    private static function tableExists(string $table): bool
    {
        return TypeCoerce::toInt(db_get_field(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?s',
            $table,
        )) > 0;
    }

    private static function indexHas(string $table, string $index, string $column): bool
    {
        return TypeCoerce::toInt(db_get_field(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?s
               AND INDEX_NAME = ?s
               AND COLUMN_NAME = ?s',
            $table,
            $index,
            $column,
        )) > 0;
    }
}
