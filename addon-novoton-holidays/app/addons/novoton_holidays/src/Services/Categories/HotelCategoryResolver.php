<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

use Tygh\Addons\NovotonHolidays\Repository\CategoryMemoryRepository;
use Tygh\Addons\NovotonHolidays\Repository\CategoryMemoryRepositoryInterface;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\DashboardSummary;
use Tygh\Addons\NovotonHolidays\Services\DisplayFormatter;

/**
 * Where a Novoton hotel's product goes: {root} › {country} › {resort}, for
 * every hotel, with no overrides (docs/novoton-category-mapping-plan.md §3).
 *
 *  - The root is the category chosen in the settings (hotels_category_id).
 *    The add-on never changes it. With none chosen, or the chosen one
 *    deleted, no hotel is added (rootProblem()).
 *  - Each level below the root is remembered by ID (?:novoton_categories)
 *    and used while it still exists inside the root, so it can be renamed or
 *    moved anywhere inside the root. Otherwise the parent's child with the
 *    same name (in any language) is used, or a new one is created; either is
 *    remembered. A disabled category is still used.
 *  - A resort's spellings fold to one key (DisplayFormatter::normalizeResortName()),
 *    so ST.CONSTANTINE & ELENA and ST. CONSTANTINE AND ELENA share a category.
 *
 * Every product creator uses it: add_hotels_as_products, offers_update and
 * the admin run. Make one per run: it keeps what it resolved for the run.
 */
final class HotelCategoryResolver
{
    /** A root category is chosen and exists. */
    public const string ROOT_OK = '';

    /** No root category is chosen. */
    public const string ROOT_NOT_CHOSEN = 'not_chosen';

    /** The chosen root category no longer exists. */
    public const string ROOT_MISSING = 'missing';

    /** ?:novoton_categories keys are varchar(100). */
    private const int KEY_LENGTH = 100;

    /** @var array<string, int> "COUNTRY\nRESORT KEY" => category_id (0: could not be created), this run */
    private array $resolved = [];

    private bool $rootLooked = false;

    private ?string $rootPath = null;

    /** @var non-empty-list<string>|null */
    private ?array $languages = null;

    public function __construct(
        private readonly int $rootId,
        private readonly bool $countryNamesPerLanguage,
        private readonly CategoryTreeInterface $tree,
        private readonly CategoryMemoryRepositoryInterface $memory,
    ) {
    }

    /** The resolver for the saved settings, on the store's categories. */
    public static function fromSettings(): self
    {
        return new self(
            ConfigProvider::getHotelsCategoryId(),
            ConfigProvider::isCountryNamesPerLanguage(),
            new CsCartCategoryTree(),
            new CategoryMemoryRepository(),
        );
    }

    public function rootId(): int
    {
        return $this->rootId;
    }

    /** Why no hotel can be added (ROOT_NOT_CHOSEN, ROOT_MISSING), or ROOT_OK. */
    public function rootProblem(): string
    {
        if ($this->rootId <= 0) {
            return self::ROOT_NOT_CHOSEN;
        }

        return $this->rootPath() === null ? self::ROOT_MISSING : self::ROOT_OK;
    }

    /**
     * The line a product run starts with: where hotels go, or why none is
     * added (a hotel whose product already exists is still linked).
     */
    public function summaryLine(): string
    {
        return match ($this->rootProblem()) {
            self::ROOT_NOT_CHOSEN => 'WARNING: No root category for hotels is chosen (Settings → Novoton Holidays → Root category for hotels), so no hotel is added as a product. Hotels whose product already exists are still linked.',
            self::ROOT_MISSING => "WARNING: The root category for hotels (#{$this->rootId}) no longer exists. Until another is chosen (Settings → Novoton Holidays → Root category for hotels), no hotel is added as a product. Hotels whose product already exists are still linked.",
            default => "Categories: root category #{$this->rootId} › {country} › {resort}, created when missing.",
        };
    }

    /**
     * The category for a hotel in $resort, $country (as Novoton sends them:
     * SUNNY BEACH, BULGARIA), created on the way when missing. A hotel with
     * no resort goes to its country's category.
     *
     * @return int the category_id; 0 when there is no root, or a level
     *             could not be created
     */
    public function categoryFor(string $country, ?string $resort): int
    {
        $rootPath = $this->rootPath();
        $country = self::clip(mb_strtoupper(trim($country)));
        if ($rootPath === null || $country === '') {
            return 0;
        }

        $countryNames = CountryNames::forLanguages($country, $this->languages(), $this->countryNamesPerLanguage);
        $countryId = $this->level($rootPath, $this->rootId, $country, '', $countryNames, [...array_values($countryNames), $country]);

        $resort = trim((string) $resort);
        $resortKey = self::key($resort);
        if ($countryId <= 0 || $resortKey === '') {
            return $countryId;
        }

        $resortName = DashboardSummary::displayName($resort);

        return $this->level($rootPath, $countryId, $country, $resortKey, array_fill_keys($this->languages(), $resortName), [$resort]);
    }

    /**
     * How names compare: case, punctuation and "&" / "AND" aside, so
     * "St. Constantine & Elena" matches ST.CONSTANTINE AND ELENA.
     */
    public static function key(string $name): string
    {
        return self::clip(mb_strtoupper(DisplayFormatter::normalizeResortName($name)));
    }

    /**
     * One level: the remembered category while it is inside the root, else
     * the parent's child with one of $matches as its name, else a new one.
     *
     * @param array<string, string> $names lang_code => name, for a new category
     * @param list<string> $matches names an existing child may have
     */
    private function level(string $rootPath, int $parentId, string $country, string $resortKey, array $names, array $matches): int
    {
        $runKey = $country . "\n" . $resortKey;
        if (isset($this->resolved[$runKey])) {
            return $this->resolved[$runKey];
        }

        $categoryId = $this->memory->find($country, $resortKey);
        if ($categoryId <= 0 || !$this->isInside($categoryId, $rootPath)) {
            $categoryId = $this->child($parentId, $matches);
            if ($categoryId <= 0) {
                $categoryId = $this->tree->create($parentId, $names);
            }
            if ($categoryId > 0) {
                $this->memory->remember($country, $resortKey, $categoryId);
            }
        }

        // A level that could not be created stays 0 for this run, so one
        // failure is not repeated for every hotel; the next run tries again.
        $this->resolved[$runKey] = max(0, $categoryId);

        return $this->resolved[$runKey];
    }

    /** @param list<string> $matches */
    private function child(int $parentId, array $matches): int
    {
        $keys = array_map(self::key(...), $matches);
        foreach ($this->tree->children($parentId) as $categoryId => $names) {
            foreach ($names as $name) {
                if (in_array(self::key($name), $keys, true)) {
                    return $categoryId;
                }
            }
        }

        return 0;
    }

    /** Below the root, at any depth (the root itself is not inside it). */
    private function isInside(int $categoryId, string $rootPath): bool
    {
        $path = $this->tree->idPath($categoryId);

        return $path !== null && str_starts_with($path, $rootPath . '/');
    }

    private function rootPath(): ?string
    {
        if (!$this->rootLooked) {
            $this->rootLooked = true;
            $this->rootPath = $this->rootId > 0 ? $this->tree->idPath($this->rootId) : null;
        }

        return $this->rootPath;
    }

    /** @return non-empty-list<string> */
    private function languages(): array
    {
        if ($this->languages === null) {
            $languages = $this->tree->languages();
            $this->languages = $languages !== [] ? $languages : ['en'];
        }

        return $this->languages;
    }

    private static function clip(string $value): string
    {
        return mb_substr($value, 0, self::KEY_LENGTH);
    }
}
