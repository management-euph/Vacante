<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Install;

/**
 * Removes what City and Region no longer use from the feature mappings of a
 * store that had them the old way:
 *  - the values of the hotel detail Location ('resort'), which held the city
 *    a second time;
 *  - the regions known by the supplier's number (Sphinx's whitelisted ones,
 *    "region_4102", and the ones a sync met, "4102"). A region is known by
 *    its name now (PlaceNames), so it is one value for every supplier.
 *
 * Only Travel Core's mapping rows go. CS-Cart's features, their values and
 * the products keep theirs. Runs at install and with init.php's values heal,
 * before StandardValues; once done it finds nothing.
 */
final class PlaceValuesCleanup
{
    /** The mapping rows that go (alias m). */
    private const string ROWS = "m.feature_type = 'resort' OR (m.feature_type = 'region'"
        . " AND (m.canonical_code REGEXP '^[0-9]+$' OR m.canonical_code REGEXP '^region_[0-9]+$'))";

    public static function run(): void
    {
        db_query('DELETE a FROM ?:travel_api_alias a JOIN ?:travel_feature_map m ON m.map_id = a.map_id WHERE ?p', self::ROWS);
        db_query('DELETE m FROM ?:travel_feature_map m WHERE ?p', self::ROWS);
        db_query("DELETE FROM ?:travel_unmapped_values WHERE feature_type = 'resort' OR (feature_type = 'region' AND api_value REGEXP '^[0-9]+$')");
    }
}
