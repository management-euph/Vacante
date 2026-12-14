<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Results;

/**
 * The rooms of an offer for several rooms, when the supplier prices the
 * whole party at once (Sphinx, Eurosite): one offer books every room
 * searched, one price for all. The Design A results give each such
 * combination one card (RateOffer::$roomLines), its options one per meal
 * plan, and say under its name which room is for whom.
 *
 * @phpstan-type Line array{name: string, adults: int, children: int}
 */
final class RoomSet
{
    /**
     * The card's name: each room type once, in the order searched, with how
     * many when more than one ("2 × Double Room + Family Room").
     *
     * @param list<Line> $lines
     */
    public static function name(array $lines): string
    {
        $counts = [];
        foreach ($lines as $line) {
            $name = trim($line['name']);
            if ($name !== '') {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }
        $parts = [];
        foreach ($counts as $name => $count) {
            $parts[] = $count > 1 ? $count . ' × ' . $name : (string) $name;
        }

        return implode(' + ', $parts);
    }

    /**
     * What puts two offers on one card: the same rooms for the same rooms
     * searched (Camera 1 a double, Camera 2 a family room is not the other
     * way round).
     *
     * @param list<Line> $lines
     */
    public static function key(array $lines): string
    {
        return 'set|' . implode('|', array_map(static fn (array $line): string => mb_strtolower(trim($line['name'])), $lines));
    }
}
