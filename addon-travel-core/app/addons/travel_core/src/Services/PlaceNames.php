<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\LatinScript;

/**
 * One name per place for the hotel details City and Region (Feature Mappings
 * › Hotels) and the departure cities of circuits and packages. Suppliers
 * write the same resort in many ways: Novoton sends "GOLDEN SANDS" and, in
 * its Bulgarian list, "ЗЛАТНИ ПЯСЪЦИ"; Sphinx and Eurosite send "Nisipurile
 * de Aur". identify() gives every one of them the same code, so they share
 * one value, and the names a new value is made with.
 *
 * Capitals, diacritics, punctuation and the alphabet never make a second
 * place. A different name does, unless PLACES knows the pair: it holds the
 * ones found by comparing the three suppliers' own lists. The admin joins
 * any other pair on Feature Mappings, by giving both the same CS-Cart value.
 */
final class PlaceNames
{
    /** The hotel details that are places. */
    public const array FEATURE_TYPES = ['region', 'city'];

    /**
     * The name, the Romanian name, and the suppliers' other spellings, for
     * the places they do not write alike. The Romanian name is the one used
     * in Romania ("Nisipurile de Aur"), or the international one where there
     * is none ("Sunny Beach"). A spelling in Cyrillic is listed as toLatin()
     * writes it out.
     */
    private const array PLACES = [
        // Bulgaria: resorts
        ['Golden Sands', 'Nisipurile de Aur', ['Zlatni pyasatsi']],
        ['Sunny Beach', 'Sunny Beach', ['Slanchev bryag']],
        ['Nessebar', 'Nessebar', ['Nesebar']],
        ['Sveti Vlas', 'Sveti Vlas', ['St. Vlas']],
        ['St. Constantine and Elena', 'Sf. Constantin și Elena', ['St.Constantine & Elena', 'Sv.sv.Konstantin i Elena']],
        ['Sozopol', 'Sozopol', ['Sosopol']],
        ['Lozenets', 'Lozenets', ['Lozenetz']],
        ['Duni', 'Duni', ['Dyuni']],
        ['Rusalka', 'Rusalka', ['Russalka', 'Roussalka']],
        ['Shkorpilovtsi', 'Shkorpilovtsi', ['Shkorpilovci']],
        // Bulgaria: towns, which are regions too
        ['Burgas', 'Burgas', ['Bourgas']],
        ['Ruse', 'Ruse', ['Rousse']],
        ['Veliko Tarnovo', 'Veliko Tarnovo', ['Veliko Turnovo']],
        // Abroad: the names Novoton sends in Bulgarian, which are not the local ones
        ['Antalya', 'Antalya', ['Antalia']],
        ['Alanya', 'Alanya', ['Alania']],
        ['Kusadasi', 'Kusadasi', ['Kushadasa']],
        ['Cesme', 'Cesme', ['Cheshme']],
        ['Fethiye', 'Fethiye', ['Fetie']],
        ['Ayvalik', 'Ayvalik', ['Ayvalak']],
        ['Hurghada', 'Hurghada', ['Hurgada']],
        ['Sharm el-Sheikh', 'Sharm el-Sheikh', ['Sharm el sheyh']],
        ['Djerba', 'Djerba', ['Dzherba']],
        // Where trips leave from: Eurosite sends "Bucharest", Sphinx "Bucuresti"
        ['Bucharest', 'București', []],
        ['Budapest', 'Budapesta', []],
        ['Cluj-Napoca', 'Cluj-Napoca', []],
    ];

    /**
     * Romania's and Moldova's towns and resorts that the suppliers send
     * without their own letters ("Timisoara", "Targu-Mures"): the name is
     * the same in every language. A name that has none of ă, â, î, ș, ț
     * needs no line here.
     *
     * @var list<string>
     */
    private const array ROMANIA = [
        'Bacău', 'Băile Felix', 'Băile Govora', 'Băile Herculane', 'Băile Olănești', 'Băile Tușnad', 'Balș',
        'Bălți', 'Bârlad', 'Bistrița', 'Borșa', 'Botoșani', 'Brăila', 'Brașov', 'Buhuși', 'Bumbești-Jiu',
        'Bușteni', 'Buzău', 'Căciulata', 'Călărași', 'Călimănești', 'Câmpina', 'Câmpulung Moldovenesc',
        'Caransebeș', 'Cârțișoara', 'Cernavodă', 'Chișinău', 'Comănești', 'Constanța', 'Costinești', 'Crișan',
        'Delta Dunării', 'Făgăraș', 'Fălticeni', 'Fetești', 'Filiași', 'Focșani', 'Galați', 'Hațeg', 'Iași', 'Lepșa',
        'Luduș', 'Mediaș', 'Moinești', 'Năvodari', 'Negrești-Oaș', 'Ocna Mureș', 'Onești', 'Oțelu Roșu',
        'Păltiniș', 'Pârâul Rece', 'Petroșani', 'Piatra Neamț', 'Pitești', 'Ploiești', 'Poiana Brașov',
        'Poiana Mărului', 'Râmnicu Sărat', 'Râmnicu Vâlcea', 'Rânca', 'Râșnov', 'Reșița', 'Săcele', 'Sebeș',
        'Șelimbăr', 'Sfântu Gheorghe', 'Sighetu Marmației', 'Sighișoara', 'Slănic Moldova', 'Slănic Prahova',
        'Târgoviște', 'Târgu Jiu', 'Târgu Mureș', 'Târgu Neamț', 'Târgu Ocna', 'Timișoara', 'Vărbila', 'Zărnești',
    ];

    /** Words that stay small inside a name: "Palma de Mallorca", "Băile Herculane și Orșova". */
    private const array SMALL_WORDS = ['de', 'del', 'din', 'cu', 'pe', 'sub', 'si', 'și', 'of', 'and'];

    /** The length of ?:travel_feature_map.canonical_code. */
    private const int CODE_LENGTH = 100;

    /** @var array<string, array{code: string, en: string, ro: string}>|null the code of a spelling => the place */
    private static ?array $known = null;

    /**
     * The place a supplier's name means; null for an empty name.
     *
     * @param string $name as the supplier sends it
     *
     * @return array{code: string, en: string, ro: string}|null its code (the mapping's canonical code), the name, and the Romanian name
     */
    public static function identify(string $name): ?array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', self::latin($name)));
        $code = self::code($name);
        if ($name === '' || ($code === '' && preg_match('/[\p{L}\p{N}]/u', $name) !== 1)) {
            return null;
        }
        if ($code === '') {
            // Letters nothing here can write out (no intl extension)
            return ['code' => 'place_' . substr(md5(mb_strtolower($name, 'UTF-8')), 0, 12), 'en' => $name, 'ro' => $name];
        }

        $known = self::known()[$code] ?? null;
        if ($known !== null) {
            return $known;
        }
        $name = self::cased($name);

        return ['code' => $code, 'en' => $name, 'ro' => $name];
    }

    /**
     * A name written in capitals only, or in small letters only, as a name:
     * "GOLDEN SANDS" is "Golden Sands". One with both is someone's own
     * spelling ("Mamaia Nord", "Sharm el-Sheikh") and stays.
     */
    public static function cased(string $name): string
    {
        $small = mb_strtolower($name, 'UTF-8');
        if ($name !== $small && $name !== mb_strtoupper($name, 'UTF-8')) {
            return $name;
        }

        return (string) preg_replace_callback(
            '/(?<![\p{L}\p{M}\p{N}\'’])\p{L}[\p{L}\p{M}]*/u',
            static fn (array $word): string => $word[0][1] > 0 && in_array($word[0][0], self::SMALL_WORDS, true)
                ? $word[0][0]
                : mb_strtoupper(mb_substr($word[0][0], 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($word[0][0], 1, null, 'UTF-8'),
            $small,
            -1,
            $count,
            PREG_OFFSET_CAPTURE,
        );
    }

    /**
     * In Latin letters. A Bulgarian word's last "ия" is "ia" ("София" is
     * Sofia, "Камчия" Kamchia): the official rule for the end of a name.
     */
    private static function latin(string $name): string
    {
        return LatinScript::toLatin(strtr(
            (string) preg_replace(['/(?<=\p{Cyrillic})ия(?!\p{L})/u', '/(?<=\p{Cyrillic})ИЯ(?!\p{L})/u'], ['иа', 'ИА'], $name),
            ['`' => "'", '´' => "'"],
        ));
    }

    /** "St.Constantine & Elena" => "st_constantine_elena": small letters, no diacritics, everything else one "_". */
    public static function code(string $name): string
    {
        $plain = class_exists(\Transliterator::class) ? \Transliterator::create('Latin-ASCII')?->transliterate($name) : null;
        if (!is_string($plain)) {
            $plain = strtr(mb_strtolower($name, 'UTF-8'), [
                'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
                'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ü' => 'u', 'ä' => 'a', 'ß' => 'ss',
                'á' => 'a', 'é' => 'e', 'è' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
            ]);
        }

        return trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($plain)), '_'), 0, self::CODE_LENGTH), '_');
    }

    /** @return array<string, array{code: string, en: string, ro: string}> */
    private static function known(): array
    {
        if (self::$known === null) {
            self::$known = [];
            foreach (self::PLACES as [$en, $ro, $others]) {
                foreach ([$en, $ro, ...$others] as $spelling) {
                    self::$known[self::code($spelling)] = ['code' => self::code($en), 'en' => $en, 'ro' => $ro];
                }
            }
            foreach (self::ROMANIA as $name) {
                $code = self::code($name);
                self::$known[$code] = ['code' => $code, 'en' => $name, 'ro' => $name];
            }
        }

        return self::$known;
    }
}
