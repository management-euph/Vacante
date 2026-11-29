<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * A guest's title: the select that opens each guest row on every provider's
 * booking form (components/booking_guest_room_body.tpl). An adult picks
 * Mr, Mrs, Ms or Miss ("Apelativ"), a child boy or girl ("Sex copil").
 *
 * Stored as a code no language owns, so a booking made in Romanian reads
 * right in the English admin, and each supplier gets what it asks for from
 * the code: Sphinx a sex (gender()), Eurosite its TGender.
 *
 * Romanian has one word for three of the codes ("Dna." is Mrs, Ms and
 * Miss), so options() offers one "Dna." there. Its value is the code the
 * guest already has, when they have one of the three: editing an English
 * booking in Romanian keeps a Mrs a Mrs.
 *
 * Pure: the translator (CS-Cart's __()) is handed in. The templates' faces
 * are fn_travel_core_guest_title_options() / _label() (functions/guest_title.php).
 */
final class GuestTitle
{
    /** An adult's codes, in the order the select offers them. */
    public const array ADULT = ['mr', 'mrs', 'ms', 'miss'];

    /** A child's codes, in the order the select offers them. */
    public const array CHILD = ['boy', 'girl'];

    /** Each code's label while a language has none of its own (an unseeded key). */
    private const array ENGLISH = [
        'mr' => 'Mr',
        'mrs' => 'Mrs',
        'ms' => 'Ms',
        'miss' => 'Miss',
        'boy' => 'Master',
        'girl' => 'Miss',
    ];

    /** The code one label for several is offered as, when the guest has none of them. */
    private const string PREFERRED = 'ms';

    /**
     * The codes of a guest type, in offer order: 'child' a child's,
     * anything else an adult's.
     *
     * @return list<string>
     */
    public static function codes(string $type): array
    {
        return $type === 'child' ? self::CHILD : self::ADULT;
    }

    /** A posted or stored title as a code of the type, '' when it is none of them. */
    public static function normalize(mixed $raw, string $type): string
    {
        $code = strtolower(TypeCoerce::toString($raw));

        return in_array($code, self::codes($type), true) ? $code : '';
    }

    /** The sex a code says, as Sphinx takes it: 'm' or 'f', '' for no code. */
    public static function gender(string $code): string
    {
        return match ($code) {
            'mr', 'boy' => 'm',
            'mrs', 'ms', 'miss', 'girl' => 'f',
            default => '',
        };
    }

    /**
     * A booking stored before titles: its gender read back as a title.
     * Sphinx stored m/f, Eurosite B/F, and C for every child (no sex: '').
     */
    public static function fromGender(string $gender, string $type): string
    {
        $child = $type === 'child';

        return match (trim($gender)) {
            'm', 'M', 'B' => $child ? 'boy' : 'mr',
            'f', 'F' => $child ? 'girl' : 'ms',
            default => '',
        };
    }

    /** The language key of a code's label ("travel_core.guest_title_mrs"). */
    public static function langKey(string $code): string
    {
        return 'travel_core.guest_title_' . $code;
    }

    /**
     * One code's label in the language $label speaks, English while that
     * language has none; '' for a code that is none.
     *
     * @param \Closure(string): string $label translates a language key (CS-Cart's __())
     */
    public static function label(string $code, \Closure $label): string
    {
        if (!isset(self::ENGLISH[$code])) {
            return '';
        }
        $text = TypeCoerce::toString($label(self::langKey($code)));

        // CS-Cart answers a key it does not have with the key itself
        // ("_travel_core.guest_title_mr").
        return $text === '' || str_starts_with($text, '_') ? self::ENGLISH[$code] : $text;
    }

    /**
     * The select's options for a guest type, value => label, in offer order.
     *
     * Codes a language labels alike (trimmed, any case) are one option. Its
     * value is $current when that is one of them (editing keeps what the
     * guest chose), else 'ms' when it is one of them, else the first:
     * Romanian gives ['mr' => 'Dl.', 'ms' => 'Dna.'].
     *
     * @param \Closure(string): string $label translates a language key (CS-Cart's __())
     * @return array<string, string>
     */
    public static function options(string $type, string $current, \Closure $label): array
    {
        $labels = [];
        $groups = [];
        foreach (self::codes($type) as $code) {
            $labels[$code] = self::label($code, $label);
            $groups[mb_strtolower($labels[$code])][] = $code;
        }

        $options = [];
        foreach ($groups as $codes) {
            $value = match (true) {
                in_array($current, $codes, true) => $current,
                in_array(self::PREFERRED, $codes, true) => self::PREFERRED,
                default => $codes[0],
            };
            $options[$value] = $labels[$value];
        }

        return $options;
    }

    /**
     * Which codes a guest takes: a child's when its key ("room1_child_2"),
     * its type or its card (is_child) says child, else an adult's.
     *
     * @param array<array-key, mixed> $guest
     */
    public static function typeOf(int|string $key, array $guest): string
    {
        $child = str_contains((string) $key, 'child')
            || strtolower(TypeCoerce::toString($guest['type'] ?? '')) === 'child'
            || ($guest['is_child'] ?? false) === true;

        return $child ? 'child' : 'adult';
    }

    /**
     * A stored guest's code: its title when valid for it, else the one its
     * gender reads back as (a booking from before titles), else ''.
     *
     * @param array<array-key, mixed> $guest
     */
    public static function ofGuest(array $guest, int|string $key = ''): string
    {
        $type = self::typeOf($key, $guest);
        $code = self::normalize($guest['title'] ?? '', $type);

        return $code !== '' ? $code : self::fromGender(TypeCoerce::toString($guest['gender'] ?? ''), $type);
    }
}
