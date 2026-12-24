<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * One value per airport for the departure and arrival airports of packages
 * (Feature Mappings › Packages): "AYT – Antalya", for a flight to Side as for
 * one to Alanya. The supplier names the resort it sells beside the airport's
 * code, so only the code says which airport it is, and the name comes from
 * here.
 */
final class AirportNames
{
    /**
     * IATA code => the city or island it serves, in English and in Romanian:
     * Romania's and Moldova's airports, and those holidays are flown to from
     * there. An airport that is not listed is written as its code alone.
     */
    private const array AIRPORTS = [
        // Romania and Moldova
        'ARW' => ['Arad', 'Arad'],
        'BAY' => ['Baia Mare', 'Baia Mare'],
        'BBU' => ['Bucharest Băneasa', 'București Băneasa'],
        'BCM' => ['Bacău', 'Bacău'],
        'BUH' => ['Bucharest', 'București'],
        'CLJ' => ['Cluj-Napoca', 'Cluj-Napoca'],
        'CND' => ['Constanța', 'Constanța'],
        'CRA' => ['Craiova', 'Craiova'],
        'GHV' => ['Brașov', 'Brașov'],
        'IAS' => ['Iași', 'Iași'],
        'KIV' => ['Chișinău', 'Chișinău'],
        'OMR' => ['Oradea', 'Oradea'],
        'OTP' => ['Bucharest', 'București'],
        'RMO' => ['Chișinău', 'Chișinău'],
        'SBZ' => ['Sibiu', 'Sibiu'],
        'SCV' => ['Suceava', 'Suceava'],
        'SUJ' => ['Satu Mare', 'Satu Mare'],
        'TGM' => ['Târgu Mureș', 'Târgu Mureș'],
        'TSR' => ['Timișoara', 'Timișoara'],
        // Turkey
        'ADB' => ['Izmir', 'Izmir'],
        'ASR' => ['Kayseri', 'Kayseri'],
        'AYT' => ['Antalya', 'Antalya'],
        'BJV' => ['Bodrum', 'Bodrum'],
        'CII' => ['Aydin', 'Aydin'],
        'DLM' => ['Dalaman', 'Dalaman'],
        'GZP' => ['Gazipasa', 'Gazipasa'],
        'IST' => ['Istanbul', 'Istanbul'],
        'NAV' => ['Nevsehir', 'Nevsehir'],
        'SAW' => ['Istanbul Sabiha Gokcen', 'Istanbul Sabiha Gokcen'],
        // Greece and Cyprus
        'ATH' => ['Athens', 'Atena'],
        'CFU' => ['Corfu', 'Corfu'],
        'CHQ' => ['Chania', 'Chania'],
        'EFL' => ['Kefalonia', 'Kefalonia'],
        'ECN' => ['Ercan', 'Ercan'],
        'GPA' => ['Patras', 'Patras'],
        'HER' => ['Heraklion', 'Heraklion'],
        'JMK' => ['Mykonos', 'Mykonos'],
        'JSH' => ['Sitia', 'Sitia'],
        'JSI' => ['Skiathos', 'Skiathos'],
        'JTR' => ['Santorini', 'Santorini'],
        'KGS' => ['Kos', 'Kos'],
        'KLX' => ['Kalamata', 'Kalamata'],
        'KVA' => ['Kavala', 'Kavala'],
        'LCA' => ['Larnaca', 'Larnaca'],
        'PFO' => ['Paphos', 'Paphos'],
        'PVK' => ['Preveza', 'Preveza'],
        'RHO' => ['Rhodes', 'Rodos'],
        'SKG' => ['Thessaloniki', 'Salonic'],
        'SMI' => ['Samos', 'Samos'],
        'VOL' => ['Volos', 'Volos'],
        'ZTH' => ['Zakynthos', 'Zakynthos'],
        // Bulgaria, Albania, Montenegro and Croatia
        'BOJ' => ['Burgas', 'Burgas'],
        'DBV' => ['Dubrovnik', 'Dubrovnik'],
        'PUY' => ['Pula', 'Pula'],
        'SOF' => ['Sofia', 'Sofia'],
        'SPU' => ['Split', 'Split'],
        'TGD' => ['Podgorica', 'Podgorica'],
        'TIA' => ['Tirana', 'Tirana'],
        'TIV' => ['Tivat', 'Tivat'],
        'VAR' => ['Varna', 'Varna'],
        'ZAD' => ['Zadar', 'Zadar'],
        // Italy and Malta
        'BGY' => ['Milan Bergamo', 'Milano Bergamo'],
        'BLQ' => ['Bologna', 'Bologna'],
        'BRI' => ['Bari', 'Bari'],
        'CAG' => ['Cagliari', 'Cagliari'],
        'CTA' => ['Catania', 'Catania'],
        'FCO' => ['Rome', 'Roma'],
        'MLA' => ['Malta', 'Malta'],
        'MXP' => ['Milan', 'Milano'],
        'NAP' => ['Naples', 'Napoli'],
        'OLB' => ['Olbia', 'Olbia'],
        'PMO' => ['Palermo', 'Palermo'],
        'RMI' => ['Rimini', 'Rimini'],
        'SUF' => ['Lamezia Terme', 'Lamezia Terme'],
        'VCE' => ['Venice', 'Veneția'],
        // Spain and Portugal
        'ACE' => ['Lanzarote', 'Lanzarote'],
        'AGP' => ['Malaga', 'Malaga'],
        'ALC' => ['Alicante', 'Alicante'],
        'BCN' => ['Barcelona', 'Barcelona'],
        'FAO' => ['Faro', 'Faro'],
        'FNC' => ['Madeira', 'Madeira'],
        'FUE' => ['Fuerteventura', 'Fuerteventura'],
        'GRO' => ['Girona', 'Girona'],
        'IBZ' => ['Ibiza', 'Ibiza'],
        'LIS' => ['Lisbon', 'Lisabona'],
        'LPA' => ['Gran Canaria', 'Gran Canaria'],
        'MAD' => ['Madrid', 'Madrid'],
        'MAH' => ['Menorca', 'Menorca'],
        'PMI' => ['Palma de Mallorca', 'Palma de Mallorca'],
        'REU' => ['Reus', 'Reus'],
        'TFN' => ['Tenerife North', 'Tenerife Nord'],
        'TFS' => ['Tenerife South', 'Tenerife Sud'],
        'VLC' => ['Valencia', 'Valencia'],
        // The rest of Europe
        'AMS' => ['Amsterdam', 'Amsterdam'],
        'BUD' => ['Budapest', 'Budapesta'],
        'CDG' => ['Paris', 'Paris'],
        'GVA' => ['Geneva', 'Geneva'],
        'LYS' => ['Lyon', 'Lyon'],
        'NCE' => ['Nice', 'Nisa'],
        'PRG' => ['Prague', 'Praga'],
        'RVN' => ['Rovaniemi', 'Rovaniemi'],
        'VIE' => ['Vienna', 'Viena'],
        // North Africa and the Middle East
        'AMM' => ['Amman', 'Amman'],
        'AQJ' => ['Aqaba', 'Aqaba'],
        'AUH' => ['Abu Dhabi', 'Abu Dhabi'],
        'CAI' => ['Cairo', 'Cairo'],
        'DJE' => ['Djerba', 'Djerba'],
        'DOH' => ['Doha', 'Doha'],
        'DXB' => ['Dubai', 'Dubai'],
        'HRG' => ['Hurghada', 'Hurghada'],
        'LXR' => ['Luxor', 'Luxor'],
        'MIR' => ['Monastir', 'Monastir'],
        'NBE' => ['Enfidha', 'Enfidha'],
        'RAK' => ['Marrakesh', 'Marrakech'],
        'RKT' => ['Ras Al Khaimah', 'Ras Al Khaimah'],
        'RMF' => ['Marsa Alam', 'Marsa Alam'],
        'SHJ' => ['Sharjah', 'Sharjah'],
        'SLL' => ['Salalah', 'Salalah'],
        'SSH' => ['Sharm el-Sheikh', 'Sharm el-Sheikh'],
        'TLV' => ['Tel Aviv', 'Tel Aviv'],
        'TUN' => ['Tunis', 'Tunis'],
        // Further away
        'CMB' => ['Colombo', 'Colombo'],
        'CUN' => ['Cancun', 'Cancun'],
        'DPS' => ['Bali', 'Bali'],
        'HKT' => ['Phuket', 'Phuket'],
        'MBA' => ['Mombasa', 'Mombasa'],
        'MLE' => ['Maldives', 'Maldive'],
        'MRU' => ['Mauritius', 'Mauritius'],
        'PUJ' => ['Punta Cana', 'Punta Cana'],
        'SEZ' => ['Seychelles', 'Seychelles'],
        'SID' => ['Sal', 'Sal'],
        'VRA' => ['Varadero', 'Varadero'],
        'ZNZ' => ['Zanzibar', 'Zanzibar'],
    ];

    /**
     * The airport a name stands for, by the code written in it: "AYT",
     * "AYT – Side", or a value the admin renamed "Antalya (AYT)". Null when
     * there is no code.
     *
     * @return array{code: string, en: string, ro: string}|null
     */
    public static function identify(string $name): ?array
    {
        if (preg_match('/(?<![\p{L}\p{N}])[A-Z]{3}(?![\p{L}\p{N}])/u', $name, $found) !== 1) {
            return null;
        }
        $code = $found[0];
        [$en, $ro] = self::AIRPORTS[$code] ?? ['', ''];

        return ['code' => $code, 'en' => $en === '' ? $code : $code . ' – ' . $en, 'ro' => $ro === '' ? $code : $code . ' – ' . $ro];
    }
}
