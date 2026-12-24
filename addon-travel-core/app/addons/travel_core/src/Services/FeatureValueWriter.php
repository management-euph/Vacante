<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Traits\CsCartFeatureAssignment;

/**
 * Writes values to a product's CS-Cart features in each feature's own style,
 * for the Feature Mappings tabs that write facts (CircuitFeatureAssigner,
 * PackageFeatureAssigner): the feature decides the shape, never the caller,
 * so the storefront filters stay CS-Cart's own.
 *
 *  - a list of values (S, E, M): the values asked for, several for
 *    checkboxes, the first for a one-value list; a value named but missing
 *    is created (cut to the 255 letters a value name holds);
 *  - numbers: a Number feature holds the lowest, a Text feature their words,
 *    a list the value that starts with each number, made when missing. Only
 *    numbers go to a Number list (N);
 *  - a single checkbox (C): ticked, or cleared.
 *
 * It remembers each feature's type and values for its own life, the values
 * it makes included: one writer per run.
 */
final class FeatureValueWriter
{
    use CsCartFeatureAssignment;

    /** CS-Cart feature types holding a list of values (variants). */
    public const array VARIANT_TYPES = ['S', 'N', 'E', 'M'];

    /** The feature types a number can be written to: a Number, a Text, or a list. */
    public const array NUMBER_TYPES = ['O', 'T', ...self::VARIANT_TYPES];

    /** CS-Cart's single checkbox (yes/no). */
    public const string CHECKBOX = 'C';

    /**
     * What a detail can be written to, by the style it needs: a list of
     * words, so not a Number list; a number, a text or any list; a single
     * checkbox.
     */
    public const array STYLES = [
        'list' => ['S', 'E', 'M'],
        'number' => self::NUMBER_TYPES,
        'checkbox' => [self::CHECKBOX],
    ];

    /** The width of a variant's name in the database. */
    private const int MAX_NAME = 255;

    /** Products cleared per query. */
    private const int CLEAR_BATCH = 500;

    /** @var array<int, array<int|string, int>> feature_id => variant name => variant_id (a numeric name such as "7" is an int key in PHP) */
    private array $variants = [];

    /** @var array<int, array<string, int>> feature_id => a place's code => the variant that stands for it (placeVariants()) */
    private array $places = [];

    /** @var array<int, list<int>> feature_id => its variant ids, for the features whose values are linked */
    private array $ownIds = [];

    /** The feature's CS-Cart type (S, M, O, T, C…); '' when it does not exist. */
    public function type(int $featureId): string
    {
        return $this->featureType($featureId);
    }

    /**
     * The links to the feature's own values: a value linked while the detail
     * had another feature is not one of them, and must not be written under
     * this one.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, int> $links key => variant_id (0: not linked)
     *
     * @return array<TKey, int>
     */
    private function ownLinks(int $featureId, array $links): array
    {
        if (array_filter($links) === []) {
            return [];
        }
        $own = $this->ownIds[$featureId] ??= TypeCoerce::toIntList(db_get_fields('SELECT variant_id FROM ?:product_feature_variants WHERE feature_id = ?i', $featureId));

        return array_filter($links, static fn (int $variantId): bool => in_array($variantId, $own, true));
    }

    /**
     * Numbers (nights, a difficulty, the stars…) in the feature's own style:
     * a Number feature holds the lowest, a Text feature their words, a list
     * the values that start with each number (several for checkboxes, the
     * lowest otherwise), made when missing.
     *
     * @param list<int> $numbers at least one, each above 0
     * @param \Closure(int, string): string $label a number's words in a language
     * @param array<int, list<string>> $words number => other names a list value may have for it
     *
     * @return int 1 when written, 0 when the feature cannot hold numbers
     */
    public function setNumbers(int $productId, int $featureId, array $numbers, \Closure $label, array $words = []): int
    {
        $numbers = array_values(array_unique($numbers));
        sort($numbers);
        $lowest = $numbers[0] ?? 0;
        if ($lowest <= 0) {
            return 0;
        }
        $type = $this->type($featureId);
        if ($type === 'O') {
            return $this->setPlainValue($productId, $featureId, static fn (string $lang): array => ['value' => '', 'value_int' => $lowest]);
        }
        if ($type === 'T') {
            return $this->setPlainValue($productId, $featureId, static fn (string $lang): array => [
                'value' => implode(', ', array_map(static fn (int $n): string => $label($n, $lang), $numbers)),
                'value_int' => null,
            ]);
        }
        if (!in_array($type, self::VARIANT_TYPES, true)) {
            return 0;
        }

        $variantIds = [];
        foreach ($type === 'M' ? $numbers : [$lowest] as $number) {
            $known = $this->variantNames($featureId);
            $variantId = self::numberVariant($number, $known);
            foreach ($variantId === 0 ? ($words[$number] ?? []) : [] as $word) {
                // A value named by its words alone ("Moderate") stands for the number too.
                $variantId = VariantResolver::matchName($word, $known) ?? 0;
                if ($variantId > 0) {
                    break;
                }
            }
            if ($variantId === 0) {
                // A Number list holds bare numbers; a text list reads "7 nights".
                $variantId = $type === 'N'
                    ? $this->createVariant($featureId, (string) $number)
                    : $this->createVariant($featureId, $label($number, 'en'), $label($number, 'ro'));
                if ($variantId > 0) {
                    $this->variants[$featureId][(string) $number] = $variantId;
                }
            }
            if ($variantId > 0) {
                $variantIds[] = $variantId;
            }
        }
        if ($variantIds === []) {
            return 0;
        }
        $written = $this->setVariants($productId, $featureId, $variantIds);
        if ($type === 'N') {
            // A Number list filters on value_int: the number, not the variant id.
            db_query('UPDATE ?:product_features_values SET value_int = ?d WHERE feature_id = ?i AND product_id = ?i', $lowest, $featureId, $productId);
        }

        return $written;
    }

    /**
     * The product's values of a list feature become exactly $variantIds
     * (several for checkboxes; the first one for a one-value feature).
     *
     * @param list<int> $variantIds
     * @param bool $clearWhenEmpty an empty list removes the product's values
     *
     * @return int 1 when written, 0 when nothing was (no value, or not a list feature)
     */
    public function setVariants(int $productId, int $featureId, array $variantIds, bool $clearWhenEmpty = false): int
    {
        $type = $this->type($featureId);
        if (!in_array($type, self::VARIANT_TYPES, true)) {
            return 0;
        }
        if ($variantIds === []) {
            if ($clearWhenEmpty) {
                $this->clear($productId, $featureId);
            }

            return 0;
        }
        if ($type === 'M') {
            $this->syncCheckboxValues($productId, $featureId, $variantIds);
        } else {
            $this->assignSelectBoxValue($productId, $featureId, $variantIds[0]);
        }

        return 1;
    }

    /**
     * The feature's values named $names; one it does not have is created.
     *
     * @param list<string> $names
     *
     * @return list<int>
     */
    public function variantIds(int $featureId, array $names): array
    {
        $known = $this->variantNames($featureId);
        $ids = [];
        foreach ($names as $name) {
            $name = self::fit($name);
            if ($name === '') {
                continue;
            }
            $id = VariantResolver::matchName($name, $known) ?? 0;
            if ($id === 0) {
                $id = $this->createVariant($featureId, $name);
                if ($id > 0) {
                    $known[$name] = $id;
                    $this->variants[$featureId][$name] = $id;
                }
            }
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The values that stand for places (cities, countries, airports): the
     * feature's value that means the same place, whoever wrote its name and
     * however ("Bucuresti", "București", "Bucharest"), else one made with
     * the place's English and Romanian names.
     *
     * @param list<string> $names as the suppliers send them
     * @param \Closure(string): (array{code: string, en: string, ro: string}|null) $identify the place a name means: PlaceNames, WorldCountries or AirportNames
     *
     * @return list<int> each once, in the order of the names
     */
    public function placeVariants(int $featureId, array $names, \Closure $identify): array
    {
        if (!isset($this->places[$featureId])) {
            $this->places[$featureId] = [];
            foreach ($this->variantNames($featureId) as $known => $id) {
                $code = $identify((string) $known)['code'] ?? '';
                if ($code !== '') {
                    $this->places[$featureId][$code] ??= $id;
                }
            }
        }
        $ids = [];
        foreach ($names as $name) {
            $place = $identify($name);
            if ($place === null) {
                continue;
            }
            $id = $this->places[$featureId][$place['code']] ?? 0;
            if ($id === 0) {
                $id = $this->createVariant($featureId, self::fit($place['en']), self::fit($place['ro']));
                $this->places[$featureId][$place['code']] = $id;
            }
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The values that stand for $keys, the ways a trip travels or the months
     * it leaves in: the one the admin chose, else the feature's value with
     * one of the key's names, else one made with the first two (English,
     * Romanian; a month's in calendar order). Only the first key's for a
     * feature that holds one value; a key with no names has none.
     *
     * @param list<int|string> $keys
     * @param array<int|string, list<string>> $names key => its names (TripValueNames)
     * @param array<int|string, int> $links key => the variant the admin chose (0: by name)
     *
     * @return list<int> each once, in the order of the keys sorted
     */
    public function knownVariants(int $featureId, array $keys, array $names, array $links): array
    {
        $keys = array_values(array_unique(array_filter($keys, static fn (int|string $key): bool => isset($names[$key]))));
        sort($keys);
        if ($this->type($featureId) !== 'M') {
            $keys = array_slice($keys, 0, 1);
        }
        $links = $this->ownLinks($featureId, $links);
        $ids = [];
        foreach ($keys as $key) {
            $id = $links[$key] ?? 0;
            foreach ($id === 0 ? $names[$key] : [] as $name) {
                $id = VariantResolver::matchName($name, $this->variantNames($featureId)) ?? 0;
                if ($id > 0) {
                    break;
                }
            }
            if ($id === 0) {
                $id = $this->createVariant($featureId, $names[$key][0] ?? '', $names[$key][1] ?? '', is_int($key) ? $key : 0);
                if ($id > 0) {
                    $this->variants[$featureId][$names[$key][0] ?? ''] = $id;
                }
            }
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Ticks a single checkbox (yes/no) feature on the product.
     *
     * @return int 1 when written, 0 when the feature is no single checkbox
     */
    public function setChecked(int $productId, int $featureId): int
    {
        if ($this->type($featureId) !== self::CHECKBOX) {
            return 0;
        }

        return $this->setPlainValue($productId, $featureId, static fn (string $lang): array => ['value' => 'Y', 'value_int' => null]);
    }

    /** The product holds no value of the feature any more. */
    public function clear(int $productId, int $featureId): void
    {
        db_query('DELETE FROM ?:product_features_values WHERE feature_id = ?i AND product_id = ?i', $featureId, $productId);
    }

    /**
     * Many products hold no value of these features any more.
     *
     * @param list<int> $productIds
     * @param list<int> $featureIds
     *
     * @return int how many of the products held a value of one of them
     */
    public function clearProducts(array $productIds, array $featureIds): int
    {
        $featureIds = array_values(array_unique(array_filter($featureIds, static fn (int $id): bool => $id > 0)));
        $productIds = array_values(array_unique(array_filter($productIds, static fn (int $id): bool => $id > 0)));
        if ($featureIds === [] || $productIds === []) {
            return 0;
        }
        $cleared = 0;
        foreach (array_chunk($productIds, self::CLEAR_BATCH) as $batch) {
            // Only the products that hold a value: most never had one.
            $holding = TypeCoerce::toIntList(db_get_fields(
                'SELECT DISTINCT product_id FROM ?:product_features_values WHERE feature_id IN (?n) AND product_id IN (?n)',
                $featureIds,
                $batch,
            ));
            if ($holding === []) {
                continue;
            }
            db_query('DELETE FROM ?:product_features_values WHERE feature_id IN (?n) AND product_id IN (?n)', $featureIds, $holding);
            $cleared += count($holding);
        }

        return $cleared;
    }

    /**
     * The value of a list feature whose name starts with $number ("4",
     * "4 stars", "4 stele"); 0 when none does.
     *
     * @param array<int|string, int> $variants variant name => variant_id
     */
    public static function numberVariant(int $number, array $variants): int
    {
        foreach ($variants as $name => $id) {
            if (preg_match('/^\s*(\d+)(?!\d)/', (string) $name, $m) === 1 && (int) $m[1] === $number) {
                return $id;
            }
        }

        return 0;
    }

    /**
     * A value name as a feature value can hold it: one line, trimmed, and at
     * most 255 characters (the width of a variant's name), cut with "…".
     */
    public static function fit(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return mb_strlen($name) > self::MAX_NAME ? rtrim(mb_substr($name, 0, self::MAX_NAME - 1)) . '…' : $name;
    }

    /** "7 nights" / "7 nopți": the value made when a list feature has none for the nights. */
    public static function nightsLabel(int $nights, string $lang): string
    {
        if ($lang === 'ro') {
            return $nights . ($nights === 1 ? ' noapte' : ' nopți');
        }

        return $nights . ($nights === 1 ? ' night' : ' nights');
    }

    /**
     * A feature with no list of values (Number, Text, single checkbox): one
     * row a language.
     *
     * @param callable(string): array{value: string, value_int: int|null} $row the value for a language
     */
    private function setPlainValue(int $productId, int $featureId, callable $row): int
    {
        $this->clear($productId, $featureId);
        foreach ($this->getActiveLanguages() as $lang) {
            db_query('INSERT INTO ?:product_features_values ?e', ['feature_id' => $featureId, 'product_id' => $productId, 'variant_id' => 0, 'lang_code' => $lang] + $row($lang));
        }

        return 1;
    }

    /**
     * @return array<int|string, int> the feature's values, name => variant_id (every language)
     */
    private function variantNames(int $featureId): array
    {
        if (!isset($this->variants[$featureId])) {
            $names = [];
            foreach (TypeCoerce::toRowList(db_get_array(
                'SELECT v.variant_id, d.variant FROM ?:product_feature_variants v'
                . ' JOIN ?:product_feature_variant_descriptions d ON d.variant_id = v.variant_id'
                . ' WHERE v.feature_id = ?i ORDER BY v.position, v.variant_id',
                $featureId,
            )) as $row) {
                $name = TypeCoerce::toString($row['variant'] ?? '');
                if ($name !== '' && !isset($names[$name])) {
                    $names[$name] = TypeCoerce::toInt($row['variant_id'] ?? 0);
                }
            }
            $this->variants[$featureId] = $names;
        }

        return $this->variants[$featureId];
    }
}
