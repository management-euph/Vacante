<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * Places as a page's text names them, in its language: "București" and
 * "Roma" on a Romanian page, "Bucharest" and "Rome" on an English one,
 * whatever the supplier sends ("Bucuresti", "Rome", "Nuernberg").
 *
 * For text only (the SEO templates, a circuit's page): the cities abroad
 * below are known by name alone, and there is a Naples in Florida too, so
 * they are not in PlaceNames, which names the hotels' City and Region.
 */
final class PlaceTexts
{
    /** The cities and regions trips go to whose Romanian name differs: name => [Romanian, the name when it is not the key]. */
    private const array ABROAD = [
        'Athens' => ['Atena'],
        'Balchik' => ['Balcic'],
        'Belgrade' => ['Belgrad'],
        'Bethlehem' => ['Betleem'],
        'Brussels' => ['Bruxelles'],
        'Cologne' => ['Köln'],
        'Copenhagen' => ['Copenhaga'],
        'Crete' => ['Creta'],
        'Florence' => ['Florența'],
        'Genoa' => ['Genova'],
        'Jerusalem' => ['Ierusalim'],
        'Krakow' => ['Cracovia'],
        'Lisbon' => ['Lisabona'],
        'London' => ['Londra'],
        'Marrakesh' => ['Marrakech'],
        'Milan' => ['Milano'],
        'Moscow' => ['Moscova'],
        'Munich' => ['München'],
        'Naples' => ['Napoli'],
        'Nice' => ['Nisa'],
        'Nuernberg' => ['Nürnberg', 'Nuremberg'],
        'Nur-Sultan' => ['Astana', 'Astana'],
        'Prague' => ['Praga'],
        'Rodos' => ['Rodos', 'Rhodes'],
        'Rome' => ['Roma'],
        'Seoul' => ['Seul'],
        'Seville' => ['Sevilla'],
        'Sicily' => ['Sicilia'],
        'Tashkent' => ['Tașkent'],
        'Thessaloniki' => ['Salonic'],
        'Turin' => ['Torino'],
        'Tuscany' => ['Toscana'],
        'Venice' => ['Veneția'],
        'Vienna' => ['Viena'],
        'Warsaw' => ['Varșovia'],
    ];

    /**
     * The places in a page's language, in their order, each once.
     *
     * @param list<string> $names as the supplier sends them: cities, regions, countries
     *
     * @return list<string>
     */
    public static function inLanguage(array $names, string $lang): array
    {
        $texts = [];
        foreach ($names as $name) {
            $text = self::one($name, $lang);
            if ($text !== '' && !in_array($text, $texts, true)) {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /** One place in a page's language; '' for an empty name. An airport's code ("OTP") stays. */
    public static function one(string $name, string $lang): string
    {
        $name = trim($name);
        if (preg_match('/^[A-Z]{3}$/', $name) === 1) {
            return $name;
        }
        $romanian = strtolower(substr($lang, 0, 2)) === 'ro';
        $abroad = self::ABROAD[$name] ?? null;
        if ($abroad !== null) {
            return $romanian ? $abroad[0] : $abroad[1] ?? $name;
        }

        return WorldCountries::identify($name)[$romanian ? 'ro' : 'en'] ?? $name;
    }
}
