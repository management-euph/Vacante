<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Dto\Circuit\CircuitFeatureFacts;

/**
 * Writes a circuit's facts to its product's CS-Cart features, as the admin
 * mapped them (Feature Mappings › Circuits, CircuitFeatureConfig).
 *
 * The feature decides the shape, never this class: a Number feature gets
 * the number, a Text feature the text, a feature with a list of values the
 * matching value — so the storefront filters stay CS-Cart's own.
 *
 *  - transport, month: only the values the admin linked; an unlinked one
 *    is left out.
 *  - countries, departure city, tags, included, not included: open lists; a
 *    value the feature does not have yet is created (cut to the 255 letters a
 *    value name holds).
 *  - duration, difficulty, group size, stars: numbers, in the feature's own
 *    style: a Number feature gets the number (the lowest of the stars), a
 *    Text feature its words ("7 nights", "4 stars"), a list the value that
 *    starts with the number ("7", "4 stars"), made when missing. A
 *    difficulty value may also be named by its word alone ("Moderate").
 *
 * A feature whose style cannot hold the fact is not written, nor is a value
 * linked while the fact had another feature. A fact the provider does not
 * know leaves its feature as it is, except the months: no departure on sale
 * means no month. The values are written by FeatureValueWriter, which
 * Feature Mappings › Packages shares.
 */
final class CircuitFeatureAssigner
{
    private readonly FeatureValueWriter $writer;

    /**
     * @param array{features: array<string, int>, values: array{transport: array<string, int>, month: array<int, int>}}|null $config the mapping; null reads the saved one
     */
    public function __construct(private ?array $config = null, ?FeatureValueWriter $writer = null)
    {
        $this->writer = $writer ?? new FeatureValueWriter();
    }

    /** @var array<string, string> field => what became of it, for the last assign() (REPORT_* values) */
    private array $report = [];

    public const string REPORT_WRITTEN = 'written';
    public const string REPORT_NO_DATA = 'no data stored for the circuit (run a full circuits sync)';
    public const string REPORT_NOT_LINKED = 'value not linked';
    public const string REPORT_STYLE = 'feature style cannot hold this detail';
    public const string REPORT_NO_MONTHS = 'no departure on sale in a month you linked';

    /**
     * What became of each MAPPED fact in the last assign(): REPORT_WRITTEN,
     * or why nothing was written. A fact with no feature chosen is not
     * listed: it is not a problem.
     *
     * @return array<string, string> field => REPORT_*
     */
    public function report(): array
    {
        return $this->report;
    }

    /**
     * @return int how many features were written for the product
     */
    public function assign(int $productId, CircuitFeatureFacts $facts): int
    {
        $this->report = [];
        $config = $this->config ??= CircuitFeatureConfig::load();
        if ($productId <= 0 || CircuitFeatureConfig::isEmpty($config)) {
            return 0;
        }
        $features = $config['features'];
        foreach ($features as $field => $featureId) {
            if ($featureId > 0 && !in_array($this->writer->type($featureId), FeatureValueWriter::STYLES[self::need($field)], true)) {
                $this->report[$field] = self::REPORT_STYLE;
                $features[$field] = 0;
            }
        }
        $written = 0;

        if ($features['transport'] > 0) {
            $transportVariant = $this->writer->ownLinks($features['transport'], $config['values']['transport'])[$facts->transport] ?? 0;
            if ($facts->transport === '') {
                $this->report['transport'] = self::REPORT_NO_DATA;
            } elseif ($transportVariant <= 0) {
                $this->report['transport'] = self::REPORT_NOT_LINKED;
            } else {
                $written += $this->note('transport', $this->writer->setVariants($productId, $features['transport'], [$transportVariant]));
            }
        }

        if ($features['duration'] > 0) {
            if ($facts->nights <= 0) {
                $this->report['duration'] = self::REPORT_NO_DATA;
            } else {
                $written += $this->note('duration', $this->writer->setNumbers($productId, $features['duration'], [$facts->nights], self::nightsLabel(...)));
            }
        }

        $numbers = [
            'difficulty' => $facts->difficulty >= 1 && $facts->difficulty <= 5 ? [$facts->difficulty] : [],
            'group_size' => $facts->groupSize > 0 ? [$facts->groupSize] : [],
            'stars' => array_values(array_filter($facts->stars, static fn (int $n): bool => $n >= 1 && $n <= 5)),
        ];
        $labels = ['difficulty' => self::difficultyLabel(...), 'group_size' => self::groupLabel(...), 'stars' => self::starsLabel(...)];
        foreach ($numbers as $field => $values) {
            if ($features[$field] <= 0) {
                continue;
            }
            if ($values === []) {
                $this->report[$field] = self::REPORT_NO_DATA;
            } else {
                $written += $this->note($field, $this->writer->setNumbers($productId, $features[$field], $values, $labels[$field], $field === 'difficulty' ? self::difficultyWords() : []));
            }
        }

        foreach (['countries' => $facts->countries, 'departure_city' => $facts->departureCities, 'tags' => $facts->tags, 'included' => $facts->included, 'not_included' => $facts->notIncluded] as $field => $names) {
            if ($features[$field] <= 0) {
                continue;
            }
            if ($names === []) {
                $this->report[$field] = self::REPORT_NO_DATA;
            } else {
                $written += $this->note($field, $this->writer->setVariants($productId, $features[$field], $this->writer->variantIds($features[$field], $names)));
            }
        }

        if ($features['month'] > 0) {
            $links = $this->writer->ownLinks($features['month'], $config['values']['month']);
            if ($links === []) {
                $this->report['month'] = self::REPORT_NOT_LINKED;
            } else {
                $variants = self::monthVariants($facts->months, $links);
                if ($variants === []) {
                    // None on sale, or none in a linked month: the product keeps no month.
                    $this->writer->setVariants($productId, $features['month'], [], true);
                    $this->report['month'] = self::REPORT_NO_MONTHS;
                } else {
                    $written += $this->note('month', $this->writer->setVariants($productId, $features['month'], $variants, true));
                }
            }
        }

        return $written;
    }

    /**
     * The style a fact's feature needs, a key of FeatureValueWriter::STYLES.
     * The Circuits tab flags a feature of another style.
     */
    public static function need(string $field): string
    {
        return in_array($field, ['duration', 'difficulty', 'group_size', 'stars'], true) ? 'number' : 'list';
    }

    /** Records REPORT_WRITTEN (or REPORT_STYLE when nothing could be written) for a field; returns $written. */
    private function note(string $field, int $written): int
    {
        $this->report[$field] = $written > 0 ? self::REPORT_WRITTEN : self::REPORT_STYLE;

        return $written;
    }

    /**
     * The feature values of the months a circuit leaves in: the linked ones
     * only, each once, in calendar order.
     *
     * @param list<int> $months 1–12
     * @param array<int, int> $links month => variant_id (0: not linked)
     *
     * @return list<int>
     */
    public static function monthVariants(array $months, array $links): array
    {
        return FeatureValueWriter::linkedVariants(array_values(array_filter($months, static fn (int $m): bool => $m >= 1 && $m <= 12)), $links);
    }

    /**
     * The value of a list feature that stands for $nights: the one whose
     * name starts with that number ("7", "7 nights", "7 nopți").
     *
     * @param array<int|string, int> $variants variant name => variant_id
     */
    public static function nightsVariant(int $nights, array $variants): int
    {
        return self::numberVariant($nights, $variants);
    }

    /**
     * The value of a list feature whose name starts with $number ("4",
     * "4 stars", "4 stele"); 0 when none does.
     *
     * @param array<int|string, int> $variants variant name => variant_id
     */
    public static function numberVariant(int $number, array $variants): int
    {
        return FeatureValueWriter::numberVariant($number, $variants);
    }

    /**
     * A value name as a feature value can hold it: one line, trimmed, and at
     * most 255 characters (the width of a variant's name), cut with "…".
     */
    public static function fit(string $name): string
    {
        return FeatureValueWriter::fit($name);
    }

    /** "7 nights" / "7 nopți": the value made when a list feature has none for the nights. */
    public static function nightsLabel(int $nights, string $lang): string
    {
        return FeatureValueWriter::nightsLabel($nights, $lang);
    }

    /** The difficulty's words, by level 1–5 (the page's own: travel_core.circuit_difficulty_N). */
    private const array DIFFICULTY_WORDS = [
        'en' => [1 => 'Easy', 2 => 'Light', 3 => 'Moderate', 4 => 'Demanding', 5 => 'Challenging'],
        'ro' => [1 => 'Ușor', 2 => 'Lejer', 3 => 'Moderat', 4 => 'Solicitant', 5 => 'Dificil'],
    ];

    /** "3 – Moderate" / "3 – Moderat": the value made for a difficulty level. */
    public static function difficultyLabel(int $level, string $lang): string
    {
        $words = self::DIFFICULTY_WORDS[$lang === 'ro' ? 'ro' : 'en'];

        return isset($words[$level]) ? $level . ' – ' . $words[$level] : (string) $level;
    }

    /**
     * Each level's words in every language ("Moderate", "Moderat"): a list
     * value named so stands for the level.
     *
     * @return array<int, list<string>>
     */
    private static function difficultyWords(): array
    {
        $words = [];
        foreach (self::DIFFICULTY_WORDS as $byLevel) {
            foreach ($byLevel as $level => $word) {
                $words[$level][] = $word;
            }
        }

        return $words;
    }

    /** "20 people" / "20 persoane": the value made for a group size. */
    public static function groupLabel(int $people, string $lang): string
    {
        if ($lang === 'ro') {
            return $people . ($people === 1 ? ' persoană' : ' persoane');
        }

        return $people . ($people === 1 ? ' person' : ' people');
    }

    /** "4 stars" / "4 stele": the value made for the hotels' stars. */
    public static function starsLabel(int $stars, string $lang): string
    {
        if ($lang === 'ro') {
            return $stars . ($stars === 1 ? ' stea' : ' stele');
        }

        return $stars . ($stars === 1 ? ' star' : ' stars');
    }
}
