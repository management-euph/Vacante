<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\DashboardSummary;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;

/**
 * Novoton → Categories (docs/novoton-category-mapping-plan.md, phase 2):
 * where each destination sold puts its hotels, as the resolver's preview()
 * says, so the page shows what the next product run does. Saving the root
 * category here never moves a product.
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
 * @phpstan-type ResortRow array{key: string, name: string, label: string, hotels: int, priced: int, products: int, to_move: int, same_as: string, level: Level, search: string}
 * @phpstan-type CountryRow array{key: string, name: string, resorts: int, hotels: int, products: int, to_move: int, level: Level, rows: list<ResortRow>, search: string, new: int, warn: int}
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
     * The page: every destination sold with its category, the counts and
     * three examples of where a hotel goes.
     *
     * @param Destinations $destinations from destinations()
     * @param list<ProductPlace> $products CategoryPageRepository::productPlaces()
     *
     * @return array{root_id: int, root_problem: string, root_label: string, countries: list<CountryRow>, tiles: array<string, int>, examples: list<array{where: string, path: string, category_id: int, kind: string}>, warnings: int, filters: array{new: int, warn: int, to_move: int}}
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

            $rows = [];
            foreach ($groups[$country] as $group) {
                // A resort whose name folds to nothing goes to its country.
                $level = $group['key'] === ''
                    ? $countryLevel
                    : self::levelView($previews[$country]['resorts'][$group['key']] ?? null, $paths, $countryLevel['path'], $language);
                $main = DashboardSummary::displayName($group['spellings'][0]['resort']);
                foreach ($group['spellings'] as $i => $spelling) {
                    [$productCount, $toMove] = self::productCounts($placed[$country][mb_strtoupper($spelling['resort'])] ?? [], $level);
                    $rows[] = [
                        'key' => $group['key'],
                        'name' => $spelling['resort'],
                        'label' => DashboardSummary::displayName($spelling['resort']),
                        'hotels' => $spelling['hotels'],
                        'priced' => $spelling['priced'],
                        'products' => $productCount,
                        'to_move' => $toMove,
                        'same_as' => $i > 0 ? $main : '',
                        'level' => $level,
                        'search' => mb_strtolower($spelling['resort']),
                    ];
                }
            }

            $countries[] = [
                'key' => $country,
                'name' => $countryName,
                'resorts' => count(array_filter($groups[$country], static fn (array $g): bool => $g['key'] !== '')),
                'hotels' => array_sum(array_column($rows, 'hotels')),
                'products' => array_sum(array_column($rows, 'products')),
                'to_move' => array_sum(array_column($rows, 'to_move')),
                'level' => $countryLevel,
                'rows' => $rows,
                'search' => mb_strtolower($countryName . ' ' . $country . ' ' . implode(' ', array_column($rows, 'name'))),
                'new' => self::countLevels($countryLevel, $rows, static fn (array $l): bool => $l['state'] === HotelCategoryResolver::LEVEL_NEW),
                'warn' => self::countLevels($countryLevel, $rows, static fn (array $l): bool => $l['warn']),
            ];
        }
        usort($countries, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return [
            'root_id' => $rootId,
            'root_problem' => $rootProblem,
            'root_label' => $rootLabel,
            'countries' => $countries,
            'tiles' => self::tiles($countries),
            'examples' => self::examples($countries),
            'warnings' => array_sum(array_column($countries, 'warn')),
            // The countries each filter of the page shows.
            'filters' => [
                'new' => count(array_filter($countries, static fn (array $c): bool => $c['new'] > 0)),
                'warn' => count(array_filter($countries, static fn (array $c): bool => $c['warn'] > 0)),
                'to_move' => count(array_filter($countries, static fn (array $c): bool => $c['to_move'] > 0)),
            ],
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

    /**
     * The add-on's countries that are not sold, named in $language.
     *
     * @param list<string> $allCountries Constants::COUNTRIES
     * @param Destinations $destinations
     *
     * @return list<string>
     */
    public static function notSold(array $allCountries, array $destinations, string $language): array
    {
        $names = [];
        foreach ($allCountries as $country) {
            if (!isset($destinations[$country])) {
                $names[] = self::countryName($country, $language);
            }
        }
        sort($names);

        return $names;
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
     * Its products, and how many are not in the category the rule gives them
     * (none counted while there is no root: nothing can be moved).
     *
     * @param list<int> $categories each product's main category
     * @param Level $level
     *
     * @return array{0: int, 1: int}
     */
    private static function productCounts(array $categories, array $level): array
    {
        if ($level['state'] === self::STATE_NONE) {
            return [count($categories), 0];
        }
        $toMove = 0;
        foreach ($categories as $categoryId) {
            if ($level['category_id'] === 0 || $categoryId !== $level['category_id']) {
                $toMove++;
            }
        }

        return [count($categories), $toMove];
    }

    /**
     * The levels of a country matching $test: the country's, and each
     * resort's once (spellings of one resort share it).
     *
     * @param Level $countryLevel
     * @param list<ResortRow> $rows
     * @param callable(Level): bool $test
     */
    private static function countLevels(array $countryLevel, array $rows, callable $test): int
    {
        $n = $test($countryLevel) ? 1 : 0;
        foreach ($rows as $row) {
            if ($row['same_as'] === '' && $row['key'] !== '' && $test($row['level'])) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param list<CountryRow> $countries
     *
     * @return array<string, int>
     */
    private static function tiles(array $countries): array
    {
        $tiles = ['countries' => count($countries), 'resorts' => 0, 'ready_countries' => 0, 'ready_resorts' => 0, 'new_countries' => 0, 'new_resorts' => 0, 'products' => 0, 'to_move' => 0];
        $ready = [HotelCategoryResolver::LEVEL_REMEMBERED, HotelCategoryResolver::LEVEL_FOUND];
        foreach ($countries as $country) {
            $tiles['resorts'] += $country['resorts'];
            $tiles['products'] += $country['products'];
            $tiles['to_move'] += $country['to_move'];
            $tiles['ready_countries'] += in_array($country['level']['state'], $ready, true) ? 1 : 0;
            $tiles['new_countries'] += $country['level']['state'] === HotelCategoryResolver::LEVEL_NEW ? 1 : 0;
            foreach ($country['rows'] as $row) {
                if ($row['same_as'] !== '' || $row['key'] === '') {
                    continue;
                }
                $tiles['ready_resorts'] += in_array($row['level']['state'], $ready, true) ? 1 : 0;
                $tiles['new_resorts'] += $row['level']['state'] === HotelCategoryResolver::LEVEL_NEW ? 1 : 0;
            }
        }

        return $tiles;
    }

    /**
     * Three hotels' way, from the destinations themselves: a resort whose
     * category exists, a new resort in a country that exists, and a resort
     * in a new country. With no root: the first three, none added.
     *
     * @param list<CountryRow> $countries
     *
     * @return list<array{where: string, path: string, category_id: int, kind: string}>
     */
    private static function examples(array $countries): array
    {
        $picked = [];
        foreach ($countries as $country) {
            foreach ($country['rows'] as $row) {
                if ($row['same_as'] !== '') {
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
