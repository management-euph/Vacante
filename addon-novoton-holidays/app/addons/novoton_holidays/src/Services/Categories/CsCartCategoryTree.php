<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The store's categories (?:categories, ?:category_descriptions).
 *
 * create() goes through fn_update_category(), like Travel Core's
 * fn_travel_core_get_or_create_child_category(), then names the category in
 * each other language: CS-Cart gives every language the name it was created
 * with.
 */
final class CsCartCategoryTree implements CategoryTreeInterface
{
    #[\Override]
    public function idPath(int $categoryId): ?string
    {
        if ($categoryId <= 0) {
            return null;
        }
        $path = TypeCoerce::toString(db_get_field('SELECT id_path FROM ?:categories WHERE category_id = ?i', $categoryId));

        return $path === '' ? null : $path;
    }

    #[\Override]
    public function children(int $parentId): array
    {
        $children = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT c.category_id, cd.category FROM ?:categories c
             INNER JOIN ?:category_descriptions cd ON cd.category_id = c.category_id
             WHERE c.parent_id = ?i
             ORDER BY c.category_id',
            $parentId,
        )) as $row) {
            $id = TypeCoerce::toInt($row['category_id'] ?? 0);
            if ($id > 0) {
                $children[$id][] = TypeCoerce::toString($row['category'] ?? '');
            }
        }

        return $children;
    }

    #[\Override]
    public function create(int $parentId, array $names): int
    {
        $language = TypeCoerce::toString(CART_LANGUAGE);
        $name = trim($names[$language] ?? (string) reset($names));
        if ($name === '') {
            return 0;
        }
        $companyId = TypeCoerce::toInt(db_get_field('SELECT company_id FROM ?:categories WHERE category_id = ?i', $parentId));

        $categoryId = TypeCoerce::toInt(fn_update_category([
            'category' => $name,
            'parent_id' => $parentId,
            'company_id' => $companyId,
            'status' => 'A',
        ], 0, $language));
        if ($categoryId <= 0) {
            fn_log_event('general', 'runtime', [
                'message' => "Novoton: fn_update_category() returned 0 for '{$name}' under category #{$parentId} (company {$companyId})",
            ]);

            return 0;
        }

        foreach ($names as $langCode => $langName) {
            if ($langCode === $language) {
                continue;
            }
            db_query(
                'INSERT INTO ?:category_descriptions (category_id, lang_code, category)
                 VALUES (?i, ?s, ?s)
                 ON DUPLICATE KEY UPDATE category = VALUES(category)',
                $categoryId,
                $langCode,
                $langName,
            );
        }

        return $categoryId;
    }

    #[\Override]
    public function languages(): array
    {
        return TypeCoerce::toStringList(db_get_fields("SELECT lang_code FROM ?:languages WHERE status = 'A'"));
    }

    #[\Override]
    public function describe(array $categoryIds, string $language): array
    {
        $ids = array_values(array_unique(array_filter($categoryIds, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        // One row per name, the one in $language first.
        $described = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT c.category_id, c.id_path, c.status, cd.category
             FROM ?:categories c
             LEFT JOIN ?:category_descriptions cd ON cd.category_id = c.category_id
             WHERE c.category_id IN (?n)
             ORDER BY c.category_id, cd.lang_code = ?s DESC',
            $ids,
            $language,
        )) as $row) {
            $id = TypeCoerce::toInt($row['category_id'] ?? 0);
            if ($id <= 0 || isset($described[$id])) {
                continue;
            }
            $described[$id] = [
                'name' => TypeCoerce::toString($row['category'] ?? ''),
                'status' => TypeCoerce::toString($row['status'] ?? ''),
                'id_path' => TypeCoerce::toString($row['id_path'] ?? ''),
            ];
        }

        return $described;
    }
}
