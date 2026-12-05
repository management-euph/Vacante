<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\DashboardSummary;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;

/**
 * Novoton → Categories (docs/novoton-category-mapping-plan.md, phase 2):
 * the root category, three examples of where a hotel goes, and what needs a
 * look among the categories of the destinations sold, as the resolver's
 * preview() sees them, so the page shows what the next product run does.
 * Which destinations are sold is Destinations' business, and the categories
 * themselves are in Products › Categories: this lists only what is wrong.
 * Saving the root category here never moves a product.
 *
 * Built from plain data (the catalog of resorts, the products' places), so
 * it is tested without a store. It returns states and numbers; the words are
 * the template's.
 *
 * A level (a country's or a resort's category) is one of:
 *  - remembered (AUTO): in use, remembered by ID;
 *  - found: not remembered yet, but its parent has a category with that name,
 *    which the first hotel uses;
 *  - new (NOT YET): created with the destination's first hotel;
 *  - none: no root category, so no hotel is added.
 * It warns (warn) when the category is disabled or hidden, or when the one
 * it remembered was deleted or moved out of the root (lost).
 *
 * @phpstan-type Level array{state: string, category_id: int, name: string, path: string, status: string, lost: string, lost_id: int, lost_path: string, warn: bool}
 * @phpstan-type Problem array{where: string, level: Level}
 * @phpstan-type Example array{where: string, path: string, category_id: int, kind: string}
 * @phpstan-type Row array{name: string, same_as: bool, level: Level}
 * @phpstan-type CountryRow array{key: string, name: string, level: Level, rows: list<Row>, problems: list<Problem>, to_move: int}
 * @phpstan-type Destinations array<string, list<array{resort: string, hotels: int, priced: int}>>
 * @phpstan-type ProductPlace array{product_id: int, country: string, resort: string, category_id: int}
 */
final class CategoriesPage
{
    public const string STATE_NONE = 'none';

    /**
     * The destinations sold, as a product run takes them: each country of
     * $countries that is sold, with its resorts in the catalog that may become
     * products (DestinationScope::productQuery(): the whitelist, or the
     * selected countries minus the excluded resorts). A sold country with no
     * synced hotel is there with no resorts.
     *
     * @param list<string> $countries ConfigProvider::getSelectedCountries()
     * @param list<array{country: string, resort: string, hotels: int, priced: int, products: int, live: int, first_seen: string, last_seen: string}> $catalog DestinationWhitelistRepository::catalog()
     *
     * @return Destinations country => its resorts
     */
    public static function destinations(DestinationScope $scope, array $countries, array $catalog): array
    {
        $byCountry = [];
        foreach ($catalog as $row) {
            $byCountry[mb_strtoupper(trim($row['country']))][] = $row;
        }

        $sold = [];
        foreach ($countries as $country) {
            $country = mb_strtoupper(trim($country));
            if ($country === '' || isset($sold[$country])) {
                continue;
            }
            $query = $scope->productQuery($country);
            if ($query['skip']) {
                continue;
            }
            $sold[$country] = [];
            foreach ($byCountry[$country] ?? [] as $row) {
                if (self::sells($query, $row['resort'])) {
                    $sold[$country][] = ['resort' => $row['resort'], 'hotels' => $row['hotels'], 'priced' => $row['priced']];
                }
            }
        }

        return $sold;
    }

    /**
     * Whether a product run takes hotels from this resort.
     *
     * @param list<string> $countries ConfigProvider::getSelectedCountries()
     */
    public static function isSold(DestinationScope $scope, array $countries, string $country, string $resort): bool
    {
        $country = mb_strtoupper(trim($country));
        $selected = array_map(static fn (string $c): string => mb_strtoupper(trim($c)), $countries);

        return in_array($country, $selected, true) && self::sells($scope->productQuery($country), $resort);
    }

    /**
     * The page: the root category, whether anything is sold, three examples
     * of where a hotel goes, and what needs a look: a category that is
     * disabled or hidden, or one it remembered that was deleted or moved out
     * of the root (problems), and, by country, the products that are not in
     * the category their destination gets (to_move).
     *
     * @param Destinations $destinations from destinations()
     * @param list<ProductPlace> $products CategoryPageRepository::productPlaces()
     *
     * @return array{root_id: int, root_problem: string, root_label: string, sold: bool, examples: list<Example>, problems: list<Problem>, to_move: list<array{name: string, n: int}>}
     */
    public static function build(HotelCategoryResolver $resolver, CategoryTreeInterface $tree, array $destinations, array $products, string $language): array
    {
        $rootId = $resolver->rootId();
        $rootProblem = $resolver->rootProblem();

        // Where each destination goes, read once. A resort's category is named
        // after the first hotel's spelling; the page shows its main one.
        $previews = [];
        $groups = [];
        $ids = [$rootId];
        foreach ($destinations as $country => $resorts) {
            $groups[$country] = self::spellings($resorts);
            $previews[$country] = ['country' => $resolver->preview($country, null), 'resorts' => []];
            foreach ($groups[$country] as $group) {
                if ($group['key'] !== '') {
                    $previews[$country]['resorts'][$group['key']] = $resolver->preview($country, $group['spellings'][0]['resort'])[1] ?? null;
                }
            }
            foreach ([...$previews[$country]['country'], ...array_filter($previews[$country]['resorts'])] as $level) {
                $ids[] = $level['category_id'];
                $ids[] = $level['lost_id'];
            }
        }
        $paths = new CategoryPaths($tree, $ids, $rootId, $language);
        $rootLabel = $rootProblem === HotelCategoryResolver::ROOT_OK ? $paths->name($rootId) : '';

        $placed = self::placedProducts($products);
        $countries = [];
        foreach (array_keys($destinations) as $country) {
            $countryName = self::countryName($country, $language);
            $countryLevel = self::levelView($previews[$country]['country'][0] ?? null, $paths, $rootLabel, $language);
            $countryProblems = $countryLevel['warn'] ? [['where' => $country, 'level' => $countryLevel]] : [];

            $rows = [];
            $outOfPlace = 0;
            foreach ($groups[$country] as $group) {
                // A resort whose name folds to nothing goes to its country.
                $level = $group['key'] === ''
                    ? $countryLevel
                    : self::levelView($previews[$country]['resorts'][$group['key']] ?? null, $paths, $countryLevel['path'], $language);
                // Once per resort: its spellings share the category.
                if ($group['key'] !== '' && $level['warn']) {
                    $countryProblems[] = ['where' => $group['spellings'][0]['resort'] . ', ' . $country, 'level' => $level];
                }
                foreach ($group['spellings'] as $i => $spelling) {
                    $outOfPlace += self::outOfPlace($placed[$country][mb_strtoupper($spelling['resort'])] ?? [], $level);
                    $rows[] = ['name' => $spelling['resort'], 'same_as' => $i > 0, 'level' => $level];
                }
            }

            $countries[] = ['key' => $country, 'name' => $countryName, 'level' => $countryLevel, 'rows' => $rows, 'problems' => $countryProblems, 'to_move' => $outOfPlace];
        }
        usort($countries, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        $problems = [];
        $toMove = [];
        foreach ($countries as $country) {
            foreach ($country['problems'] as $problem) {
                $problems[] = $problem;
            }
            if ($country['to_move'] > 0) {
                $toMove[] = ['name' => $country['name'], 'n' => $country['to_move']];
            }
        }

        return [
            'root_id' => $rootId,
            'root_problem' => $rootProblem,
            'root_label' => $rootLabel,
            'sold' => $destinations !== [],
            'examples' => self::examples($countries),
            'problems' => $problems,
            'to_move' => $toMove,
        ];
    }

    /**
     * "Test a hotel": where this hotel goes, level by level, and where its
     * product is now.
     *
     * @param array{hotel_id: string, hotel_name: string, country: string, resort: string, product_id: int, category_id: int} $hotel
     *
     * @return array{hotel: array{hotel_id: string, hotel_name: string, country: string, resort: string, product_id: int, category_id: int}, sold: bool, root_problem: string, root_label: string, levels: list<array{level: string, view: Level}>, target: Level, product_path: string, in_place: bool}
     */
    public static function probe(HotelCategoryResolver $resolver, CategoryTreeInterface $tree, array $hotel, bool $sold, string $language): array
    {
        $rootId = $resolver->rootId();
        $rootProblem = $resolver->rootProblem();
        $levels = $resolver->preview($hotel['country'], $hotel['resort']);

        $ids = [$rootId, $hotel['category_id']];
        foreach ($levels as $level) {
            $ids[] = $level['category_id'];
            $ids[] = $level['lost_id'];
        }
        $paths = new CategoryPaths($tree, $ids, $rootId, $language);
        $rootLabel = $rootProblem === HotelCategoryResolver::ROOT_OK ? $paths->name($rootId) : '';

        $views = [];
        $parentPath = $rootLabel;
        foreach ($levels as $level) {
            $view = self::levelView($level, $paths, $parentPath, $language);
            $views[] = ['level' => $level['level'], 'view' => $view];
            $parentPath = $view['path'];
        }
        $target = $views === [] ? self::levelView(null, $paths, '', $language) : $views[count($views) - 1]['view'];

        return [
            'hotel' => $hotel,
            'sold' => $sold,
            'root_problem' => $rootProblem,
            'root_label' => $rootLabel,
            'levels' => $views,
            'target' => $target,
            'product_path' => $hotel['product_id'] > 0 ? $paths->path($hotel['category_id']) : '',
            'in_place' => $hotel['product_id'] > 0 && $target['category_id'] > 0 && $hotel['category_id'] === $target['category_id'],
        ];
    }

    /**
     * The root category choices: every category (CategoryOptions::build()),
     * the chosen one selected.
     *
     * @param array<int, string> $options category_id => "Parent / Child"
     *
     * @return list<array{value: int, label: string, selected: bool}>
     */
    public static function rootOptions(array $options, int $chosen): array
    {
        $list = [];
        foreach ($options as $id => $label) {
            $list[] = ['value' => $id, 'label' => $label, 'selected' => $id === $chosen];
        }

        return $list;
    }

    /** @param array{skip: bool, exclude: list<string>, only: list<string>|null} $query */
    private static function sells(array $query, string $resort): bool
    {
        if ($query['skip']) {
            return false;
        }
        $resort = trim($resort);
        if ($query['only'] !== null) {
            $only = array_map(static fn (string $name): string => mb_strtoupper(trim($name)), $query['only']);
            if (!in_array(mb_strtoupper($resort), $only, true)) {
                return false;
            }
        }

        return !ConfigProvider::isResortExcluded($resort, $query['exclude']);
    }

    private static function countryName(string $country, string $language): string
    {
        return CountryNames::forLanguages($country, [$language], true)[$language] ?? DashboardSummary::displayName($country);
    }

    /**
     * A country's resorts, their spellings grouped by the key they share:
     * the resort with the most hotels first; in a group, the spelling with
     * the most hotels first.
     *
     * @param list<array{resort: string, hotels: int, priced: int}> $resorts
     *
     * @return list<array{key: string, hotels: int, spellings: non-empty-list<array{resort: string, hotels: int, priced: int}>}>
     */
    private static function spellings(array $resorts): array
    {
        $byKey = [];
        foreach ($resorts as $resort) {
            // Prefixed: a resort called "2000" must not become an int key.
            $byKey['k' . HotelCategoryResolver::key($resort['resort'])][] = $resort;
        }

        $groups = [];
        foreach ($byKey as $prefixed => $spellings) {
            usort($spellings, static fn (array $a, array $b): int => [$b['hotels'], $a['resort']] <=> [$a['hotels'], $b['resort']]);
            $groups[] = ['key' => substr((string) $prefixed, 1), 'hotels' => array_sum(array_column($spellings, 'hotels')), 'spellings' => $spellings];
        }
        usort($groups, static fn (array $a, array $b): int => [$b['hotels'], $a['spellings'][0]['resort']] <=> [$a['hotels'], $b['spellings'][0]['resort']]);

        return $groups;
    }

    /**
     * @param array{level: string, key: string, names: array<string, string>, category_id: int, state: string, lost: string, lost_id: int}|null $level null: no root
     *
     * @return Level
     */
    private static function levelView(?array $level, CategoryPaths $paths, string $parentPath, string $language): array
    {
        if ($level === null) {
            return ['state' => self::STATE_NONE, 'category_id' => 0, 'name' => '', 'path' => '', 'status' => '', 'lost' => '', 'lost_id' => 0, 'lost_path' => '', 'warn' => false];
        }

        $id = $level['category_id'];
        $newName = $level['names'][$language] ?? (string) (reset($level['names']) ?: '');
        $status = $id > 0 ? $paths->status($id) : '';

        return [
            'state' => $level['state'],
            'category_id' => $id,
            'name' => $id > 0 ? $paths->name($id) : $newName,
            'path' => $id > 0 ? $paths->path($id) : ($parentPath === '' ? $newName : $parentPath . CategoryPaths::SEPARATOR . $newName),
            'status' => $status,
            'lost' => $level['lost'],
            'lost_id' => $level['lost_id'],
            'lost_path' => $level['lost'] === HotelCategoryResolver::LOST_MOVED_OUT ? $paths->path($level['lost_id']) : '',
            'warn' => $level['lost'] !== '' || ($status !== '' && $status !== 'A'),
        ];
    }

    /**
     * @param list<ProductPlace> $products
     *
     * @return array<string, array<string, list<int>>> country => RESORT => main category of each product
     */
    private static function placedProducts(array $products): array
    {
        $placed = [];
        foreach ($products as $product) {
            $placed[$product['country']][mb_strtoupper($product['resort'])][] = $product['category_id'];
        }

        return $placed;
    }

    /**
     * How many of these products are not in the category the rule gives
     * them (none while there is no root: nothing can be moved).
     *
     * @param list<int> $categories each product's main category
     * @param Level $level
     */
    private static function outOfPlace(array $categories, array $level): int
    {
        if ($level['state'] === self::STATE_NONE) {
            return 0;
        }

        return count(array_filter($categories, static fn (int $id): bool => $level['category_id'] === 0 || $id !== $level['category_id']));
    }

    /**
     * Three hotels' way, from the destinations themselves: a resort whose
     * category exists, a new resort in a country that exists, and a resort
     * in a new country. With no root: the first three, none added.
     *
     * @param list<CountryRow> $countries
     *
     * @return list<Example>
     */
    private static function examples(array $countries): array
    {
        $picked = [];
        foreach ($countries as $country) {
            foreach ($country['rows'] as $row) {
                if ($row['same_as']) {
                    continue;
                }
                $kind = match (true) {
                    $row['level']['state'] === self::STATE_NONE => 'none',
                    $row['level']['category_id'] > 0 => 'ready',
                    $country['level']['category_id'] > 0 => 'new_resort',
                    default => 'new_country',
                };
                $taken = array_column($picked, 'kind');
                if ($kind === 'none' ? count($picked) < 3 : !in_array($kind, $taken, true)) {
                    $picked[] = ['where' => $row['name'] . ', ' . $country['key'], 'path' => $row['level']['path'], 'category_id' => $row['level']['category_id'], 'kind' => $kind];
                }
            }
        }
        $order = ['none' => 0, 'ready' => 1, 'new_resort' => 2, 'new_country' => 3];
        usort($picked, static fn (array $a, array $b): int => $order[$a['kind']] <=> $order[$b['kind']]);

        return $picked;
    }
}
