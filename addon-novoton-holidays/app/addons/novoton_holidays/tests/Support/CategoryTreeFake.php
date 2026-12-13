<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Support;

use Tygh\Addons\NovotonHolidays\Services\Categories\CategoryTreeInterface;

/**
 * The store's categories in memory, with what an admin can do to them:
 * rename, move, disable, delete (with everything below).
 */
final class CategoryTreeFake implements CategoryTreeInterface
{
    /** @var array<int, array{parent: int, names: array<string, string>, status: string}> */
    private array $categories = [];

    /** @var list<int> the categories create() made, in order */
    public array $created = [];

    /** Set to make create() fail, as CS-Cart may. */
    public bool $refuseCreate = false;

    private int $nextId = 1000;

    /** @param list<string> $languages */
    public function __construct(private readonly array $languages = ['ro', 'en'])
    {
    }

    /** @param array<string, string> $names lang_code => name */
    public function add(int $id, int $parent, array $names, string $status = 'A'): void
    {
        $this->categories[$id] = ['parent' => $parent, 'names' => $names, 'status' => $status];
    }

    /** A (active), D (disabled) or H (hidden), as in CS-Cart. */
    public function setStatus(int $id, string $status): void
    {
        $this->categories[$id]['status'] = $status;
    }

    public function rename(int $id, string $language, string $name): void
    {
        $this->categories[$id]['names'][$language] = $name;
    }

    public function move(int $id, int $parent): void
    {
        $this->categories[$id]['parent'] = $parent;
    }

    public function delete(int $id): void
    {
        foreach ($this->categories as $childId => $category) {
            if ($category['parent'] === $id) {
                $this->delete($childId);
            }
        }
        unset($this->categories[$id]);
    }

    public function parentOf(int $id): int
    {
        return $this->categories[$id]['parent'] ?? -1;
    }

    /** @return array<string, string> lang_code => name */
    public function namesOf(int $id): array
    {
        return $this->categories[$id]['names'] ?? [];
    }

    #[\Override]
    public function idPath(int $categoryId): ?string
    {
        if (!isset($this->categories[$categoryId])) {
            return null;
        }
        $parent = $this->categories[$categoryId]['parent'];
        if ($parent === 0) {
            return (string) $categoryId;
        }
        $parentPath = $this->idPath($parent);

        return $parentPath === null ? null : $parentPath . '/' . $categoryId;
    }

    #[\Override]
    public function children(int $parentId): array
    {
        $children = [];
        foreach ($this->categories as $id => $category) {
            if ($category['parent'] === $parentId) {
                $children[$id] = array_values($category['names']);
            }
        }
        ksort($children);

        return $children;
    }

    #[\Override]
    public function create(int $parentId, array $names): int
    {
        if ($this->refuseCreate || $names === [] || !isset($this->categories[$parentId])) {
            return 0;
        }
        $id = ++$this->nextId;
        $this->add($id, $parentId, $names);
        $this->created[] = $id;

        return $id;
    }

    #[\Override]
    public function languages(): array
    {
        return $this->languages;
    }

    #[\Override]
    public function describe(array $categoryIds, string $language): array
    {
        $described = [];
        foreach ($categoryIds as $id) {
            $path = $this->idPath($id);
            if ($path === null) {
                continue;
            }
            $names = $this->categories[$id]['names'];
            $described[$id] = [
                'name' => $names[$language] ?? (string) (reset($names) ?: ''),
                'status' => $this->categories[$id]['status'],
                'id_path' => $path,
            ];
        }

        return $described;
    }
}
