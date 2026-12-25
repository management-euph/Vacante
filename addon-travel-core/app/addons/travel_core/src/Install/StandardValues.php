<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Install;

/**
 * The values each hotel detail starts with (Feature Mappings): the board
 * types, the stars, the facilities. A supplier's codes are linked to these
 * by code (each supplier's alias seeder), so a value the store lacks leaves
 * them linked to nothing.
 *
 * A class, not a function of func.php: init.php adds the values released
 * since the store was set up, and on some CS-Cart versions it runs before
 * func.php is loaded.
 */
final class StandardValues
{
    /** @var list<array{string, string, string, string}> detail, code, English name, Romanian name */
    private const array VALUES = [
        // Board/Meal plans
        ['board', 'AI',  'All Inclusive',      'All Inclusive'],
        ['board', 'AIL', 'All Inclusive Light', 'All Inclusive Light'],
        ['board', 'UAI', 'Ultra All Inclusive', 'Ultra All Inclusive'],
        ['board', 'FB',  'Full Board',         'Pensiune completă'],
        ['board', 'HB',  'Half Board',         'Demipensiune'],
        ['board', 'BB',  'Bed & Breakfast',    'Mic dejun'],
        ['board', 'RO',  'Room Only',          'Fără masă'],
        ['board', 'SC',  'Self Catering',      'Self Catering'],

        // Room types
        ['room_type', 'SGL',   'Single Room',    'Cameră single'],
        ['room_type', 'DBL',   'Double Room',    'Cameră dublă'],
        ['room_type', 'TWIN',  'Twin Room',      'Cameră twin'],
        ['room_type', 'TRP',   'Triple Room',    'Cameră triplă'],
        ['room_type', 'QUAD',  'Quadruple Room', 'Cameră cvadruplă'],
        ['room_type', 'SUITE', 'Suite',          'Suită'],
        ['room_type', 'APT',   'Apartment',      'Apartament'],
        ['room_type', 'STUDIO','Studio',         'Studio'],
        ['room_type', 'FAMILY',     'Family Room', 'Cameră de familie'],
        ['room_type', 'MAISONETTE', 'Maisonette',  'Maisonetă'],
        ['room_type', 'VILLA',      'Villa',       'Vilă'],

        // Star ratings
        ['stars', '1', '1 Star',  '1 Stea'],
        ['stars', '2', '2 Stars', '2 Stele'],
        ['stars', '3', '3 Stars', '3 Stele'],
        ['stars', '4', '4 Stars', '4 Stele'],
        ['stars', '5', '5 Stars', '5 Stele'],

        // Property types
        ['property_type', 'hotel',          'Hotel',          'Hotel'],
        ['property_type', 'villa',          'Villa',          'Vilă'],
        ['property_type', 'apartment',      'Apartment',      'Apartament'],
        ['property_type', 'resort',         'Resort',         'Resort'],
        ['property_type', 'hostel',         'Hostel',         'Hostel'],
        ['property_type', 'guest_house',    'Guest House',    'Pensiune'],
        ['property_type', 'chalet',         'Chalet',         'Cabană'],
        ['property_type', 'motel',          'Motel',          'Motel'],
        ['property_type', 'boarding_house', 'Boarding House', 'Pensiune'],
        ['property_type', 'cabin',          'Cabin',          'Cabană'],

        // Travel group — target audience / travel style (M-type: hotel can have multiple)
        ['travel_group', 'adults_only',     'Adults Only',      'Exclusiv pentru adulți'],
        ['travel_group', 'family_friendly', 'Family Friendly',  'Potrivit pentru familii'],
        ['travel_group', 'pets_friendly',   'Pets Allowed',     'Acceptă animale de companie'],

        // ── Hotel Facilities — property-level amenities ──
        // Food & Drink
        ['hotel_facility', 'kids_menu',           "Kid's Menu",               'Meniu masă pentru copii'],
        ['hotel_facility', 'water_bottle',        'Bottle of Water',          'Sticlă de apă'],
        ['hotel_facility', 'fruits',              'Fruits',                   'Fructe'],
        ['hotel_facility', 'restaurant',          'Restaurant',               'Restaurant'],
        ['hotel_facility', 'restaurant_alacarte', 'Restaurant (à la carte)',  'Restaurant (à la carte)'],
        ['hotel_facility', 'bar',                 'Bar',                      'Bar'],
        ['hotel_facility', 'packed_lunch',        'Packed Lunch',             'Prânz la pachet'],
        ['hotel_facility', 'special_diet',        'Special Diet Menus',       'Meniuri cu dietă specială'],
        ['hotel_facility', 'room_service',        'Room Service',             'Room service'],
        ['hotel_facility', 'breakfast_in_room',   'Breakfast in Room',        'Mic dejun în cameră'],
        // Wellness & Recreation
        ['hotel_facility', 'spa',                 'Spa Facilities',           'Facilități spa'],
        ['hotel_facility', 'fitness',             'Fitness Centre',           'Fitness'],
        ['hotel_facility', 'pool',                'Swimming Pool',            'Piscină'],
        ['hotel_facility', 'massage',             'Massage',                  'Masaj'],
        ['hotel_facility', 'casino',              'Casino',                   'Cazino'],
        ['hotel_facility', 'full_body_massage',   'Full Body Massage',        'Masaj pentru tot corpul'],
        ['hotel_facility', 'ski',                 'Skiing',                   'Schi'],
        ['hotel_facility', 'hiking',              'Hiking',                   'Drumeții'],
        ['hotel_facility', 'squash',              'Squash',                   'Squash'],
        ['hotel_facility', 'cycling',             'Cycling',                  'Ciclism'],
        ['hotel_facility', 'bowling',             'Bowling',                  'Bowling'],
        ['hotel_facility', 'game_room',           'Game Room',                'Cameră de jocuri'],
        ['hotel_facility', 'aqua_park',           'Aqua Park',                'Aqua park'],
        ['hotel_facility', 'tennis',              'Tennis Court',             'Teren de tenis'],
        ['hotel_facility', 'horse_riding',        'Horse Riding',             'Călărie'],
        ['hotel_facility', 'ski_school',          'Ski School',               'Școală de schi'],
        ['hotel_facility', 'bike_rental',         'Bicycle Rental',           'Închiriere de biciclete'],
        ['hotel_facility', 'relaxation_area',     'Relaxation Area',          'Zonă de relaxare'],
        ['hotel_facility', 'sauna',               'Sauna',                    'Saună'],
        ['hotel_facility', 'entertainment',       'Entertainment',            'Divertisment'],
        ['hotel_facility', 'night_club',          'Night Club',               'Club de noapte'],
        ['hotel_facility', 'balneology',          'Balneology',               'Balneologie'],
        ['hotel_facility', 'steam_bath',          'Steam Bath/Hammam',        'Baie de aburi/hammam'],
        ['hotel_facility', 'jacuzzi',             'Hot Tub/Jacuzzi',          'Jacuzzi'],
        ['hotel_facility', 'solarium',            'Solarium',                 'Solar'],
        ['hotel_facility', 'beauty_salon',        'Beauty Salon/Hairdresser', 'Salon de înfrumusețare'],
        ['hotel_facility', 'billiards',           'Billiards',                'Biliard'],
        ['hotel_facility', 'table_tennis',        'Table Tennis',             'Tenis de masă'],
        ['hotel_facility', 'barbecue',            'Barbecue',                 'Grătar'],
        // Parking & Transport
        ['hotel_facility', 'free_parking',        'Free Parking',             'Parcare gratuită'],
        ['hotel_facility', 'secured_parking',     'Secured Parking',          'Parcare securizată'],
        ['hotel_facility', 'transfer_service',    'Transfer Service',         'Serviciu de transfer'],
        ['hotel_facility', 'airport_transfer',    'Airport Transfer',         'Transfer aeroport'],
        ['hotel_facility', 'car_rental',          'Car Rental',               'Închirieri auto'],
        ['hotel_facility', 'bike_tours',          'Bicycle Tours',            'Tururi cu bicicleta'],
        ['hotel_facility', 'walking_tours',       'Walking Tours',            'Tururi de mers pe jos'],
        ['hotel_facility', 'parking',             'Parking',                  'Parcare'],
        ['hotel_facility', 'ski_lift_transfer',   'Transport to Ski Lift',    'Transport la telescaun'],
        ['hotel_facility', 'ev_charger',          'Electric Car Charger',     'Stație încărcare mașini electrice'],
        // Front Desk & Services
        ['hotel_facility', 'front_desk_24h',      '24-Hour Front Desk',       'Recepție non-stop'],
        ['hotel_facility', 'reception',           'Front Desk',               'Recepție'],
        ['hotel_facility', 'tour_desk',           'Tour Desk',                'Birou de turism'],
        ['hotel_facility', 'currency_exchange',   'Currency Exchange',        'Schimb valutar'],
        ['hotel_facility', 'luggage_storage',     'Luggage Storage',          'Cameră de bagaje'],
        ['hotel_facility', 'safety_deposit_box',  'Safety Deposit Box',       'Seif la recepție'],
        ['hotel_facility', 'strollers',           'Strollers',                'Cărucioare'],
        ['hotel_facility', 'dry_cleaning',        'Dry Cleaning',             'Curățătorie chimică'],
        ['hotel_facility', 'ironing_service',     'Ironing Service',          'Serviciu de călcătorie'],
        ['hotel_facility', 'laundry',             'Laundry',                  'Spălătorie'],
        ['hotel_facility', 'daily_housekeeping',  'Daily Housekeeping',       'Menaj zilnic'],
        ['hotel_facility', 'meeting_facilities',  'Meeting/Banquet Facilities','Săli de conferințe'],
        ['hotel_facility', 'business_centre',     'Business Centre',          'Business centre'],
        ['hotel_facility', 'fax',                 'Fax/Photocopying',         'Fax'],
        ['hotel_facility', 'conference_rooms',    'Conference Rooms',         'Săli de conferințe'],
        ['hotel_facility', 'wake_up_service',     'Wake-up Service',          'Serviciu de trezire'],
        ['hotel_facility', 'express_checkin',     'Express Check-in/Check-out','Check-in/check-out express'],
        ['hotel_facility', 'babysitting',         'Babysitting/Child Services','Babysitting/servicii copii'],
        ['hotel_facility', 'cafe',                'On-site Café',             'Cafenea la proprietate'],
        ['hotel_facility', 'invoice_available',   'Invoice Available',        'Factură disponibilă'],
        ['hotel_facility', 'lift',                'Lift',                     'Lift'],
        ['hotel_facility', 'shops',               'Shops',                    'Magazine'],
        ['hotel_facility', 'atm',                 'ATM',                      'Bancomat'],
        ['hotel_facility', 'medical_services',    'Medical Services',         'Servicii medicale'],
        // Outdoor
        ['hotel_facility', 'outdoor_furniture',   'Outdoor Furniture',        'Mobilier exterior'],
        ['hotel_facility', 'garden',              'Garden',                   'Grădină'],
        ['hotel_facility', 'terrace',             'Terrace',                  'Terasă'],
        ['hotel_facility', 'sun_terrace',         'Sun Terrace',              'Terasă la soare'],
        // Security
        ['hotel_facility', 'security_24h',        '24-Hour Security',         'Securitate non-stop'],
        ['hotel_facility', 'security_alarm',      'Security Alarm',           'Alarmă de securitate'],
        ['hotel_facility', 'fire_extinguishers',  'Fire Extinguishers',       'Extinctoare'],
        ['hotel_facility', 'co_detector',         'Carbon Monoxide Detector', 'Detector de monoxid de carbon'],
        ['hotel_facility', 'card_access',         'Card Access',              'Acces cu cardul'],
        ['hotel_facility', 'cctv_common',         'CCTV in Common Areas',     'Camere supraveghere zone comune'],
        ['hotel_facility', 'cctv_outside',        'CCTV Outside Property',    'Camere supraveghere exterior'],
        ['hotel_facility', 'smoke_alarm',         'Smoke Alarm',              'Alarmă de fum'],
        ['hotel_facility', 'key_access',          'Key Access',               'Acces cu cheia'],
        // Policies & Groups
        ['hotel_facility', 'pets_allowed',        'Pets Allowed',             'Animale de companie permise'],
        ['hotel_facility', 'non_smoking',         'Non-smoking Throughout',   'Interzis fumatul'],
        ['hotel_facility', 'smoking_area',        'Smoking Area',             'Zonă pentru fumători'],
        ['hotel_facility', 'non_smoking_rooms',   'Non-smoking Rooms',        'Camere pentru nefumători'],
        ['hotel_facility', 'no_smoking_all',      'No Smoking Everywhere',    'Fumatul interzis în toate spațiile'],
        ['hotel_facility', 'family_rooms',        'Family Rooms',             'Camere de familie'],
        ['hotel_facility', 'disabled_access',     'Facilities for Disabled',  'Facilități pentru persoane cu dizabilități'],
        ['hotel_facility', 'stairs_only',         'Upper Floors by Stairs Only','Etaje superioare accesibile doar pe scări'],
        ['hotel_facility', 'shared_lounge',       'Shared Lounge/TV Area',    'Lounge/cameră cu TV comună'],
        // Family & Kids
        ['hotel_facility', 'kids_club',           'Kids Club',                'Club pentru copii'],
        ['hotel_facility', 'kids_pool',           "Children's Pool",          'Piscină pentru copii'],
        ['hotel_facility', 'playground',          'Playground',               'Loc de joacă'],
        // Sustainability
        ['hotel_facility', 'travel_sustainable',  'Travel Sustainable',       'Turism sustenabil'],

        // ── Beach Access — beach & location amenities ──
        ['beach_access', 'free_beach_equipment','Free Umbrella & Sunbed',   'Umbrelă și șezlong gratuit'],
        ['beach_access', 'beach_bar',           'Beach Bar',                'Bar pe plajă'],
        ['beach_access', 'blue_flag_beach',     'Blue Flag Beach',          'Plajă cu Steag Albastru'],
        ['beach_access', 'first_line',          'First Line',               'Prima linie'],
        ['beach_access', 'private_beach',       'Private Beach',            'Plajă privată'],

        // ── Room Facilities — in-room amenities ──
        ['room_facility', 'air_conditioning',    'Air Conditioning',         'Aer condiționat'],
        ['room_facility', 'heating',             'Heating',                  'Încălzire'],
        ['room_facility', 'free_wifi',           'Free Wi-Fi',               'Wi-Fi gratuit'],
        ['room_facility', 'washer',              'Washer',                   'Mașină de spălat'],
        ['room_facility', 'ski_storage',         'Ski Storage',              'Depozit schiuri'],
        ['room_facility', 'tv',                  'TV',                       'TV'],
        ['room_facility', 'fan',                 'Fan',                      'Ventilator'],
        ['room_facility', 'desk',               'Desk',                     'Birou'],
        ['room_facility', 'shower',              'Shower',                   'Duș'],
        ['room_facility', 'view',                'View',                     'Vedere'],
        ['room_facility', 'minibar',             'Minibar',                  'Minibar'],
        ['room_facility', 'toilet',              'Toilet',                   'Toaletă'],
        ['room_facility', 'towels',              'Towels',                   'Prosoape'],
        ['room_facility', 'bed_linen',           'Bed Linen',                'Lenjerie de pat'],
        ['room_facility', 'slippers',            'Slippers',                 'Papuci de casă'],
        ['room_facility', 'telephone',           'Telephone',                'Telefon'],
        ['room_facility', 'hair_dryer',          'Hair Dryer',               'Uscător de păr'],
        ['room_facility', 'alarm_clock',         'Alarm Clock',              'Ceas deșteptător'],
        ['room_facility', 'toilet_paper',        'Toilet Paper',             'Hârtie igienică'],
        ['room_facility', 'flat_screen_tv',      'Flat-screen TV',           'TV cu ecran plat'],
        ['room_facility', 'soundproofing',       'Soundproofing',            'Izolare fonică'],
        ['room_facility', 'soundproof_rooms',    'Soundproof Rooms',         'Camere izolate fonic'],
        ['room_facility', 'dressing_room',       'Dressing Room',            'Dressing'],
        ['room_facility', 'cable_channels',      'Cable Channels',           'Canale prin cablu'],
        ['room_facility', 'carpet',              'Carpet',                   'Mochetă'],
        ['room_facility', 'free_toiletries',     'Free Toiletries',          'Articole de toaletă gratuite'],
        ['room_facility', 'private_bathroom',    'Private Bathroom',         'Baie privată'],
        ['room_facility', 'private_entrance',    'Private Entrance',         'Intrare privată'],
        ['room_facility', 'safe',                'In-room Safe',             'Seif'],
        ['room_facility', 'internet',            'Internet Services',        'Servicii de internet'],
        ['room_facility', 'games_puzzles',       'Games & Puzzles',          'Jocuri și puzzle-uri'],
        ['room_facility', 'bedside_socket',      'Socket Near Bed',          'Priză lângă pat'],
        ['room_facility', 'mosquito_net',        'Mosquito Net',             'Plasă de țânțari'],
        ['room_facility', 'fridge',              'Fridge',                   'Frigider'],
        ['room_facility', 'wine_champagne',      'Wine/Champagne',           'Vin/Șampanie'],
        ['room_facility', 'wardrobe',            'Wardrobe/Closet',          'Garderobă sau dulap'],
        ['room_facility', 'kitchenette',         'Kitchenette',              'Chicineta'],
        ['room_facility', 'bathtub',             'Bathtub',                  'Cadă de baie'],
        ['room_facility', 'baby_crib',           'Baby Crib',                'Pătuț pentru bebeluși'],
        ['room_facility', 'balcony',             'Balcony',                  'Balcon'],
        ['room_facility', 'iron',                'Iron',                     'Fier de călcat'],
        ['room_facility', 'radio',               'Radio',                    'Radio'],
    ];

    /** Adds the missing ones: a value the store has keeps the names the admin gave it. */
    public static function seed(): void
    {
        foreach (self::VALUES as [$featureType, $canonicalCode, $nameEn, $nameRo]) {
            db_query(
                'INSERT IGNORE INTO ?:travel_feature_map (feature_type, canonical_code, display_name_en, display_name_ro)
                 VALUES (?s, ?s, ?s, ?s)',
                $featureType,
                $canonicalCode,
                $nameEn,
                $nameRo,
            );
        }
    }
}
