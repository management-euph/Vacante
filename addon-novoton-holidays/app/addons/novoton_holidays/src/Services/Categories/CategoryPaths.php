<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

/**
 * Categories as the Categories page shows them: "Hotel › Bulgaria › Sunny
 * Beach", from the root down, in one language. Two reads of the tree for the
 * whole page: the categories, then the ones on their paths.
 */
final class CategoryPaths
{
    public const string SEPARATOR = ' › ';

    /** @var array<int, array{name: string, status: string, id_path: string}> */
    private array $described;

    /** @var array<int, string> category_id => name, for every category on the paths */
    private array $names = [];

    /** @param list<int> $categoryIds */
    public function __construct(CategoryTreeInterface $tree, array $categoryIds, private readonly int $rootId, string $language)
    {
        $ids = array_values(array_unique(array_filter($categoryIds, static fn (int $id): bool => $id > 0)));
        $this->described = $ids === [] ? [] : $tree->describe($ids, $language);

        $onPaths = [];
        foreach ($this->described as $id => $category) {
            $this->names[$id] = $category['name'];
            foreach (self::pathIds($category['id_path']) as $pathId) {
                if (!isset($this->described[$pathId])) {
                    $onPaths[$pathId] = $pathId;
                }
            }
        }
        if ($onPaths !== []) {
            foreach ($tree->describe(array_values($onPaths), $language) as $id => $category) {
                $this->names[$id] = $category['name'];
            }
        }
    }

    public function exists(int $categoryId): bool
    {
        return isset($this->described[$categoryId]);
    }

    /** A (active), D (disabled), H (hidden); '' when it does not exist. */
    public function status(int $categoryId): string
    {
        return $this->described[$categoryId]['status'] ?? '';
    }

    public function name(int $categoryId): string
    {
        return $this->names[$categoryId] ?? '';
    }

    /**
     * From the root (included) down to the category; for one outside the
     * root, its whole path. '' when it does not exist.
     */
    public function path(int $categoryId): string
    {
        if (!isset($this->described[$categoryId])) {
            return '';
        }
        $ids = self::pathIds($this->described[$categoryId]['id_path']);
        $at = array_search($this->rootId, $ids, true);
        if ($at !== false) {
            $ids = array_slice($ids, $at);
        }

        return implode(self::SEPARATOR, array_map(fn (int $id): string => $this->names[$id] ?? '#' . $id, $ids));
    }

    /** @return list<int> */
    private static function pathIds(string $idPath): array
    {
        return array_values(array_filter(array_map('intval', explode('/', $idPath)), static fn (int $id): bool => $id > 0));
    }
}
