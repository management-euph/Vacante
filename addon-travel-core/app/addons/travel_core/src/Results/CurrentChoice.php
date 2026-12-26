<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Results;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\BookingChange;
use Tygh\Addons\TravelCore\Services\DepositCartLine;
use Tygh\Addons\TravelCore\ViewModels\CartBookingCardFactory;

/**
 * The room a guest has now, among the hotel page's results, while they
 * change the booking in their cart (Services\BookingChange): its card says
 * "Chosen now", in place of the button when booking it again would change
 * nothing.
 *
 * mark() works on a finished RoomResultsBuilder view and adds, on every
 * option and room:
 *  - current: this is what the cart holds;
 *  - current_same: and at the same price, so there is nothing to choose.
 * The option is also the one its room opens on, and its room is never
 * behind "see all".
 *
 * The room and the meal are compared by what the guest reads, because the
 * providers' own ids are not the same on a cart line and in a search. When
 * two options fit (one room and meal sold on two terms), the price tells
 * them apart; when nothing does, no option is marked. A booking of several
 * rooms is not marked: its results are chosen room by room.
 *
 * Pure: arrays in, arrays out.
 */
final class CurrentChoice
{
    /** Two prices closer than this are the same price. */
    private const float SAME_PRICE = 0.01;

    /**
     * @param array<string, mixed> $view RoomResultsBuilder::build()
     * @param array<string, mixed> $line the cart line being changed
     * @param array<string, mixed> $search what was searched: product_id, check_in, check_out,
     *                                     adults, children_ages ("7,5" or a list), rooms
     * @return array<string, mixed> the view, marked
     */
    public static function mark(array $view, array $line, array $search): array
    {
        $rooms = TypeCoerce::toRowList($view['rooms'] ?? null);
        if ($rooms === [] || !self::sameSearch($line, $search)) {
            return $view;
        }
        $found = self::find($rooms, $line);
        if ($found === null) {
            return $view;
        }

        foreach ($rooms as $r => $room) {
            $options = TypeCoerce::toRowList($room['options'] ?? null);
            $here = $r === $found['room'];
            foreach ($options as $o => $option) {
                $current = $here && $o === $found['option'];
                $option['current'] = $current;
                $option['current_same'] = $current && $found['same_price'];
                if ($here) {
                    $option['chosen'] = $current;
                }
                $options[$o] = $option;
            }
            $room['options'] = $options;
            $room['current'] = $here;
            if ($here) {
                $room['chosen'] = $found['option'];
                $room['more'] = false;
            }
            $rooms[$r] = $room;
        }
        $view['rooms'] = $rooms;
        $view['more'] = RoomResultsBuilder::moreHint($rooms);

        return $view;
    }

    /**
     * The same hotel, dates and guests, one room.
     *
     * @param array<string, mixed> $line
     * @param array<string, mixed> $search
     */
    private static function sameSearch(array $line, array $search): bool
    {
        if (BookingChange::kindOf($line) !== BookingChange::KIND_HOTEL) {
            return false;
        }
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        $guests = BookingChange::guestParams($extra);

        return TypeCoerce::toInt($line['product_id'] ?? 0) === TypeCoerce::toInt($search['product_id'] ?? 0)
            && TypeCoerce::toString($extra['check_in'] ?? '') === TypeCoerce::toString($search['check_in'] ?? '')
            && TypeCoerce::toString($extra['check_out'] ?? '') === TypeCoerce::toString($search['check_out'] ?? '')
            && $guests['rooms'] === '1'
            && TypeCoerce::toInt($search['rooms'] ?? 1) === 1
            && $guests['adults'] === TypeCoerce::toString($search['adults'] ?? '')
            && self::ages($guests['children_ages']) === self::ages($search['children_ages'] ?? '');
    }

    /**
     * @param list<array<string, mixed>> $rooms
     * @param array<string, mixed> $line
     * @return array{room: int, option: int, same_price: bool}|null
     */
    private static function find(array $rooms, array $line): ?array
    {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        $board = self::plain(CartBookingCardFactory::splitCode(TypeCoerce::toString($extra['board_name'] ?? ''))['name']);
        $deposit = DepositCartLine::amounts($line);
        $price = $deposit !== [] ? $deposit['full'] : TypeCoerce::toFloat($line['price'] ?? 0);

        $both = [];
        $byMeal = [];
        $byPrice = [];
        foreach ($rooms as $r => $room) {
            if (!self::sameRoom($room, $extra)) {
                continue;
            }
            foreach (TypeCoerce::toRowList($room['options'] ?? null) as $o => $option) {
                $meal = self::plain(CartBookingCardFactory::splitCode(TypeCoerce::toString($option['meal'] ?? ''))['name']);
                $samePrice = abs(TypeCoerce::toFloat($option['amount'] ?? 0) - $price) < self::SAME_PRICE;
                $match = ['room' => $r, 'option' => $o, 'same_price' => $samePrice];
                if ($meal === $board) {
                    $byMeal[] = $match;
                }
                if ($samePrice) {
                    $byPrice[] = $match;
                }
                if ($meal === $board && $samePrice) {
                    $both[] = $match;
                }
            }
        }
        if ($both !== []) {
            // Two terms at one price: the line does not say which was booked.
            return count($both) === 1 ? $both[0] : null;
        }
        // The price moved since, or the meal is named otherwise (another language).
        if (count($byMeal) === 1) {
            return $byMeal[0];
        }

        return $byMeal === [] && count($byPrice) === 1 ? $byPrice[0] : null;
    }

    /**
     * By the supplier's room code when both sides show one, else by name.
     *
     * @param array<string, mixed> $room a RoomView
     * @param array<string, mixed> $extra
     */
    private static function sameRoom(array $room, array $extra): bool
    {
        $shown = TypeCoerce::toString($extra['room_type_display'] ?? '') ?: TypeCoerce::toString($extra['room_name'] ?? '');
        $booked = CartBookingCardFactory::splitCode($shown);
        $code = self::plain(TypeCoerce::toString($room['code'] ?? ''));
        if ($code !== '' && $booked['code'] !== '') {
            return $code === self::plain($booked['code']);
        }
        $names = array_filter([
            // Without a code on the card, brackets are part of the name: they
            // tell "Double room (Sea View)" from "Double room".
            self::plain($code !== '' ? $booked['name'] : $shown),
            self::plain(TypeCoerce::toString($extra['room_name'] ?? '')),
            self::plain(TypeCoerce::toString($extra['room_id'] ?? '')),
        ], static fn (string $name): bool => $name !== '');

        return array_intersect($names, [
            self::plain(TypeCoerce::toString($room['name'] ?? '')),
            self::plain(TypeCoerce::toString($room['title'] ?? '')),
            $code,
        ]) !== [];
    }

    /** A name as it is compared: one case, one kind of space, "+" however it was written. */
    private static function plain(string $value): string
    {
        $value = str_ireplace('%2b', '+', $value);

        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($value, 'UTF-8')));
    }

    /**
     * @return list<int>
     */
    private static function ages(mixed $value): array
    {
        $ages = array_map(intval(...), BookingChange::ages($value));
        sort($ages);

        return $ages;
    }
}
