<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageFeatureFacts;

/**
 * Writes a hotel's package facts to its product's CS-Cart features, as the
 * admin mapped them (Feature Mappings › Packages, PackageFeatureConfig), in
 * each feature's own style (FeatureValueWriter, as for circuits):
 *
 *  - transport, month: the values the admin linked; an unlinked one is left
 *    out;
 *  - departure city, departure and arrival airports: open lists, a missing
 *    value created;
 *  - nights: a Number feature gets the shortest stay, a Text feature the
 *    stays' words, a list each stay ("7 nights"), made when missing;
 *  - package available: a single checkbox (yes/no), ticked.
 *
 * The routes are the whole truth about a hotel's packages, so a fact the
 * hotel lacks clears its feature: a hotel with no departure ahead has every
 * mapped package feature cleared, one reached by coach only has no airport.
 * A feature that holds one of the hotel's own details (Feature Mappings ›
 * Hotels) is never written: the two would overwrite each other.
 *
 * @phpstan-import-type Mapping from FeatureMappingDocument
 */
final class PackageFeatureAssigner
{
    public const string REPORT_WRITTEN = 'written';

    /** The hotel has no such value (no departure ahead, no flight…): its feature was cleared. Not a problem. */
    public const string REPORT_CLEARED = 'cleared';

    public const string REPORT_NOT_LINKED = 'value not linked';
    public const string REPORT_STYLE = 'feature style cannot hold values';
    public const string REPORT_HOTEL_DETAIL = 'the feature holds a hotel detail (Feature Mappings › Hotels)';

    private readonly FeatureValueWriter $writer;

    /** @var array<string, string> field => what became of it, for the last assign() (REPORT_* values) */
    private array $report = [];

    /** @var array<int, true>|null the features of the hotel details, never written here */
    private ?array $hotelFeatures;

    /**
     * @param Mapping|null $config the mapping; null reads the saved one
     * @param FeatureValueWriter|null $writer one per run: it remembers the features' values
     * @param list<int>|null $hotelFeatureIds the features of the hotel details (HotelFeatureSettings::features()); null reads them
     */
    public function __construct(private ?array $config = null, ?FeatureValueWriter $writer = null, ?array $hotelFeatureIds = null)
    {
        $this->writer = $writer ?? new FeatureValueWriter();
        $this->hotelFeatures = $hotelFeatureIds === null ? null : array_fill_keys($hotelFeatureIds, true);
    }

    /** Whether no package fact is mapped (nothing to write, no route to read). */
    public function nothingMapped(): bool
    {
        return PackageFeatureConfig::isEmpty($this->config());
    }

    /**
     * What became of each MAPPED fact in the last assign(): REPORT_WRITTEN,
     * REPORT_CLEARED, or why nothing was written. A fact with no feature
     * chosen is not listed.
     *
     * @return array<string, string> field => REPORT_*
     */
    public function report(): array
    {
        return $this->report;
    }

    /**
     * Writes one hotel product's package features.
     *
     * @return int how many features were written (the cleared ones not counted)
     */
    public function assign(int $productId, PackageFeatureFacts $facts): int
    {
        $this->report = [];
        if ($productId <= 0) {
            return 0;
        }
        $config = $this->config();
        $written = 0;
        foreach ($config['features'] as $field => $featureId) {
            if ($featureId <= 0) {
                continue;
            }
            $result = $this->problem($field, $featureId, $config);
            if ($result === '') {
                $result = $this->write($productId, $field, $featureId, $facts, $config['values']);
            }
            $this->report[$field] = $result;
            $written += $result === self::REPORT_WRITTEN ? 1 : 0;
        }

        return $written;
    }

    /**
     * Hotels with no departure ahead: every mapped package feature that can
     * be written is cleared, many products at once.
     *
     * @param list<int> $productIds
     *
     * @return int how many of them held one
     */
    public function clear(array $productIds): int
    {
        $config = $this->config();
        $featureIds = [];
        foreach ($config['features'] as $field => $featureId) {
            if ($featureId > 0 && $this->problem($field, $featureId, $config) === '') {
                $featureIds[] = $featureId;
            }
        }

        return $this->writer->clearProducts($productIds, $featureIds);
    }

    /**
     * The style a fact's feature needs: '' when a feature of $type can hold
     * it, else what to choose instead: 'checkbox' (a single checkbox),
     * 'number' (a number, a text or a list) or 'list' (a list of values).
     * The Packages tab flags it; nothing is written until it fits.
     *
     * @param string $type the feature's feature_type ('' when it no longer exists)
     */
    public static function styleNeeded(string $field, string $type): string
    {
        return match ($field) {
            'available' => $type === FeatureValueWriter::CHECKBOX ? '' : 'checkbox',
            'nights' => in_array($type, FeatureValueWriter::NUMBER_TYPES, true) ? '' : 'number',
            default => in_array($type, FeatureValueWriter::VARIANT_TYPES, true) ? '' : 'list',
        };
    }

    /** @return Mapping */
    private function config(): array
    {
        return $this->config ??= PackageFeatureConfig::load();
    }

    /**
     * Why a mapped fact is never written ('' when it can be): its feature
     * holds a hotel detail, has a style that cannot hold the fact, or none of
     * its values is linked.
     *
     * @param Mapping $config
     */
    private function problem(string $field, int $featureId, array $config): string
    {
        $this->hotelFeatures ??= array_fill_keys(array_values(array_filter(HotelFeatureSettings::features())), true);
        if (isset($this->hotelFeatures[$featureId])) {
            return self::REPORT_HOTEL_DETAIL;
        }
        if (self::styleNeeded($field, $this->writer->type($featureId)) !== '') {
            return self::REPORT_STYLE;
        }
        if ($field === 'transport' && array_filter($config['values']['transport']) === []) {
            return self::REPORT_NOT_LINKED;
        }
        if ($field === 'month' && array_filter($config['values']['month']) === []) {
            return self::REPORT_NOT_LINKED;
        }

        return '';
    }

    /**
     * @param array{transport: array<string, int>, month: array<int, int>} $links
     *
     * @return string REPORT_WRITTEN, REPORT_CLEARED, REPORT_NOT_LINKED or REPORT_STYLE
     */
    private function write(int $productId, string $field, int $featureId, PackageFeatureFacts $facts, array $links): string
    {
        return match ($field) {
            'transport' => $this->linked($productId, $featureId, FeatureValueWriter::linkedVariants($facts->transports, $links['transport']), $facts->transports === []),
            'month' => $this->linked($productId, $featureId, FeatureValueWriter::linkedVariants($facts->months, $links['month']), $facts->months === []),
            'departure_city' => $this->named($productId, $featureId, $facts->departureCities),
            'departure_airport' => $this->named($productId, $featureId, $facts->departureAirports),
            'arrival_airport' => $this->named($productId, $featureId, $facts->arrivalAirports),
            'nights' => $this->numbers($productId, $featureId, $facts->nights),
            default => $this->checked($productId, $featureId, $facts->available),
        };
    }

    /**
     * A closed list: the linked values of the hotel's facts, or none.
     *
     * @param list<int> $variantIds
     * @param bool $noFact the hotel has none of this fact (cleared, rather than not linked)
     */
    private function linked(int $productId, int $featureId, array $variantIds, bool $noFact): string
    {
        if ($variantIds === []) {
            $this->writer->clear($productId, $featureId);

            return $noFact ? self::REPORT_CLEARED : self::REPORT_NOT_LINKED;
        }
        $this->writer->setVariants($productId, $featureId, $variantIds);

        return self::REPORT_WRITTEN;
    }

    /**
     * An open list: the values named, a missing one created.
     *
     * @param list<string> $names
     */
    private function named(int $productId, int $featureId, array $names): string
    {
        if ($names === []) {
            $this->writer->clear($productId, $featureId);

            return self::REPORT_CLEARED;
        }

        return $this->writer->setVariants($productId, $featureId, $this->writer->variantIds($featureId, $names)) > 0
            ? self::REPORT_WRITTEN
            : self::REPORT_STYLE;
    }

    /**
     * The stays, in the feature's own style.
     *
     * @param list<int> $nights
     */
    private function numbers(int $productId, int $featureId, array $nights): string
    {
        if ($nights === []) {
            $this->writer->clear($productId, $featureId);

            return self::REPORT_CLEARED;
        }

        return $this->writer->setNumbers($productId, $featureId, $nights, FeatureValueWriter::nightsLabel(...)) > 0
            ? self::REPORT_WRITTEN
            : self::REPORT_STYLE;
    }

    /** "Package available": ticked while a departure is ahead. */
    private function checked(int $productId, int $featureId, bool $available): string
    {
        if (!$available) {
            $this->writer->clear($productId, $featureId);

            return self::REPORT_CLEARED;
        }

        return $this->writer->setChecked($productId, $featureId) > 0 ? self::REPORT_WRITTEN : self::REPORT_STYLE;
    }
}
