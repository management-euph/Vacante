<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\ViewModels\BookingSidebarFactory;

/**
 * "Change your selection" on a booking that is already in the cart.
 *
 * The guest leaves the checkout for the hotel's page, with the dates and the
 * guests they had, and the booking stays in the cart until they choose
 * another. The session remembers which one is being changed (a marker; two
 * browser tabs can hold two); the next booking that reaches the cart takes
 * its place. Without that, a new choice joins the old one whenever their
 * cart lines differ: at another hotel, and on every eurosite booking (its
 * line has a number of its own). When it is not certain which booking the
 * guest meant, none leaves the cart (endedBy()).
 *
 * This class holds the rules: what the marker says and how long it counts,
 * the hotel page's search to go back to, and which line a new choice
 * replaces. functions/booking_change.php holds the session and the cart.
 *
 * Pure: works on cart-line arrays, the time is passed in.
 */
final class BookingChange
{
    public const string SESSION_KEY = 'travel_booking_change';

    /** Opens a change, with the line's cart_id; and ends it, back to the checkout. */
    public const string START = 'travel_change.start';
    public const string KEEP = 'travel_change.keep';

    /** Seconds a change stays open: a guest who comes back later adds a booking. */
    public const int MAX_AGE = 7200;

    public const string KIND_HOTEL = 'hotel';
    public const string KIND_PACKAGE = 'package';
    public const string KIND_CIRCUIT = 'circuit';

    /** Each provider's own booking number on its cart line, by provider. */
    private const array BOOKING_ID_KEYS = [
        'sphinx' => 'travel_booking_id',
        'novoton' => 'novoton_booking_id',
        'eurosite' => 'eurosite_booking_id',
    ];

    /**
     * The booking a cart line holds, as "provider:number"; '' when it holds
     * none. Two lines with the same one are the same booking.
     *
     * @param array<string, mixed> $line
     */
    public static function bookingOf(array $line): string
    {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        if (empty($extra['travel_booking'])) {
            return '';
        }
        foreach (self::BOOKING_ID_KEYS as $provider => $key) {
            $id = TypeCoerce::toInt($extra[$key] ?? 0);
            if ($id > 0) {
                return $provider . ':' . $id;
            }
        }

        return '';
    }

    /**
     * The marker for a line the guest wants to change; [] when the line is
     * no travel booking or has no product page to go back to.
     *
     * @param array<string, mixed> $line
     * @return array{cart_id: string, booking: string, started_at: int}|array{}
     */
    public static function mark(array $line, string $cartId, int $now): array
    {
        $booking = self::bookingOf($line);
        if ($booking === '' || $cartId === '' || TypeCoerce::toInt($line['product_id'] ?? 0) <= 0) {
            return [];
        }

        return ['cart_id' => $cartId, 'booking' => $booking, 'started_at' => $now];
    }

    /** The link that opens a change of this cart line, as `dispatch?query`. */
    public static function startUrl(string $cartId): string
    {
        return self::START . '?' . http_build_query(['cart_id' => $cartId]);
    }

    /**
     * The cart line a saved marker still speaks about: the marker is not too
     * old, and the cart still has that very booking on that line. [] else.
     *
     * @param array<array-key, mixed> $cartLines cart.products, keyed by cart id
     * @return array<string, mixed>
     */
    public static function lineOf(mixed $marker, array $cartLines, int $now): array
    {
        $marker = TypeCoerce::toStringMap($marker);
        $cartId = TypeCoerce::toString($marker['cart_id'] ?? '');
        $age = $now - TypeCoerce::toInt($marker['started_at'] ?? 0);
        if ($cartId === '' || $age < 0 || $age > self::MAX_AGE) {
            return [];
        }
        $line = TypeCoerce::toStringMap($cartLines[$cartId] ?? null);
        $booking = self::bookingOf($line);

        return $booking !== '' && $booking === TypeCoerce::toString($marker['booking'] ?? '') ? $line : [];
    }

    /**
     * What the line is: a hotel stay, a package or a circuit.
     *
     * @param array<string, mixed> $line
     */
    public static function kindOf(array $line): string
    {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);

        return match (strtolower(TypeCoerce::toString($extra['booking_type'] ?? ''))) {
            self::KIND_PACKAGE => self::KIND_PACKAGE,
            self::KIND_CIRCUIT => self::KIND_CIRCUIT,
            default => self::KIND_HOTEL,
        };
    }

    /**
     * The product page showing the search the line was booked from, as
     * `products.view?…` (BookingSidebarFactory::changeSelectionUrl); ''
     * without a product. The page reads its bar's choices from the address:
     * a hotel its dates, a package and a circuit the departure too, each of
     * them the guests of every room.
     *
     * @param array<string, mixed> $line
     */
    public static function returnUrl(array $line): string
    {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        $guests = self::guestParams($extra);
        $departure = [
            'departure_id' => TypeCoerce::toString($extra['departure_id'] ?? ''),
            'departure_date' => self::firstOf($extra, ['departure_date', 'check_in']),
        ];
        $transport = self::transport($extra);
        $params = match (true) {
            self::kindOf($line) === self::KIND_CIRCUIT => $departure + $guests,
            // Without a transport the page has the stay's own bar.
            self::kindOf($line) === self::KIND_PACKAGE && $transport !== '' => [
                'transport' => $transport,
                ...$departure,
                // As searched, when the line says it: the stay offered can be
                // a night shorter, and the bar does not have that length.
                'nights' => self::firstOf($extra, ['search_nights', 'nights']),
                ...$guests,
            ],
            default => [
                'check_in' => TypeCoerce::toString($extra['check_in'] ?? ''),
                'check_out' => TypeCoerce::toString($extra['check_out'] ?? ''),
                ...$guests,
            ],
        };

        return BookingSidebarFactory::changeSelectionUrl(TypeCoerce::toInt($line['product_id'] ?? 0), $params);
    }

    /**
     * The guests of a line as the product page's bars read them. A line can
     * keep the rooms as they were searched (travel_search_rooms): one Sphinx
     * offer for several rooms has a single row, with everybody in it.
     *
     * @param array<string, mixed> $extra
     * @return array{adults: string, children: string, children_ages: string, rooms: string, rooms_data: string}
     */
    public static function guestParams(array $extra): array
    {
        $rows = ($extra['travel_search_rooms'] ?? '') ?: ($extra['rooms_data'] ?? null);
        $rooms = TypeCoerce::toRowList(is_string($rows) ? json_decode($rows, true) : $rows);
        $count = max(1, TypeCoerce::toInt($extra['num_rooms'] ?? 1), count($rooms));
        $ages = self::ages($extra['children_ages'] ?? null);
        $adults = TypeCoerce::toInt($extra['adults'] ?? 0);
        $children = max(TypeCoerce::toInt($extra['children'] ?? 0), count($ages));

        $roomsData = BookingSidebarFactory::engineRoomsData($rooms);
        if ($roomsData === '' && $count === 1) {
            // The rows of a package name the room, not who stays in it: with
            // one room the booking's own totals say it.
            $roomsData = BookingSidebarFactory::engineRoomsData([
                ['adults' => $adults, 'children' => $children, 'childrenAges' => $ages],
            ]);
        }

        return [
            'adults' => (string) $adults,
            'children' => (string) $children,
            'children_ages' => implode(',', $ages),
            'rooms' => (string) $count,
            'rooms_data' => $roomsData,
        ];
    }

    /**
     * Which cart line a new choice replaces: the one being changed, when the
     * new booking is on another line; '' when they are the same line (the
     * new choice already took its place) or the line being changed is gone.
     *
     * @param array<array-key, mixed> $cartLines cart.products with the new line in it
     */
    public static function replacedLine(mixed $marker, array $cartLines, string $newCartId, int $now): string
    {
        $cartId = TypeCoerce::toString(TypeCoerce::toStringMap($marker)['cart_id'] ?? '');
        if ($cartId === $newCartId || self::lineOf($marker, $cartLines, $now) === []) {
            return '';
        }

        return $cartId;
    }

    /**
     * Whether a new choice on $newCartId ends the change the marker opened:
     * it is on the very line being changed, or that line is still there to
     * be replaced.
     *
     * @param array<array-key, mixed> $cartLines cart.products with the new line in it
     */
    public static function answers(mixed $marker, array $cartLines, string $newCartId, int $now): bool
    {
        $saved = TypeCoerce::toStringMap($marker);
        $age = $now - TypeCoerce::toInt($saved['started_at'] ?? 0);
        if ($newCartId === '' || !isset($cartLines[$newCartId]) || $age < 0 || $age > self::MAX_AGE) {
            return false;
        }

        return TypeCoerce::toString($saved['cart_id'] ?? '') === $newCartId
            || self::replacedLine($marker, $cartLines, $newCartId, $now) !== '';
    }

    /**
     * The open changes with one more, newest last. A booking has one. With
     * the marker go the other lines of the cart: a new choice that lands on
     * one of them has already cost the guest that booking (endedBy()).
     *
     * @param mixed $open the open changes, as saved in the session
     * @param array{cart_id: string, booking: string, started_at: int} $marker mark()
     * @param array<array-key, mixed> $cartLines cart.products
     * @return list<array<string, mixed>>
     */
    public static function opened(mixed $open, array $marker, array $cartLines): array
    {
        $others = array_values(array_diff(array_map(strval(...), array_keys($cartLines)), [$marker['cart_id']]));
        $rest = array_filter(
            TypeCoerce::toRowList($open),
            static fn (array $saved): bool => TypeCoerce::toString($saved['cart_id'] ?? '') !== $marker['cart_id'],
        );

        return [...array_values($rest), [...$marker, 'others' => $others]];
    }

    /**
     * The line being changed: of several, the one of the page's own product,
     * else the one opened last. [] when no change is open.
     *
     * @param mixed $open the open changes, as saved in the session
     * @param array<array-key, mixed> $cartLines cart.products
     * @return array<string, mixed>
     */
    public static function currentLine(mixed $open, array $cartLines, int $now, int $productId = 0): array
    {
        $lines = array_values(array_filter(array_map(
            static fn (array $marker): array => self::lineOf($marker, $cartLines, $now),
            TypeCoerce::toRowList($open),
        )));
        $here = self::ofProduct($lines, $productId);

        return ($here !== [] ? end($here) : end($lines)) ?: [];
    }

    /**
     * The change a new choice ends, as its marker; [] when it ends none, or
     * when it is not certain which: then the guest keeps every booking and
     * can take one out of the cart, where a wrong guess would lose one.
     *
     *  - the change of the very line the new choice is on;
     *  - else the one at the same hotel (its product);
     *  - else the only one open, unless the new choice took the place of
     *    another booking in the cart: one choice gives up one booking.
     *
     * @param mixed $open the open changes, as saved in the session
     * @param array<array-key, mixed> $cartLines cart.products with the new line in it
     * @return array<string, mixed>
     */
    public static function endedBy(mixed $open, array $cartLines, string $newCartId, int $now): array
    {
        $answered = [];
        $lines = [];
        foreach (TypeCoerce::toRowList($open) as $marker) {
            if (!self::answers($marker, $cartLines, $newCartId, $now)) {
                continue;
            }
            if (TypeCoerce::toString($marker['cart_id'] ?? '') === $newCartId) {
                return $marker;
            }
            $answered[] = $marker;
            $lines[] = self::lineOf($marker, $cartLines, $now);
        }
        $product = TypeCoerce::toInt(TypeCoerce::toStringMap($cartLines[$newCartId] ?? null)['product_id'] ?? 0);
        $here = array_keys(self::ofProduct($lines, $product));
        if ($here !== []) {
            return count($here) === 1 ? $answered[$here[0]] : [];
        }

        return count($answered) === 1 && !in_array($newCartId, TypeCoerce::toStringList($answered[0]['others'] ?? null), true)
            ? $answered[0]
            : [];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return array<int, array<string, mixed>> those of the product, under their own keys
     */
    private static function ofProduct(array $lines, int $productId): array
    {
        return array_filter(
            $lines,
            static fn (array $line): bool => $productId > 0 && TypeCoerce::toInt($line['product_id'] ?? 0) === $productId,
        );
    }

    /**
     * How the guests travel, in the words of the page's switch ("bus",
     * "flight"); '' for the accommodation alone.
     *
     * @param array<string, mixed> $extra
     */
    private static function transport(array $extra): string
    {
        $transport = strtolower(self::firstOf($extra, ['transport', 'transport_type']));

        return $transport === 'hotel-only' ? '' : $transport;
    }

    /**
     * "7,5" / [7, 5] / "7, 5 years old" → ["7", "5"].
     *
     * @return list<string>
     */
    public static function ages(mixed $value): array
    {
        $parts = is_array($value) ? TypeCoerce::toStringList($value) : explode(',', TypeCoerce::toString($value));
        $ages = [];
        foreach ($parts as $part) {
            if (preg_match('/\d+/', $part, $m) === 1) {
                $ages[] = $m[0];
            }
        }

        return $ages;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $keys
     */
    private static function firstOf(array $row, array $keys): string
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
