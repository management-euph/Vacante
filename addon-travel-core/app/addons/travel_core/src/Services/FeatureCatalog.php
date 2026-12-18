<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The CS-Cart features the Feature Mappings tabs offer: the feature groups,
 * every feature with the group it sits in, and the values of one feature.
 * Shared by the Hotels card and the Circuits tab; FeatureGroupChoice orders
 * the features by the tab's group.
 *
 * A feature is named as Products › Features names it: by its Name, which
 * only the admin panel shows (CS-Cart 4.13+, internal_name), else by its
 * storefront name. Several features may share a storefront name (a store
 * may give every hotel feature the storefront name "Hotel"), so the
 * storefront name alone cannot tell them apart.
 */
final class FeatureCatalog
{
    /** Whether the store's feature descriptions have the admin Name (internal_name); null: not looked yet. */
    private static ?bool $hasInternalName = null;

    /**
     * The feature styles the pages name (CS-Cart's feature_type). A circuit
     * detail is written only to S, N, E, M (a list of values) and O, T (a
     * number or a text); C (one yes/no checkbox) and D (a date) cannot hold
     * these values, but are still listed — a feature that vanished from the
     * dropdown looked like a bug — and marked as unsupported.
     */
    private const array KNOWN_TYPES = ['S', 'N', 'E', 'M', 'O', 'T', 'C', 'D'];

    /**
     * @return array<int, string> group feature_id => name, by name
     */
    public static function groups(string $lang): array
    {
        $names = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT f.feature_id, ' . self::nameSql('d') . ' AS feature_name FROM ?:product_features f'
            . ' LEFT JOIN ?:product_features_descriptions d ON d.feature_id = f.feature_id AND d.lang_code = ?s'
            . ' WHERE f.feature_type = ?s ORDER BY feature_name, f.feature_id',
            $lang,
            'G',
        )) as $row) {
            $names[TypeCoerce::toInt($row['feature_id'] ?? 0)] = TypeCoerce::toString($row['feature_name'] ?? '');
        }

        return $names;
    }

    /**
     * Every feature (the groups themselves apart), by name. Each carries
     * 'style', a key of the Feature style labels: its type, or 'other' for a
     * style the pages do not name; and the group it sits in: 'group_id' (0
     * when it is in none) and 'group', that group's name ('' when in none),
     * which tells apart features of the same name in different groups.
     *
     * @return array<int, array{name: string, type: string, style: string, group_id: int, group: string}>
     */
    public static function features(string $lang): array
    {
        $rows = TypeCoerce::toRowList(db_get_array(
            'SELECT f.feature_id, f.feature_type, ' . self::nameSql('d') . ' AS feature_name,'
            . ' gf.feature_id AS group_id, ' . self::nameSql('g') . ' AS group_name'
            . ' FROM ?:product_features f'
            . ' LEFT JOIN ?:product_features_descriptions d ON d.feature_id = f.feature_id AND d.lang_code = ?s'
            . ' LEFT JOIN ?:product_features gf ON gf.feature_id = f.parent_id AND f.parent_id > 0 AND gf.feature_type = ?s'
            . ' LEFT JOIN ?:product_features_descriptions g ON g.feature_id = gf.feature_id AND g.lang_code = ?s'
            . ' WHERE f.feature_type <> ?s ORDER BY feature_name, group_name, f.feature_id',
            $lang,
            'G',
            $lang,
            'G',
        ));
        $features = [];
        foreach ($rows as $row) {
            $type = TypeCoerce::toString($row['feature_type'] ?? '');
            $features[TypeCoerce::toInt($row['feature_id'] ?? 0)] = [
                'name' => TypeCoerce::toString($row['feature_name'] ?? ''),
                'type' => $type,
                'style' => in_array($type, self::KNOWN_TYPES, true) ? $type : 'other',
                'group_id' => max(0, TypeCoerce::toInt($row['group_id'] ?? 0)),
                'group' => TypeCoerce::toString($row['group_name'] ?? ''),
            ];
        }

        return $features;
    }

    /**
     * SQL for the name of the feature whose ?:product_features_descriptions
     * row is $alias: its admin Name when it has one, else its storefront
     * name. Stores whose CS-Cart predates the admin Name get the storefront
     * name.
     */
    public static function nameSql(string $alias): string
    {
        self::$hasInternalName ??= TypeCoerce::toString(
            db_get_field("SHOW COLUMNS FROM ?:product_features_descriptions LIKE 'internal_name'"),
        ) !== '';

        return self::$hasInternalName
            ? "COALESCE(NULLIF({$alias}.internal_name, ''), {$alias}.description)"
            : "{$alias}.description";
    }

    /** Forgets what nameSql() learnt of the table (tests). */
    public static function clearCache(): void
    {
        self::$hasInternalName = null;
    }

    /**
     * @return array<int, string> variant_id => name, of one feature
     */
    public static function variants(int $featureId, string $lang): array
    {
        if ($featureId <= 0) {
            return [];
        }
        $variants = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT v.variant_id, d.variant FROM ?:product_feature_variants v'
            . ' LEFT JOIN ?:product_feature_variant_descriptions d ON d.variant_id = v.variant_id AND d.lang_code = ?s'
            . ' WHERE v.feature_id = ?i ORDER BY v.position, d.variant',
            $lang,
            $featureId,
        )) as $row) {
            $variants[TypeCoerce::toInt($row['variant_id'] ?? 0)] = TypeCoerce::toString($row['variant'] ?? '');
        }

        return $variants;
    }
}
