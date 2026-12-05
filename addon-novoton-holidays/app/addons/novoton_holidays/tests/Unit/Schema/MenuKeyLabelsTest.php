<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * CS-Cart titles an admin page "__(section) :: __(item) - Administration
 * panel" from the menu KEYS of schemas/menu/menu.post.php, not from their
 * 'title' entries. A key without a language variable of its own rendered raw:
 * "_novoton_holidays :: _novoton_destinations". Every key this add-on adds to
 * the menu needs a label, in lang_keys.php (reaches installed stores) or
 * addon.xml, and in both .po packs (fresh installs).
 */
final class MenuKeyLabelsTest extends TestCase
{
    private const ADDON = 'novoton_holidays';

    public function testEveryMenuKeyHasALabelInEveryDeliveryPath(): void
    {
        $addonRoot = dirname(__DIR__, 3);
        $repoAddonRoot = dirname(__DIR__, 6);

        $keys = self::menuKeys((string) file_get_contents($addonRoot . '/schemas/menu/menu.post.php'));
        self::assertNotSame([], $keys, 'menu.post.php must add at least one key');

        /** @var array<string, array<string, string>> $langKeys */
        $langKeys = require $addonRoot . '/lang_keys.php';
        $xmlKeys = [];
        $xml = simplexml_load_file($addonRoot . '/addon.xml');
        self::assertNotFalse($xml);
        foreach ($xml->language_variables->item ?? [] as $item) {
            if ((string) $item !== '') {
                $xmlKeys[(string) $item['id']][(string) $item['lang']] = true;
            }
        }

        $missing = [];
        foreach ($keys as $key) {
            foreach (['en', 'ro'] as $lang) {
                if (($langKeys[$key][$lang] ?? '') === '' && !isset($xmlKeys[$key][$lang])) {
                    $missing[] = "{$key} [{$lang}]: not in lang_keys.php or addon.xml";
                }
                $po = (string) file_get_contents($repoAddonRoot . '/var/langs/' . $lang . '/addons/' . self::ADDON . '.po');
                if (!isset($xmlKeys[$key][$lang]) && !str_contains($po, 'msgctxt "Languages::' . $key . '"' . "\n")) {
                    $missing[] = "{$key} [{$lang}]: not in the .po";
                }
            }
        }

        self::assertSame([], $missing, "admin menu keys without a label:\n" . implode("\n", $missing));
    }

    /**
     * The sections this add-on defines and the items it adds (to its own
     * sections or to a core one such as Orders).
     *
     * @return list<string>
     */
    private static function menuKeys(string $src): array
    {
        preg_match_all('/\$schema\[\'central\'\]\[\'([a-z0-9_]+)\'\] = \[/', $src, $sections);
        preg_match_all('/\[\'items\'\]\[\'([a-z0-9_]+)\'\] = \[/', $src, $added);
        preg_match_all('/\'([a-z0-9_]+)\' => \[\s*\'attrs\'/', $src, $items);

        return array_values(array_unique(array_merge($sections[1], $added[1], $items[1])));
    }
}
