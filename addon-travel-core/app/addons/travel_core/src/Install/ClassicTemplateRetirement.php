<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Install;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The classic hotel page, "Travel Core Template"
 * (blocks/product_templates/travelcore_template.tpl), is gone: hotel pages
 * use Travel Core · Design A only (travelcore_design_a.tpl, in the same
 * folder). Wherever a store chose the classic one (a product, a category,
 * or Settings → Appearance → "Product detailed page view", per storefront
 * too) it moves to Design A, in the format CS-Cart stored it in: a bare
 * name, a file name or a path, only the name changes. A value naming any
 * other template is left as it is.
 *
 * Runs from init.php in every area, before the storefront picks a page's
 * template (a hotel page must not wait for an admin visit), once per
 * VERSION (the self-heal stamp). init.php also moves the setting the
 * request underway read before the move ({@see retire()}).
 */
final class ClassicTemplateRetirement
{
    public const string OLD = 'travelcore_template';

    public const string NEW = 'travelcore_design_a';

    /** The self-heal stamp: change it to run the move again on every store. */
    public const string VERSION = '1';

    /** Settings → Appearance → "Product detailed page view". */
    public const string SETTING = 'default_product_details_view';

    /** @param string $tablePrefix the store's table prefix (config.table_prefix) */
    public static function run(string $tablePrefix): void
    {
        $like = '%' . addcslashes(self::OLD, '_%\\') . '%';

        db_query(
            'UPDATE ?:products SET details_layout = REPLACE(details_layout, ?s, ?s) WHERE details_layout LIKE ?s',
            self::OLD,
            self::NEW,
            $like,
        );
        db_query(
            'UPDATE ?:categories SET product_details_view = REPLACE(product_details_view, ?s, ?s) WHERE product_details_view LIKE ?s',
            self::OLD,
            self::NEW,
            $like,
        );
        db_query(
            'UPDATE ?:settings_objects SET value = REPLACE(value, ?s, ?s) WHERE name = ?s AND value LIKE ?s',
            self::OLD,
            self::NEW,
            self::SETTING,
            $like,
        );
        if (self::tableExists($tablePrefix . 'settings_vendor_values')) {
            db_query(
                'UPDATE ?:settings_vendor_values SET value = REPLACE(value, ?s, ?s)'
                . ' WHERE value LIKE ?s AND object_id IN (SELECT object_id FROM ?:settings_objects WHERE name = ?s)',
                self::OLD,
                self::NEW,
                $like,
                self::SETTING,
            );
        }
    }

    /** A stored template choice, naming Design A where it named the classic page. */
    public static function retire(string $chosen): string
    {
        return str_replace(self::OLD, self::NEW, $chosen);
    }

    /** Per-storefront values exist in some CS-Cart editions only. */
    private static function tableExists(string $name): bool
    {
        return TypeCoerce::toString(db_get_field('SHOW TABLES LIKE ?s', addcslashes($name, '_%\\'))) !== '';
    }
}
