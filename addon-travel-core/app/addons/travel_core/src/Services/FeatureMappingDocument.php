<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The stored shape of a Feature Mappings tab that writes facts to CS-Cart
 * features (Circuits: CircuitFeatureConfig; Packages: PackageFeatureConfig):
 * one feature per fact, and for the facts with a closed list (transport,
 * month) the feature value each one is linked to. One JSON document in
 * storage_data per tab: no table, nothing to migrate. A document saved while
 * the page still chose a feature group carries a 'group_id': it is ignored,
 * and the next save writes the document without it.
 *
 * @phpstan-type Mapping array{features: array<string, int>, values: array{transport: array<string, int>, month: array<int, int>}}
 */
final class FeatureMappingDocument
{
    /**
     * The document saved under $key, decoded; [] when there is none.
     *
     * @return array<array-key, mixed>
     */
    public static function read(string $key): array
    {
        $raw = function_exists('fn_get_storage_data') ? fn_get_storage_data($key) : '';
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Any input brought to the stored shape: unknown keys dropped, ids as
     * non-negative integers, months 1–12, the known transports only.
     *
     * @param array<array-key, mixed> $raw what the page posted (or a decoded document)
     * @param list<string> $fields the facts the tab maps
     * @param list<string> $transports the transport codes it links
     *
     * @return Mapping
     */
    public static function normalize(array $raw, array $fields, array $transports): array
    {
        $rawFeatures = is_array($raw['features'] ?? null) ? $raw['features'] : [];
        $features = [];
        foreach ($fields as $field) {
            $features[$field] = max(0, TypeCoerce::toInt($rawFeatures[$field] ?? 0));
        }

        $rawValues = is_array($raw['values'] ?? null) ? $raw['values'] : [];
        $rawTransport = is_array($rawValues['transport'] ?? null) ? $rawValues['transport'] : [];
        $transport = [];
        foreach ($transports as $code) {
            $transport[$code] = max(0, TypeCoerce::toInt($rawTransport[$code] ?? 0));
        }
        $rawMonth = is_array($rawValues['month'] ?? null) ? $rawValues['month'] : [];
        $month = [];
        for ($m = 1; $m <= 12; $m++) {
            $month[$m] = max(0, TypeCoerce::toInt($rawMonth[$m] ?? $rawMonth[(string) $m] ?? 0));
        }

        return [
            'features' => $features,
            'values' => ['transport' => $transport, 'month' => $month],
        ];
    }

    /**
     * Whether anything is mapped at all (no feature chosen: nothing is
     * written, and the facts need not be gathered).
     *
     * @param array{features: array<string, int>} $config
     */
    public static function isEmpty(array $config): bool
    {
        return array_filter($config['features']) === [];
    }
}
