<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Install;

use Tygh\Addons\Eurosite\Services\EurositeFeatureAssigner;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapper;

/**
 * Seeds Eurosite's aliases into the shared ?:travel_api_alias table, so its
 * hotels resolve into the same features as Novoton's and Sphinx's.
 *
 * Stars, property types, meal plans and room types reach FeatureMapper as
 * the canonical codes EurositeNormalizer already produced, so those aliases
 * are identities. Facilities are the operator's own words from the hotel
 * text ("aer conditionat", "Wi-fi", "parcare gratuita", FacilityTextParser),
 * keyed as EurositeFeatureAssigner::facilityKey() writes them; the ones not
 * listed here land on the Unmapped values page to be linked there.
 *
 * Idempotent (FeatureMapper::addAlias is INSERT … ON DUPLICATE KEY UPDATE);
 * init.php re-runs it as an admin self-heal whenever this file changes.
 */
final class EurositeAliasSeeder
{
    /** Canonical codes EurositeNormalizer returns, per type (aliased to themselves). */
    public const array IDENTITY = [
        'stars' => ['1', '2', '3', '4', '5'],
        'property_type' => ['hotel', 'villa', 'apartment', 'guest_house', 'hostel', 'resort'],
        'board' => ['UAI', 'AIL', 'AI', 'FB', 'HB', 'BB', 'RO', 'SC'],
        'room_type' => ['SGL', 'DBL', 'TWIN', 'TRP', 'QUAD', 'APT', 'STUDIO', 'SUITE', 'FAMILY', 'MAISONETTE', 'VILLA'],
    ];

    /**
     * Facility label (facilityKey form: lower case, no diacritics) => canonical code.
     * The facility type is found by FeatureMapper across hotel_facility,
     * room_facility and beach_access.
     */
    public const array FACILITIES = [
        'aer conditionat' => 'air_conditioning',
        'aer conditionat in camera' => 'air_conditioning',
        'climatizare' => 'air_conditioning',
        'air conditioning' => 'air_conditioning',
        'aer conditionat individual' => 'air_conditioning',
        'sistem central de aer-conditionat' => 'air_conditioning',
        'aer conditionat centralizat' => 'air_conditioning',
        'incalzire' => 'heating',
        'centrala termica' => 'heating',
        'incalzire centrala' => 'heating',
        'wi-fi' => 'free_wifi',
        'wi-fi gratuit' => 'free_wifi',
        'internet wireless' => 'free_wifi',
        'wireless' => 'free_wifi',
        'internet wi-fi' => 'free_wifi',
        'internet wireless gratuit' => 'free_wifi',
        'acces internet wireless' => 'free_wifi',
        'wi-fi gratuit in intregul hotel' => 'free_wifi',
        'wi-fi in intregul hotel gratuit' => 'free_wifi',
        'wi-fi gratuit in camere' => 'free_wifi',
        'conexiune internet wi-fi' => 'free_wifi',
        'internet' => 'internet',
        'acces internet' => 'internet',
        'internet wi-fi in lobby' => 'internet',
        'wi-fi in zonele publice' => 'internet',
        'wi-fi in zonele publice gratuit' => 'internet',
        'wi-fi gratuit in zonele publice' => 'internet',
        'wi-fi gratuit in lobby' => 'internet',
        'acces wi-fi in zonele publice' => 'internet',
        'wi-fi in lobby' => 'internet',
        'wi-fi contra cost' => 'internet',
        'internet contra cost' => 'internet',
        'internet wi-fi contra cost' => 'internet',
        'internet wireless contra cost' => 'internet',
        'sala de internet' => 'internet',
        'internet cafe' => 'internet',
        'internet room' => 'internet',
        'facilitati internet' => 'internet',
        'tv' => 'tv',
        'televizor' => 'tv',
        'tv satelit' => 'tv',
        'tv prin satelit' => 'tv',
        'televiziune prin satelit' => 'tv',
        'cablu tv' => 'cable_channels',
        'tv cablu' => 'cable_channels',
        'tv prin cablu' => 'cable_channels',
        'tv lcd' => 'flat_screen_tv',
        'lcd tv' => 'flat_screen_tv',
        'tv plasma' => 'flat_screen_tv',
        'televizor lcd' => 'flat_screen_tv',
        'telefon' => 'telephone',
        'minibar' => 'minibar',
        'mini bar' => 'minibar',
        'mini-bar' => 'minibar',
        'frigider' => 'fridge',
        'minifrigider' => 'fridge',
        'mini frigider' => 'fridge',
        'mini-frigider' => 'fridge',
        'seif' => 'safe',
        'seif in camera' => 'safe',
        'seif la receptie' => 'safety_deposit_box',
        'seif de inchiriat' => 'safety_deposit_box',
        'seif la receptie de inchiriat' => 'safety_deposit_box',
        'uscator de par' => 'hair_dryer',
        'uscator par' => 'hair_dryer',
        'grup sanitar propriu' => 'private_bathroom',
        'baie proprie' => 'private_bathroom',
        'baie privata' => 'private_bathroom',
        'dus' => 'shower',
        'cabina de dus' => 'shower',
        'baie cu dus' => 'shower',
        'cada' => 'bathtub',
        'birou' => 'desk',
        'bucatarie' => 'kitchenette',
        'bucatarie complet utilata' => 'kitchenette',
        'chicineta' => 'kitchenette',
        'kitchenette' => 'kitchenette',
        'restaurant' => 'restaurant',
        'restaurante' => 'restaurant',
        'restaurant principal' => 'restaurant',
        'restaurant bufet' => 'restaurant',
        'restaurant tematic' => 'restaurant',
        'restaurant italian' => 'restaurant',
        'restaurant traditional' => 'restaurant',
        'restaurant cu terasa' => 'restaurant',
        'restaurant si terasa' => 'restaurant',
        'restaurant cu aer conditionat' => 'restaurant',
        'restaurant pentru mic dejun' => 'restaurant',
        'sala de mic dejun' => 'restaurant',
        'restaurant/terasa cu sistem de mic dejun' => 'restaurant',
        'restaurant terasa cu spectacole' => 'restaurant',
        'restaurant a la carte' => 'restaurant_alacarte',
        'restaurant a-la-carte' => 'restaurant_alacarte',
        'restaurante a la carte' => 'restaurant_alacarte',
        'restaurante a-la-carte' => 'restaurant_alacarte',
        'bar' => 'bar',
        'lobby bar' => 'bar',
        'bar la piscina' => 'bar',
        'pool bar' => 'bar',
        'baruri' => 'bar',
        'snack bar' => 'bar',
        'snack-bar' => 'bar',
        'piano bar' => 'bar',
        'sky bar' => 'bar',
        'bar de zi' => 'bar',
        'bar de noapte' => 'bar',
        'lounge bar' => 'bar',
        'cocktail bar' => 'bar',
        'sports bar' => 'bar',
        'bar la piscine' => 'bar',
        'cafenea' => 'cafe',
        'room service' => 'room_service',
        'room-service' => 'room_service',
        'parcare' => 'parking',
        'parcare privata' => 'parking',
        'parcare contra cost' => 'parking',
        'parcare in limita locurilor disponibile' => 'parking',
        'parcare gratuita' => 'free_parking',
        'parcare gratuit' => 'free_parking',
        'parcare gratuita in limita locurilor disponibile' => 'free_parking',
        'parcare pazita' => 'secured_parking',
        'parcare supravegheata' => 'secured_parking',
        'piscina' => 'pool',
        'piscina exterioara' => 'pool',
        'piscina interioara' => 'pool',
        'piscina acoperita' => 'pool',
        'piscina in aer liber' => 'pool',
        'piscine' => 'pool',
        'piscine exterioare' => 'pool',
        'piscine interioare' => 'pool',
        'piscina interioara si exterioara' => 'pool',
        'piscina exterioara cu sectiune pentru copii' => 'pool',
        'piscina pentru copii' => 'kids_pool',
        'piscina copii' => 'kids_pool',
        'piscina exterioara pentru copii' => 'kids_pool',
        'spa' => 'spa',
        'centru spa' => 'spa',
        'centru wellness' => 'spa',
        'centru spa & wellness' => 'spa',
        'facilitati spa' => 'spa',
        'sauna' => 'sauna',
        'masaj' => 'massage',
        'servicii de masaj' => 'massage',
        'fitness' => 'fitness',
        'sala de fitness' => 'fitness',
        'sala fitness' => 'fitness',
        'centru fitness' => 'fitness',
        'gym' => 'fitness',
        'terasa' => 'terrace',
        'terasa cu bar' => 'terrace',
        'terasa exterioara' => 'terrace',
        'gradina' => 'garden',
        'dispune de gradina' => 'garden',
        'receptie 24/24' => 'front_desk_24h',
        'receptie 24h' => 'front_desk_24h',
        'receptie non-stop' => 'front_desk_24h',
        'receptie nonstop' => 'front_desk_24h',
        'receptie 24 de ore' => 'front_desk_24h',
        'receptie 24/7' => 'front_desk_24h',
        'receptie 24 h' => 'front_desk_24h',
        'receptie deschisa non-stop' => 'front_desk_24h',
        'loc de joaca' => 'playground',
        'loc de joaca pentru copii' => 'playground',
        'loc joaca' => 'playground',
        'teren de joaca pentru copii' => 'playground',
        'miniclub' => 'kids_club',
        'mini club' => 'kids_club',
        'club pentru copii' => 'kids_club',
        'kids club' => 'kids_club',
        'animale de companie acceptate' => 'pets_allowed',
        'se accepta animale de companie' => 'pets_allowed',
        'pet friendly' => 'pets_allowed',
        'sala de conferinte' => 'conference_rooms',
        'sala conferinte' => 'conference_rooms',
        'sala de conferinta' => 'conference_rooms',
        'sali de conferinte' => 'conference_rooms',
        'spalatorie' => 'laundry',
        'spalatorie si calcatorie' => 'laundry',
        'servicii de spalatorie' => 'laundry',
        'transfer aeroport' => 'airport_transfer',
        'acces persoane cu dizabilitati' => 'disabled_access',
        'acces pentru persoane cu dizabilitati' => 'disabled_access',
        'facilitati pentru persoane cu dizabilitati' => 'disabled_access',
        'camere pentru nefumatori' => 'non_smoking_rooms',
        'camere nefumatori' => 'non_smoking_rooms',
        'camere de familie' => 'family_rooms',
        'teren de tenis' => 'tennis',
        'tenis' => 'tennis',
        'terenuri de tenis' => 'tennis',
        'schimb valutar' => 'currency_exchange',
        'exchange' => 'currency_exchange',
        'casa de schimb' => 'currency_exchange',
        'birou de schimb valutar' => 'currency_exchange',
        'pastrare bagaje' => 'luggage_storage',
        'depozitare bagaje' => 'luggage_storage',
        'camera de bagaje' => 'luggage_storage',
        'camera bagaje' => 'luggage_storage',
        'camera pentru depozitarea bagajelor' => 'luggage_storage',
        'sezlonguri si umbrele gratuite' => 'free_beach_equipment',
        'bar pe plaja' => 'beach_bar',
        'beach bar' => 'beach_bar',
        'prosoape' => 'towels',
        'produse cosmetice gratuite' => 'free_toiletries',
        'fier de calcat' => 'iron',
        'balcon' => 'balcony',
        'balcon mobilat' => 'balcony',
        'balcon/terasa' => 'balcony',
        'balcoane' => 'balcony',
        'club de noapte' => 'night_club',
        'night club' => 'night_club',
        'disco' => 'night_club',
        'disco club' => 'night_club',
        'discoteca' => 'night_club',
        'parc acvatic' => 'aqua_park',
        'aqua park' => 'aqua_park',
        'mini aqua park' => 'aqua_park',
        'baie de aburi' => 'steam_bath',
        'baie cu aburi' => 'steam_bath',
        'baie turceasca' => 'steam_bath',
        'hammam' => 'steam_bath',
        'jacuzzi' => 'jacuzzi',
        'solar' => 'solarium',
        'solarium' => 'solarium',
        'salon de infrumusetare' => 'beauty_salon',
        'salon de coafura' => 'beauty_salon',
        'salon de coafura si frumusete' => 'beauty_salon',
        'salon de cosmetica' => 'beauty_salon',
        'coafor' => 'beauty_salon',
        'frizerie' => 'beauty_salon',
        'biliard' => 'billiards',
        'tenis de masa' => 'table_tennis',
        'bowling' => 'bowling',
        'centru de bowling' => 'bowling',
        'cazino' => 'casino',
        'casino' => 'casino',
        'sala de jocuri' => 'game_room',
        'camera de jocuri' => 'game_room',
        'zona de jocuri' => 'game_room',
        'jocuri mecanice' => 'game_room',
        'animatie pentru copii' => 'entertainment',
        'animatie si divertisment' => 'entertainment',
        'programe de animatie si divertisment' => 'entertainment',
        'zona de relaxare' => 'relaxation_area',
        'barbeque' => 'barbecue',
        'gratar' => 'barbecue',
        'scoala de ski' => 'ski_school',
        'scoala de schi' => 'ski_school',
        'depozit echipamente ski' => 'ski_storage',
        'depozit echipament ski' => 'ski_storage',
        'depozitare echipament ski' => 'ski_storage',
        'depozit echipamente ski si snowboard' => 'ski_storage',
        'depozit echipamente de ski si snowboard' => 'ski_storage',
        'depozit pentru echipamentul de ski' => 'ski_storage',
        'spatiu pentru depozitarea echipamentelor de ski' => 'ski_storage',
        'shuttle bus pana la / de la partii' => 'ski_lift_transfer',
        'inchiriere bicicleta' => 'bike_rental',
        'inchirieri biciclete' => 'bike_rental',
        'inchirieri auto' => 'car_rental',
        'rent-a-car' => 'car_rental',
        'birou rent-a-car' => 'car_rental',
        'meniu pentru copii' => 'kids_menu',
        'meniu vegetarian' => 'special_diet',
        'receptie' => 'reception',
        'informatii turistice' => 'tour_desk',
        'lift' => 'lift',
        'lifturi' => 'lift',
        'magazin' => 'shops',
        'magazine' => 'shops',
        'bancomat' => 'atm',
        'centru medical' => 'medical_services',
        'cabinet medical' => 'medical_services',
        'servicii medicale' => 'medical_services',
        'centru business' => 'business_centre',
        'curatatorie chimica' => 'dry_cleaning',
        'detector de fum' => 'smoke_alarm',
        'supraveghere video' => 'cctv_common',
        'plaja privata' => 'private_beach',
    ];

    /** The seed runs again whenever this file (the data) changes. */
    public static function fingerprint(): string
    {
        return (string) @md5_file(__FILE__);
    }

    /**
     * @param string $tablePrefix The ?: table prefix (read at the init.php boundary).
     */
    public static function seed(string $tablePrefix): void
    {
        if (!class_exists(FeatureMapper::class)) {
            return;
        }
        $tableExists = db_get_field(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?s',
            $tablePrefix . 'travel_feature_map',
        );
        if (!$tableExists) {
            return;
        }

        foreach (self::IDENTITY as $type => $codes) {
            $maps = self::mapIds([$type]);
            foreach ($codes as $code) {
                $mapId = $maps[$type][$code] ?? 0;
                if ($mapId > 0) {
                    FeatureMapper::addAlias(EurositeFeatureAssigner::SOURCE, $code, $mapId, 'exact');
                }
            }
        }

        $maps = self::mapIds(FeatureMapper::FACILITY_TYPES);
        foreach (self::FACILITIES as $label => $code) {
            foreach (FeatureMapper::FACILITY_TYPES as $type) {
                $mapId = $maps[$type][$code] ?? 0;
                if ($mapId > 0) {
                    FeatureMapper::addAlias(EurositeFeatureAssigner::SOURCE, $label, $mapId, 'exact');
                    break;
                }
            }
        }

        FeatureMapper::clearCache();
    }

    /**
     * canonical_code => map_id per type. Row lists, not a code-keyed hash:
     * numeric codes ('1'–'5') would become int keys and get lost (the bug
     * that kept Novoton's star aliases from ever being written).
     *
     * @param list<string> $types
     * @return array<string, array<string, int>>
     */
    private static function mapIds(array $types): array
    {
        $maps = [];
        foreach (TypeCoerce::toList(db_get_array(
            'SELECT feature_type, canonical_code, map_id FROM ?:travel_feature_map WHERE feature_type IN (?a)',
            $types,
        )) as $row) {
            $row = TypeCoerce::toStringMap($row);
            $maps[TypeCoerce::toString($row['feature_type'] ?? '')][TypeCoerce::toString($row['canonical_code'] ?? '')] = TypeCoerce::toInt($row['map_id'] ?? 0);
        }

        return $maps;
    }
}
