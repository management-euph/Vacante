<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Helpers;

/**
 * Novoton's Important note without the paragraphs it repeats.
 *
 * Some hotels carry the same note twice (Antik: "Changes of names and period
 * are not accepted. This is valid only for reservations with EB", on two
 * lines), so the room card, the room details, the hotel page and the cart
 * all showed it twice. Read once, where the note enters the store
 * (SearchService, RoomOfferRows).
 *
 * Paragraphs are split at line breaks, also the HTML ones Novoton sends as
 * text (<br />, <p>, escaped or not), and compared without tags, extra
 * spaces or case. The first copy stays, with the breaks around it; a later
 * copy goes with the break before it. A paragraph that is the same sentence
 * twice in a row on one line keeps one. Anything else, a similar paragraph
 * included, is left as it is, and a note without a repeat comes back
 * unchanged.
 */
final class NoteText
{
    /** Line breaks, as text or as the HTML Novoton sends (escaped or not). */
    private const string BREAKS = '/((?:\s*(?:\R|<br\s*\/?>|<\/?p>|&lt;br\s*\/?&gt;|&lt;\/?p&gt;)\s*)+)/iu';

    /** A sentence of at least 10 characters, then the same again, on one line. */
    private const string SAME_LINE_REPEAT = '/^(\s*)(\S.{9,}?)(?:\s+\2)+(\s*)$/su';

    public static function withoutRepeats(string $text): string
    {
        if (trim($text) === '') {
            return $text;
        }

        $pieces = preg_split(self::BREAKS, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($pieces === false) {
            return $text;
        }

        $seen = [];
        $out = '';
        $changed = false;
        // $pieces alternates: text, break, text, break, …, text
        foreach ($pieces as $i => $piece) {
            if ($i % 2 === 1) {
                continue;
            }
            $before = $i > 0 ? $pieces[$i - 1] : '';

            $once = (string) preg_replace(self::SAME_LINE_REPEAT, '$1$2$3', $piece);
            if ($once !== $piece) {
                $piece = $once;
                $changed = true;
            }

            $key = self::key($piece);
            if ($key !== '' && isset($seen[$key])) {
                $changed = true;
                continue;
            }
            if ($key !== '') {
                $seen[$key] = true;
            }
            $out .= $before . $piece;
        }

        return $changed ? $out : $text;
    }

    /** A paragraph as compared: no tags, entities decoded, one space, lower case. */
    private static function key(string $paragraph): string
    {
        $plain = strip_tags(html_entity_decode($paragraph, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $plain)));
    }
}
