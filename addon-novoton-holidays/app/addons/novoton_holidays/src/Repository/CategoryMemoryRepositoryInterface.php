<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Repository;

/**
 * The country and resort categories created, or found, below the root
 * category, remembered by ID (?:novoton_categories): one row per country
 * (resort key '') and one per resort. Remembering the ID, not the name, is
 * what lets a category be renamed or moved inside the root and stay in use
 * (Services\Categories\HotelCategoryResolver).
 */
interface CategoryMemoryRepositoryInterface
{
    /** The category remembered for a country ($resortKey '') or one of its resorts; 0 when none. */
    public function find(string $country, string $resortKey): int;

    /** Remembers the category of a country ($resortKey '') or of one of its resorts. */
    public function remember(string $country, string $resortKey, int $categoryId): void;
}
