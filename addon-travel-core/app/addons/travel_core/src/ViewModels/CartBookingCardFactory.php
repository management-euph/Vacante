<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Dto\Hotel\HotelSeoData;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\DateHelper;
use Tygh\Addons\TravelCore\Services\DepositCartLine;
use Tygh\Addons\TravelCore\Services\GuestTitle;
use Tygh\Addons\TravelCore\Services\HotelLocationLine;
use Tygh\Addons\TravelCore\Services\HotelMapUrl;
use Tygh\Addons\TravelCore\Services\MoneyFormatter;

/**
 * The booking card on cart and checkout lines (components/cart_booking_details.tpl),
 * for every provider.
 *
 * The template used to derive everything itself: it summed room occupancy,
 * decoded guests_data, picked the edit dispatch and formatted dates with a
 * raw date_format — and still printed "Double Room (DBL 2+0 DELUXE NO
 * BALCONY)", "1 Room for 2 Adults" next to "Occupancy: 2 Adults", and a
 * US-format date with no weekday. Here every value is prepared once, so the
 * markup carries no provider branch and no arithmetic:
 *
 *  - hotel identity: the product's name, as on the hotel page (a supplier's
 *    own, "ADMIRAL", only when the line has no product name), stars and
 *    "city, region, country" from the provider that owns the product
 *    (HotelSeoData), the address to copy, the map, the product image;
 *  - dates in the store's format with the weekday as its own label (the
 *    booking sidebar's rule), nights and the per-night share;
 *  - room and board names split from their supplier code, so the code can
 *    sit muted under the name instead of shouting next to it;
 *  - the guest list, lead guest first-class, rooms of a multi-room booking;
 *  - the cancellation headline and the full timeline, from the provider's
 *    own terms (TermsTimelineFactory — "free until" only while still ahead);
 *  - the deposit split and a supplier price correction, when present.
 *
 * Pure: the formatter, today, the date format, the owner record, the image
 * pair and the provider terms are all passed in (func.php gathers them).
 */
final class CartBookingCardFactory
{
    public const CANCEL_FREE = 'free';
    public const CANCEL_PARTIAL = 'partial';
    public const CANCEL_FULL = 'full';

    /**
     * Where a rooms_data row keeps its room's name: the providers' own keys,
     * then the raw API row sphinx packages store ({code, name, …}).
     */
    private const array ROOM_NAME_KEYS = ['room_type_display', 'room_name', 'name', 'room_id', 'code'];

    public function __construct(
        private readonly MoneyFormatter $money,
        private readonly string $today,
        private readonly string $dateFormat = '%d.%m.%Y',
    ) {
    }

    /**
     * @param array<string, mixed> $line cart line: product_id, product, price, extra
     * @param string $cartId the line's key in cart.products (edit link)
     * @param HotelSeoData|null $hotel the owning provider's hotel record
     * @param array<string, mixed> $imagePair CS-Cart image pair of the product
     * @param array<string, mixed> $terms provider terms (TravelProviderRegistry::cartTerms()):
     *                                    cancel_windows / payment_rows (TermsTimelineFactory input),
     *                                    cancel_meta (optional: what the provider knows beyond its
     *                                    windows, TermsTimelineFactory::cancellation()'s $meta),
     *                                    cancel_lines / payment_lines (prose fallback)
     * @return array<string, mixed> empty when the line is not a travel booking
     */
    public function build(
        array $line,
        string $cartId = '',
        ?HotelSeoData $hotel = null,
        array $imagePair = [],
        array $terms = [],
    ): array {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        if (empty($extra['travel_booking'])) {
            return [];
        }

        $deposit = DepositCartLine::amounts(['extra' => $extra]);
        // What the stay costs: a deposit line charges the deposit, the full
        // price rides on the plan. Both are primary-currency amounts.
        $stayTotal = $deposit !== [] ? $deposit['full'] : TypeCoerce::toFloat($line['price'] ?? 0);
        $nights = self::nights($extra);
        $perNight = BookingSidebarFactory::perNight($this->money->toDisplay($stayTotal), $nights);

        $roomsData = self::rows($extra['rooms_data'] ?? null);
        $guests = self::guests($extra['guests_data'] ?? null, TypeCoerce::toString($extra['check_in'] ?? ''));
        [$adults, $children] = self::occupancy($extra, $roomsData);
        $childrenAges = self::childrenAges($extra['children_ages'] ?? null);
        if ($children === 0 && $childrenAges !== '') {
            // eurosite lines carry the ages but no count.
            $children = count(explode(', ', $childrenAges));
        }
        $numRooms = max(1, TypeCoerce::toInt($extra['num_rooms'] ?? 1), count($roomsData));
        $room = self::splitCode(self::firstString($extra, ['room_type_display', 'room_name', 'room_id']));
        $roomNames = array_map(
            static fn (array $r): array => ['room_name' => self::splitCode(self::firstString($r, self::ROOM_NAME_KEYS))['name']],
            $roomsData,
        );

        $timelineInput = self::termsInput($terms);
        $timeline = new TermsTimelineFactory($this->money, $this->today, $this->dateFormat);
        $cancellation = $timeline->cancellation($timelineInput['cancel_windows'], $stayTotal, $nights, $timelineInput['cancel_meta']);
        $paymentSteps = $timeline->payment($timelineInput['payment_rows'], $stayTotal);

        $leadGuest = '';
        foreach ($guests as $guest) {
            if ($guest['is_holder']) {
                $leadGuest = $guest['name'];
                break;
            }
        }
        if ($leadGuest === '') {
            $leadGuest = $guests[0]['name'] ?? trim(TypeCoerce::toString($extra['holder_name'] ?? ''));
        }

        return [
            'hotel' => $this->hotel($line, $extra, $hotel, $imagePair),
            'check_in' => $this->date($extra['check_in'] ?? null),
            'check_out' => $this->date($extra['check_out'] ?? null),
            'show_weekday' => !DateHelper::formatHasWeekday($this->dateFormat),
            'nights' => $nights,
            // What the stay costs (the full price on a deposit line).
            'price' => $stayTotal > 0 ? $this->money->format($stayTotal) : '',
            'per_night' => $perNight !== null ? $this->money->formatDisplay($perNight) : '',
            'rooms' => $numRooms,
            'adults' => $adults,
            'children' => $children,
            'children_ages' => $childrenAges,
            'room' => $room,
            'room_lines' => BookingSidebarFactory::roomLines($roomNames, $room['name']),
            'board' => self::splitCode(self::firstString($extra, ['board_name', 'board_id']))['name'],
            'room_list' => $numRooms > 1 ? $this->roomList($roomsData, $guests) : [],
            'guests' => $guests,
            'guest_count' => count($guests),
            'lead_guest' => $leadGuest,
            'cancel' => self::cancelSummary($cancellation),
            // booking_terms_timeline.tpl's input, every key it reads present.
            'terms' => [
                'cancel_steps' => $cancellation['steps'],
                // The hour a deadline day ends, when the provider gave it: the note under the steps
                'cancel_cutoff' => $cancellation['steps'] !== [] ? $cancellation['cutoff'] : '',
                'payment_steps' => $paymentSteps,
                // Prose only when the provider's terms produced no timeline.
                'cancel_lines' => $cancellation['steps'] === [] ? $timelineInput['cancel_lines'] : [],
                'cancel_free_until' => '',
                'cancel_full_amount' => '',
                'payment_lines' => $paymentSteps === [] ? $timelineInput['payment_lines'] : [],
                'payment_lines_html' => $paymentSteps === []
                    ? array_map(BookingSidebarFactory::emphasizePercentages(...), $timelineInput['payment_lines'])
                    : [],
            ],
            'has_terms' => $cancellation['steps'] !== [] || $paymentSteps !== []
                || $timelineInput['cancel_lines'] !== [] || $timelineInput['payment_lines'] !== [],
            'deposit' => $deposit !== [] ? $this->deposit($deposit) : [],
            'price_change' => $this->priceChange($extra),
            'edit_url' => self::editUrl($extra, $cartId),
        ];
    }

    /**
     * The line as the card reads it. The checkout's product list (CS-Cart's
     * cart_products: name, price, photo) reaches the card's hook without
     * the cart line's extra, where the booking is; the cart line of the same
     * cart id (cart.products) holds it. A row that already carries a
     * booking is kept as it is, and so is one whose cart line is another
     * product's.
     *
     * @param array<string, mixed> $line the row a template hands the card
     * @param array<array-key, mixed> $cartLines cart.products, keyed by cart id
     * @return array<string, mixed>
     */
    public static function withCartExtra(array $line, string $cartId, array $cartLines): array
    {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        if (!empty($extra['travel_booking']) || $cartId === '') {
            return $line;
        }
        $stored = $cartLines[$cartId] ?? null;
        $stored = is_array($stored) ? $stored : [];
        $storedExtra = TypeCoerce::toStringMap($stored['extra'] ?? null);
        if (empty($storedExtra['travel_booking'])
            || TypeCoerce::toInt($stored['product_id'] ?? 0) !== TypeCoerce::toInt($line['product_id'] ?? 0)) {
            return $line;
        }
        $line['extra'] = $storedExtra + $extra;

        return $line;
    }

    /**
     * "Double Room (DBL 2+0 DELUXE NO BALCONY)" → name "Double Room", code
     * "DBL 2+0 DELUXE NO BALCONY". A value without a trailing parenthesis,
     * or whose parenthesis only repeats the name, is all name.
     *
     * @return array{name: string, code: string}
     */
    public static function splitCode(string $value): array
    {
        $value = trim($value);
        if (preg_match('/^(.*\S)\s*\(([^()]+)\)$/u', $value, $m) !== 1) {
            return ['name' => $value, 'code' => ''];
        }
        $name = trim($m[1]);
        $code = trim($m[2]);
        if (mb_strtolower($code, 'UTF-8') === mb_strtolower($name, 'UTF-8')) {
            $code = '';
        }

        return ['name' => $name, 'code' => $code];
    }

    /**
     * The edit-guests link as `dispatch?query` (the template applies fn_url).
     * sphinx lines say so in travel_provider; every other line with a booking
     * id is novoton's (eurosite lines carry none, so they get no link).
     *
     * @param array<string, mixed> $extra
     */
    public static function editUrl(array $extra, string $cartId): string
    {
        $bookingId = TypeCoerce::toInt($extra['travel_booking_id'] ?? 0);
        if ($bookingId <= 0) {
            $bookingId = TypeCoerce::toInt($extra['novoton_booking_id'] ?? 0);
        }
        if ($bookingId <= 0) {
            return '';
        }
        $dispatch = TypeCoerce::toString($extra['travel_provider'] ?? '') === 'sphinx'
            ? 'sphinx_booking.edit_booking'
            : 'novoton_booking.edit_booking';

        return $dispatch . '?' . http_build_query(['booking_id' => $bookingId, 'cart_id' => $cartId]);
    }

    /**
     * The cancellation headline of the card, from the timeline: free until a
     * date (and what applies after it), or what cancelling costs today.
     *
     * @param array{steps: list<array<string, mixed>>, free_until: string, full_charge_now: bool} $cancellation
     * @return array{state: string, free_until: string, now: array<string, mixed>, then: array<string, mixed>}
     */
    public static function cancelSummary(array $cancellation): array
    {
        $steps = $cancellation['steps'];
        $currentIndex = null;
        foreach ($steps as $i => $step) {
            if (($step['is_current'] ?? false) === true) {
                $currentIndex = $i;
                break;
            }
        }
        $summary = ['state' => '', 'free_until' => '', 'now' => [], 'then' => []];
        if ($currentIndex === null) {
            return $summary;
        }
        $current = $steps[$currentIndex];
        $next = $steps[$currentIndex + 1] ?? [];
        if ($cancellation['free_until'] !== '') {
            $summary['state'] = self::CANCEL_FREE;
            $summary['free_until'] = $cancellation['free_until'];
            $summary['then'] = $next !== [] && ($next['is_no_show'] ?? false) !== true ? $next : [];

            return $summary;
        }
        $kind = TypeCoerce::toString($current['kind'] ?? '');
        if ($kind === TermsTimelineFactory::KIND_FULL || $cancellation['full_charge_now']) {
            $summary['state'] = self::CANCEL_FULL;
            $summary['now'] = $current;
        } elseif ($kind === TermsTimelineFactory::KIND_PARTIAL) {
            $summary['state'] = self::CANCEL_PARTIAL;
            $summary['now'] = $current;
        }

        return $summary;
    }

    /**
     * Guests from guests_data (JSON or array; keyed "room1_adult_1" or a
     * list), in the order entered. The name is the provider's own display
     * name, else "last first", else empty (the template numbers it). The
     * title is the guest's code (Services\GuestTitle; '' when none), for the
     * displays that print it before the name in their own language. The age
     * is self::guestAge(): a child's, or anyone's with a date of birth.
     *
     * @param string $checkIn the stay's check-in (Y-m-d), the day ages are counted on
     * @return list<array{name: string, is_holder: bool, is_child: bool, age: int, room: int, title: string}>
     */
    public static function guests(mixed $guestsData, string $checkIn = ''): array
    {
        if (is_string($guestsData)) {
            $guestsData = json_decode($guestsData, true);
        }
        if (!is_array($guestsData)) {
            return [];
        }
        $out = [];
        foreach ($guestsData as $guest) {
            if (!is_array($guest)) {
                continue;
            }
            $g = TypeCoerce::toStringMap($guest);
            // display_name: the order's formatted "Last, First" (travel_core
            // get_order_info); name: what the provider stored.
            $name = trim(TypeCoerce::toString($g['display_name'] ?? ''));
            if ($name === '') {
                $name = trim(TypeCoerce::toString($g['name'] ?? ''));
            }
            if ($name === '') {
                $name = trim(TypeCoerce::toString($g['last_name'] ?? '') . ' ' . TypeCoerce::toString($g['first_name'] ?? ''));
            }
            $out[] = [
                'name' => $name,
                'is_holder' => !empty($g['is_holder']),
                'is_child' => strtolower(TypeCoerce::toString($g['type'] ?? '')) === 'child',
                'age' => self::guestAge($g, $checkIn),
                'room' => max(0, TypeCoerce::toInt($g['room'] ?? 0)),
                'title' => GuestTitle::ofGuest($g),
            ];
        }

        return $out;
    }

    /**
     * A guest's age to show, 0 when there is none to trust: with a date of
     * birth (birthday, dob or birth_date: Y-m-d, d/m/Y, d.m.Y or d-m-Y), the
     * age on the check-in day (else the stored age); without one, only a
     * child's stored age — an adult's is a stand-in the booking form sends
     * when no date was given (novoton: 30), never a real age.
     *
     * @param array<string, mixed> $guest
     */
    public static function guestAge(array $guest, string $checkIn = ''): int
    {
        $stored = TypeCoerce::toInt($guest['age'] ?? 0);
        $born = self::birthDateOf($guest);
        if ($born === null) {
            return $stored > 0 && $stored < 18 ? $stored : 0;
        }
        $day = substr(trim($checkIn), 0, 10); // a DATETIME column's date
        $stay = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if ($stay === false || $stay->format('Y-m-d') !== $day) {
            return max(0, $stored);
        }

        return $born > $stay ? 0 : $born->diff($stay)->y;
    }

    /**
     * @param array<string, mixed> $guest
     */
    private static function birthDateOf(array $guest): ?\DateTimeImmutable
    {
        foreach (['birthday', 'dob', 'birth_date'] as $key) {
            $date = self::birthDate(TypeCoerce::toString($guest[$key] ?? ''));
            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    private static function birthDate(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        foreach (['!Y-m-d', '!d/m/Y', '!d.m.Y', '!d-m-Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && $date->format(ltrim($format, '!')) === $value) {
                return $date;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $line
     * @param array<string, mixed> $extra
     * @param array<string, mixed> $imagePair
     * @return array{name: string, stars: int, location: string, copy_text: string, map_url: string, image_pair: array<string, mixed>, product_id: int}
     */
    private function hotel(array $line, array $extra, ?HotelSeoData $hotel, array $imagePair): array
    {
        // The name the guest chose it by: the product's, as on the hotel page.
        // The booked name is the supplier's own ("ADMIRAL") and goes to the
        // supplier only.
        $name = self::plainName($line['product'] ?? null);
        if ($name === '' && $hotel !== null) {
            $name = trim($hotel->name);
        }
        if ($name === '') {
            $name = trim(TypeCoerce::toString($extra['hotel_name'] ?? ''));
        }

        // Shown in destination style ("city, region, country"): a street
        // address is too long for a sidebar card. Copied with the street.
        $place = $this->place($name, $hotel, $hotel?->city, $hotel?->region, $hotel?->country);
        $location = HotelLocationLine::build($place);
        if ($location === '') {
            // novoton's cart lines carry the destination themselves.
            $place = $this->place(
                $name,
                $hotel,
                TypeCoerce::toString($extra['hotel_city'] ?? ''),
                TypeCoerce::toString($extra['hotel_region'] ?? ''),
                TypeCoerce::toString($extra['hotel_country'] ?? ''),
            );
            $location = HotelLocationLine::build($place);
        }
        $address = $hotel !== null ? HotelLocationLine::build($hotel) : '';
        if ($address === '') {
            $address = $location;
        }

        return [
            'name' => $name,
            'stars' => $hotel !== null ? min(5, max(0, $hotel->classification ?? 0)) : 0,
            'location' => $location,
            // What a click on the address copies: a map finds the hotel by its
            // name in front of the address, not only the resort.
            'copy_text' => $location !== '' ? HotelLocationLine::withName($name, $address) : '',
            'map_url' => $location !== '' ? (string) HotelMapUrl::build($place, $address) : '',
            'image_pair' => $imagePair,
            'product_id' => max(0, TypeCoerce::toInt($line['product_id'] ?? 0)),
        ];
    }

    /** The hotel under the name shown, at a destination and without its street. */
    private function place(string $name, ?HotelSeoData $hotel, ?string $city, ?string $region, ?string $country): HotelSeoData
    {
        return new HotelSeoData(
            hotelId: $hotel->hotelId ?? '',
            providerName: $hotel->providerName ?? '',
            name: $name,
            city: $city,
            region: $region,
            country: $country,
            latitude: $hotel?->latitude,
            longitude: $hotel?->longitude,
        );
    }

    /**
     * A product's name as plain text: names are kept with their entities
     * ("Hotel &amp; Spa") and may hold markup.
     */
    public static function plainName(mixed $product): string
    {
        return trim(html_entity_decode(strip_tags(TypeCoerce::toString($product)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array{date: string, weekday: string} */
    private function date(mixed $value): array
    {
        $raw = TypeCoerce::toString($value);
        $ts = DateHelper::toTimestamp($raw);
        if ($ts === null) {
            return ['date' => $raw, 'weekday' => ''];
        }

        return [
            'date' => DateHelper::formatWith($ts, $this->dateFormat),
            'weekday' => DateHelper::formatWith($ts, '%A'),
        ];
    }

    /**
     * Rooms of a multi-room booking, each with its own guests.
     *
     * @param list<array<string, mixed>> $roomsData
     * @param list<array{name: string, is_holder: bool, is_child: bool, age: int, room: int}> $guests
     * @return list<array<string, mixed>>
     */
    private function roomList(array $roomsData, array $guests): array
    {
        // Guests saved without a room number belong to the first room
        // rather than to none.
        if ($guests !== [] && max(array_column($guests, 'room')) === 0) {
            $guests = array_map(static fn (array $g): array => ['room' => 1] + $g, $guests);
        }
        $out = [];
        foreach ($roomsData as $i => $room) {
            $number = $i + 1;
            $split = self::splitCode(self::firstString($room, self::ROOM_NAME_KEYS));
            $price = TypeCoerce::toFloat($room['price'] ?? 0);
            // sphinx hotels: children_ages; novoton: children_ages_str;
            // eurosite and sphinx circuits: childrenAges (a list).
            $ages = self::childrenAges(match (true) {
                is_array($room['children_ages'] ?? null) => $room['children_ages'],
                is_array($room['childrenAges'] ?? null) => $room['childrenAges'],
                default => self::firstString($room, ['children_ages', 'children_ages_str']),
            });
            $children = TypeCoerce::toInt($room['children'] ?? 0);
            if ($children === 0 && $ages !== '') {
                $children = count(explode(', ', $ages));
            }
            $out[] = [
                'number' => $number,
                'name' => $split['name'],
                'code' => $split['code'],
                'price' => $price > 0 ? $this->money->format($price) : '',
                'adults' => TypeCoerce::toInt($room['adults'] ?? 0),
                'children' => $children,
                'children_ages' => $ages,
                'board' => self::splitCode(self::firstString($room, ['board_name', 'board_id']))['name'],
                'guests' => array_values(array_filter(
                    $guests,
                    static fn (array $g): bool => $g['room'] === $number,
                )),
            ];
        }

        return $out;
    }

    /**
     * @param array{ratio: float, balance_due: string, full: float, deposit: float, balance: float} $amounts
     * @return array{full: string, deposit: string, balance: string, balance_due: string, percent: int}
     */
    private function deposit(array $amounts): array
    {
        $due = DateHelper::toTimestamp($amounts['balance_due']);

        return [
            'full' => $this->money->format($amounts['full']),
            'deposit' => $this->money->format($amounts['deposit']),
            'balance' => $this->money->format($amounts['balance']),
            'balance_due' => $due !== null ? DateHelper::formatWith($due, $this->dateFormat) : '',
            'percent' => $amounts['full'] > 0
                ? (int) round(min(100.0, max(0.0, $amounts['deposit'] / $amounts['full'] * 100)))
                : 0,
        ];
    }

    /**
     * The pre-order verifier's correction: both providers write
     * extra.price_before_correction next to the new extra.total_price.
     *
     * @param array<string, mixed> $extra
     * @return array{old: string, new: string, up: bool}|array{}
     */
    private function priceChange(array $extra): array
    {
        $old = TypeCoerce::toFloat($extra['price_before_correction'] ?? 0);
        $new = TypeCoerce::toFloat($extra['total_price'] ?? 0);
        if ($old <= 0 || abs($old - $new) < 0.005) {
            return [];
        }

        return [
            'old' => $this->money->format($old),
            'new' => $this->money->format($new),
            'up' => $new > $old,
        ];
    }

    /**
     * @param array<string, mixed> $terms
     * @return array{cancel_windows: list<array<string, mixed>>, cancel_meta: array{cutoff?: string, check_in?: string, night_shares?: list<float>}, payment_rows: list<array<string, mixed>>, cancel_lines: list<string>, payment_lines: list<string>}
     */
    private static function termsInput(array $terms): array
    {
        $lines = static fn (mixed $v): array => array_values(array_filter(
            array_map('trim', TypeCoerce::toStringList($v)),
            static fn (string $l): bool => $l !== '',
        ));

        return [
            'cancel_windows' => TypeCoerce::toRowList($terms['cancel_windows'] ?? null),
            'cancel_meta' => self::cancelMeta($terms['cancel_meta'] ?? null),
            'payment_rows' => TypeCoerce::toRowList($terms['payment_rows'] ?? null),
            'cancel_lines' => $lines($terms['cancel_lines'] ?? null),
            'payment_lines' => $lines($terms['payment_lines'] ?? null),
        ];
    }

    /**
     * What the provider knows of the stay beyond its cancellation windows
     * (TermsTimelineFactory::cancellation()'s $meta), as its hook handed it:
     * the hour a deadline day ends ("23:59"), the arrival, each night's
     * share of the price. A value that is not one of these is left out.
     *
     * @return array{cutoff?: string, check_in?: string, night_shares?: list<float>}
     */
    private static function cancelMeta(mixed $value): array
    {
        $meta = TypeCoerce::toArrayMap($value);
        $out = [];
        $cutoff = trim(TypeCoerce::toString($meta['cutoff'] ?? ''));
        if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $cutoff) === 1) {
            $out['cutoff'] = $cutoff;
        }
        $checkIn = trim(TypeCoerce::toString($meta['check_in'] ?? ''));
        if ($checkIn !== '') {
            $out['check_in'] = $checkIn;
        }
        $shares = [];
        foreach (TypeCoerce::toList($meta['night_shares'] ?? null) as $share) {
            if (!is_numeric($share) || (float) $share < 0 || (float) $share > 1) {
                $shares = [];
                break;
            }
            $shares[] = (float) $share;
        }
        if ($shares !== []) {
            $out['night_shares'] = $shares;
        }

        return $out;
    }

    /** @param array<string, mixed> $extra */
    private static function nights(array $extra): int
    {
        $nights = TypeCoerce::toInt($extra['nights'] ?? 0);
        if ($nights > 0) {
            return $nights;
        }

        return DateHelper::calculateNights(
            TypeCoerce::toString($extra['check_in'] ?? ''),
            TypeCoerce::toString($extra['check_out'] ?? ''),
        );
    }

    /**
     * Adults / children across every room, else the line's own counts.
     *
     * @param array<string, mixed> $extra
     * @param list<array<string, mixed>> $roomsData
     * @return array{0: int, 1: int}
     */
    private static function occupancy(array $extra, array $roomsData): array
    {
        if ($roomsData !== []) {
            $o = BookingSidebarFactory::occupancy($roomsData);
            if ($o['adults'] > 0) {
                return [$o['adults'], $o['children']];
            }
        }

        return [TypeCoerce::toInt($extra['adults'] ?? 0), TypeCoerce::toInt($extra['children'] ?? 0)];
    }

    /** "7,5" / [7, 5] / "7, 5 years old" → "7, 5" (ages only). */
    private static function childrenAges(mixed $value): string
    {
        $parts = is_array($value) ? TypeCoerce::toStringList($value) : explode(',', TypeCoerce::toString($value));
        $ages = [];
        foreach ($parts as $part) {
            if (preg_match('/\d+/', $part, $m) === 1) {
                $ages[] = $m[0];
            }
        }

        return implode(', ', $ages);
    }

    /**
     * rooms_data arrives as a JSON string (sphinx, eurosite) or an array.
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return TypeCoerce::toRowList($value);
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $keys
     */
    private static function firstString(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim(TypeCoerce::toString($row[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}
