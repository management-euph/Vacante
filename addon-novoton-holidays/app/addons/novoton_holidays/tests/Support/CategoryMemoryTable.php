<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Support;

use Tygh\Addons\NovotonHolidays\Repository\CategoryMemoryRepositoryInterface;

/** ?:novoton_categories in memory. */
final class CategoryMemoryTable implements CategoryMemoryRepositoryInterface
{
    /** @var array<string, int> "COUNTRY\nRESORT KEY" => category_id */
    public array $rows = [];

    #[\Override]
    public function find(string $country, string $resortKey): int
    {
        return $this->rows[$country . "\n" . $resortKey] ?? 0;
    }

    #[\Override]
    public function remember(string $country, string $resortKey, int $categoryId): void
    {
        $this->rows[$country . "\n" . $resortKey] = $categoryId;
    }
}
