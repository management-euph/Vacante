<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Support;

/**
 * Cart lines as each provider's add-to-cart writes them (its controllers'
 * frontend/*_booking/*add_to_cart.php), for what Travel Core reads of them.
 * They differ on purpose where the providers do: who names the room by a
 * code, who saves the rooms as JSON, who says how many children there are.
 *
 * $extra replaces keys of the booking (cart line extra), $line keys of the
 * line itself. A cart has them under numeric cart ids.
 */
final class BookingLines
{
    /**
     * Novoton: Admiral, 10–17 Jul 2027, two adults and a child of 7 in a
     * room named by the supplier's code, all inclusive, 905 €.
     *
     * @param array<string, mixed> $extra
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    public static function novoton(array $extra = [], array $line = []): array
    {
        return self::line(1201, 'Admiral Hotel', 905.0, $line, $extra + [
            'travel_booking' => true,
            'novoton_booking' => true,
            'novoton_booking_id' => 57,
            'hotel_id' => '4535',
            'hotel_name' => 'ADMIRAL',
            'hotel_city' => 'GOLDEN SANDS',
            'hotel_region' => 'Varna',
            'hotel_country' => 'BULGARIA',
            'package_name' => 'ADMIRAL ***** ULTRA ALL INCL [STAY 01.05 - 30.09]',
            'room_id' => 'DBL 2+1 DELUXE',
            'room_name' => 'DBL 2+1 DELUXE',
            'room_type_display' => 'Cameră Dublă (DBL 2+1 DELUXE)',
            'board_id' => 'ULTRA ALL INCL',
            'ext_board_id' => '',
            'board_name' => 'Ultra All Inclusive (ULTRA ALL INCL)',
            'check_in' => '2027-07-10',
            'check_out' => '2027-07-17',
            'nights' => 7,
            'adults' => 2,
            'children' => 1,
            'children_ages' => '7',
            'num_rooms' => 1,
            'rooms_data' => [
                ['room_id' => 'DBL 2+1 DELUXE', 'board_id' => 'ULTRA ALL INCL', 'adults' => 2, 'children' => 1, 'childrenAges' => [7], 'price' => 905.0],
            ],
            'holder_name' => 'Popescu Ion',
            'guests_data' => (string) json_encode([
                'room1_adult_1' => ['first_name' => 'Ion', 'last_name' => 'Popescu', 'name' => 'Popescu Ion', 'type' => 'adult', 'age' => null, 'room' => 1, 'is_holder' => true, 'title' => 'mr'],
                'room1_adult_2' => ['first_name' => 'Ana', 'last_name' => 'Popescu', 'name' => 'Popescu Ana', 'type' => 'adult', 'age' => null, 'room' => 1, 'is_holder' => false, 'title' => 'mrs'],
                'room1_child_1' => ['first_name' => 'Mia', 'last_name' => 'Popescu', 'name' => 'Popescu Mia', 'type' => 'child', 'age' => 7, 'room' => 1, 'is_holder' => false, 'title' => 'girl', 'dob' => '14/03/2020'],
            ], JSON_UNESCAPED_UNICODE),
            'total_price' => 905.0,
            'currency' => 'EUR',
        ]);
    }

    /**
     * Novoton's booking of two rooms: a child in the second one.
     *
     * @return array<string, mixed>
     */
    public static function novotonTwoRooms(): array
    {
        return self::novoton([
            'novoton_booking_id' => 58,
            'adults' => 4,
            'num_rooms' => 2,
            'rooms_data' => [
                ['room_id' => 'DBL 2+0 DELUXE NO BALCONY', 'board_id' => 'BB', 'adults' => 2, 'children' => 0, 'childrenAges' => [], 'price' => 615.0],
                ['room_id' => 'DBL 2+1 DELUXE', 'board_id' => 'BB', 'adults' => 2, 'children' => 1, 'childrenAges' => [7], 'price' => 675.0],
            ],
        ], ['price' => 1290.0]);
    }

    /**
     * Sphinx, a hotel: the room by its name alone, one row with the party's
     * totals, 640 €.
     *
     * @param array<string, mixed> $extra
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    public static function sphinx(array $extra = [], array $line = []): array
    {
        $room = ['room_id' => 'Double Room Sea View', 'room_name' => 'Double Room Sea View', 'room_type_display' => 'Double Room Sea View', 'board_id' => 'BB', 'board_name' => 'Bed & Breakfast'];

        return self::line(3310, 'Serenis Hotel', 640.0, $line, $extra + $room + [
            'travel_booking' => true,
            'sphinx_booking' => true,
            'travel_booking_id' => 912,
            'travel_provider' => 'sphinx',
            'hotel_id' => '100423',
            'hotel_name' => 'SERENIS HOTEL',
            'offer_id' => 'offer-77',
            'check_in' => '2027-06-05',
            'check_out' => '2027-06-12',
            'nights' => 7,
            'adults' => 2,
            'children' => 0,
            'children_ages' => '',
            'num_rooms' => 1,
            'rooms_data' => [$room + ['adults' => 2, 'children' => 0, 'childrenAges' => [], 'price' => 640.0]],
            'holder_name' => 'Ionescu Maria',
            'guests_data' => (string) json_encode([
                'room1_adult_1' => ['first_name' => 'Maria', 'last_name' => 'Ionescu', 'name' => 'Ionescu Maria', 'type' => 'adult', 'room' => 1, 'is_holder' => true, 'title' => 'mrs', 'gender' => 'f'],
                'room1_adult_2' => ['first_name' => 'Dan', 'last_name' => 'Ionescu', 'name' => 'Ionescu Dan', 'type' => 'adult', 'room' => 1, 'is_holder' => false, 'title' => 'mr', 'gender' => 'm'],
            ]),
            'total_price' => 640.0,
            'currency' => 'EUR',
        ]);
    }

    /**
     * Sphinx, a package by coach: the rooms as Sphinx verified them, each
     * with its own guests.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public static function sphinxPackage(array $extra = []): array
    {
        return self::line(3310, 'Serenis Hotel', 1180.0, [], $extra + [
            'travel_booking' => true,
            'sphinx_booking' => true,
            'travel_booking_id' => 913,
            'travel_provider' => 'sphinx',
            'booking_type' => 'package',
            'hotel_id' => '100423',
            'hotel_name' => 'SERENIS HOTEL',
            'room_id' => '75',
            'room_name' => 'Double Room Sea View',
            'board_name' => 'Bed & Breakfast',
            'check_in' => '2027-06-05',
            'check_out' => '2027-06-12',
            'nights' => 7,
            'adults' => 2,
            'children' => 1,
            'children_ages' => '7',
            'num_rooms' => 1,
            'rooms_data' => [
                ['code' => '75', 'name' => 'Double Room Sea View', 'adults' => 2, 'children_ages' => [7], 'room_id' => '75', 'room_code' => '75', 'room_name' => 'Double Room Sea View', 'children' => 1],
            ],
            'transport_type' => 'bus',
            'total_price' => 1180.0,
            'currency' => 'EUR',
        ]);
    }

    /**
     * Sphinx, a circuit by plane: its check-in is the day it leaves.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public static function sphinxCircuit(array $extra = []): array
    {
        return self::line(4100, 'Circuit Andaluzia', 1540.0, [], $extra + [
            'travel_booking' => true,
            'sphinx_booking' => true,
            'travel_booking_id' => 914,
            'travel_provider' => 'sphinx',
            'booking_type' => 'circuit',
            'departure_id' => 8812,
            'hotel_id' => '615',
            'hotel_name' => 'Andaluzia clasică',
            'room_id' => 'DBL',
            'room_name' => 'Cameră dublă',
            'board_name' => 'Flight',
            'transport_type' => 'flight',
            'check_in' => '2027-05-08',
            'check_out' => '2027-05-15',
            'nights' => 7,
            'duration_days' => 8,
            'adults' => 2,
            'children' => 0,
            'children_ages' => '',
            'num_rooms' => 1,
            'rooms_data' => [['room_id' => 'DBL', 'room_name' => 'Cameră dublă', 'adults' => 2, 'children' => 0]],
            'total_price' => 1540.0,
            'currency' => 'EUR',
        ]);
    }

    /**
     * Eurosite, a hotel: the rooms as JSON, the guests a list with the birth
     * dates the supplier wants, no count of the children.
     *
     * @param array<string, mixed> $extra
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    public static function eurosite(array $extra = [], array $line = []): array
    {
        return self::line(7105, 'Hotel Paradis', 780.0, $line, $extra + [
            'travel_booking' => true,
            'eurosite_booking_id' => 31,
            'booking_id' => 31,
            'hotel_name' => 'PARADIS',
            'check_in' => '2027-08-01',
            'check_out' => '2027-08-06',
            'nights' => 5,
            'rooms_data' => '[{"room_name":"Double Room Standard","adults":2,"children":1,"childrenAges":[4]}]',
            'num_rooms' => 1,
            'room_name' => 'Double Room Standard',
            'board_name' => 'Mic dejun (BB)',
            'adults' => 2,
            'children_ages' => '4',
            'guests_data' => (string) json_encode([
                ['room' => 1, 'type' => 'adult', 'last_name' => 'Rusu', 'first_name' => 'Elena', 'dob' => '1985-03-14', 'gender' => 'F', 'title' => 'mrs'],
                ['room' => 1, 'type' => 'adult', 'last_name' => 'Rusu', 'first_name' => 'Vlad', 'dob' => '1983-11-02', 'gender' => 'B', 'title' => 'mr'],
                ['room' => 1, 'type' => 'child', 'last_name' => 'Rusu', 'first_name' => 'Teo', 'dob' => '2023-01-20', 'gender' => 'C', 'title' => 'boy'],
            ]),
            'holder_name' => 'Rusu Elena',
        ]);
    }

    /**
     * Eurosite, a package by plane, with the departure and the nights the
     * page's bar names: it leaves the evening before, so of the 6 nights
     * searched the hotel has 5.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public static function eurositePackage(array $extra = []): array
    {
        return self::eurosite($extra + [
            'eurosite_booking_id' => 32,
            'booking_id' => 32,
            'booking_type' => 'package',
            'transport' => 'flight',
            'departure_id' => 44021,
            'departure_date' => '2027-07-31',
            'search_nights' => 6,
        ], ['price' => 1320.0]);
    }

    /**
     * The rest of a deposit, paid later: a cart line of Travel Core's own,
     * and no booking (controllers/frontend/travel_balance.php).
     *
     * @return array<string, mixed>
     */
    public static function balance(): array
    {
        return self::line(1201, 'Admiral Hotel', 633.5, [], [
            'travel_balance_id' => 57,
            'travel_balance' => true,
            'parent_order_id' => 1042,
            'hotel_name' => 'ADMIRAL',
            'check_in' => '2027-07-10',
            'check_out' => '2027-07-17',
            'balance_due' => '2027-06-10',
        ]);
    }

    /**
     * An ordinary product of the store.
     *
     * @return array<string, mixed>
     */
    public static function product(): array
    {
        return self::line(55, 'Ghid turistic', 12.0, [], ['product_options' => []]);
    }

    /**
     * @param array<string, mixed> $line
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function line(int $productId, string $name, float $price, array $line, array $extra): array
    {
        return $line + [
            'product_id' => $productId,
            'product' => $name,
            'amount' => 1,
            'price' => $price,
            'stored_price' => 'Y',
            'extra' => $extra,
        ];
    }
}
