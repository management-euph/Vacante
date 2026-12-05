<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

/**
 * CS-Cart's category tree, as HotelCategoryResolver needs it. The rules live
 * in the resolver; this is the store's side (CsCartCategoryTree), so the
 * rules can be tested against a tree in memory.
 */
interface CategoryTreeInterface
{
    /** The category's id_path ("12/500/501"); null when it does not exist. */
    public function idPath(int $categoryId): ?string;

    /**
     * The categories directly under $parentId, oldest first, each with its
     * name in every language.
     *
     * @return array<int, list<string>> category_id => names
     */
    public function children(int $parentId): array;

    /**
     * Creates an active category under $parentId, with the parent's company
     * and a name per language.
     *
     * @param array<string, string> $names lang_code => name
     *
     * @return int the new category_id; 0 when there is no name, or the store refused
     */
    public function create(int $parentId, array $names): int;

    /** @return list<string> the store's active languages */
    public function languages(): array;

    /**
     * The categories among $categoryIds that exist, for showing them: the
     * name in $language (another of its names when it has none there), the
     * status (A active, D disabled, H hidden) and the id_path.
     *
     * @param list<int> $categoryIds
     *
     * @return array<int, array{name: string, status: string, id_path: string}>
     */
    public function describe(array $categoryIds, string $language): array;
}
