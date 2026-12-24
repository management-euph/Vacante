<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageFeatureFacts;

/**
 * Writes a hotel's package facts to its product's CS-Cart features, as the
 * admin mapped them (Feature Mappings › Packages, PackageFeatureConfig), in
 * each feature's own style (FeatureValueWriter, as for circuits):
 *
 *  - transport, month: the value the admin chose for each, else the
 *    feature's value of that name, created when missing (TripValueNames);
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
 * Hotels), or a single value of one, is never written: the two would
 * overwrite each other. A value chosen while the fact had another feature
 * is not written either.
 *
 * @phpstan-import-type Mapping from FeatureMappingDocument
 */
final class PackageFeatureAssigner
{
    public const string REPORT_WRITTEN = 'written';

    /** The hotel has no such value (no departure ahead, no flight…): its feature was cleared. Not a problem. */
    public const string REPORT_CLEARED = 'cleared';

    public const string REPORT_STYLE = 'feature style cannot hold this detail';
    public const string REPORT_HOTEL_DETAIL = 'the feature holds a hotel detail (Feature Mappings › Hotels)';

    private readonly FeatureValueWriter $writer;

    /** @var array<string, string> field => what became of it, for the last assign() (REPORT_* values) */
    private array $report = [];

    /** @var array<int, true>|null the features that hold hotel details or single hotel values, never written here */
    private ?array $hotelFeatures;

    /**
     * @param Mapping|null $config the mapping; null reads the saved one
     * @param FeatureValueWriter|null $writer one per run: it remembers the features' values
     * @param list<int>|null $hotelFeatureIds the features written for the hotels (FeatureUses::hotelFeatureIds()); null reads them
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
            $result = $this->problem($field, $featureId);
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
            if ($featureId > 0 && $this->problem($field, $featureId) === '') {
                $featureIds[] = $featureId;
            }
        }

        return $this->writer->clearProducts($productIds, $featureIds);
    }

    /**
     * The style a fact's feature needs, a key of FeatureValueWriter::STYLES.
     * The Packages tab flags a feature of another style; nothing is written
     * until it fits.
     */
    public static function need(string $field): string
    {
        return match ($field) {
            'available' => 'checkbox',
            'nights' => 'number',
            default => 'list',
        };
    }

    /** @return Mapping */
    private function config(): array
    {
        return $this->config ??= PackageFeatureConfig::load();
    }

    /**
     * Why a mapped fact is never written ('' when it can be): its feature
     * holds a hotel detail, or has a style that cannot hold the fact.
     */
    private function problem(string $field, int $featureId): string
    {
        $this->hotelFeatures ??= array_fill_keys(FeatureUses::hotelFeatureIds(), true);
        if (isset($this->hotelFeatures[$featureId])) {
            return self::REPORT_HOTEL_DETAIL;
        }
        if (!in_array($this->writer->type($featureId), FeatureValueWriter::STYLES[self::need($field)], true)) {
            return self::REPORT_STYLE;
        }

        return '';
    }

    /**
     * @param array{transport: array<string, int>, month: array<int, int>} $links
     *
     * @return string REPORT_WRITTEN, REPORT_CLEARED or REPORT_STYLE
     */
    private function write(int $productId, string $field, int $featureId, PackageFeatureFacts $facts, array $links): string
    {
        return match ($field) {
            'transport' => $this->known($productId, $featureId, $facts->transports, TripValueNames::TRANSPORTS, $links['transport']),
            'month' => $this->known($productId, $featureId, $facts->months, TripValueNames::MONTHS, $links['month']),
            'departure_city' => $this->places($productId, $featureId, $facts->departureCities, PlaceNames::identify(...)),
            'departure_airport' => $this->places($productId, $featureId, $facts->departureAirports, AirportNames::identify(...)),
            'arrival_airport' => $this->places($productId, $featureId, $facts->arrivalAirports, AirportNames::identify(...)),
            'nights' => $this->numbers($productId, $featureId, $facts->nights),
            default => $this->checked($productId, $featureId, $facts->available),
        };
    }

    /**
     * A closed list: the values that stand for the hotel's facts.
     *
     * @param list<int|string> $keys
     * @param array<int|string, list<string>> $names
     * @param array<int|string, int> $links
     */
    private function known(int $productId, int $featureId, array $keys, array $names, array $links): string
    {
        if ($keys === []) {
            $this->writer->clear($productId, $featureId);

            return self::REPORT_CLEARED;
        }

        return $this->writer->setVariants($productId, $featureId, $this->writer->knownVariants($featureId, $keys, $names, $links)) > 0
            ? self::REPORT_WRITTEN
            : self::REPORT_STYLE;
    }

    /**
     * An open list of places: one value each, a missing one created.
     *
     * @param list<string> $names
     * @param \Closure(string): (array{code: string, en: string, ro: string}|null) $identify the place a name means
     */
    private function places(int $productId, int $featureId, array $names, \Closure $identify): string
    {
        if ($names === []) {
            $this->writer->clear($productId, $featureId);

            return self::REPORT_CLEARED;
        }

        return $this->writer->setVariants($productId, $featureId, $this->writer->placeVariants($featureId, $names, $identify)) > 0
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
