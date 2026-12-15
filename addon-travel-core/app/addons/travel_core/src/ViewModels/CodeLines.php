<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

/**
 * A block of JSON, XML or plain text split into numbered lines of coloured
 * pieces, for the code viewer of the booking page's technical details
 * (BookingTechnicalPanel): each piece is {t: its text, c: its kind}, the
 * kind one of key, str, num, tag, mask, punct, muted or '' (plain), which
 * the template turns into travel-bv__tok--{c}.
 *
 * XML is laid out again, one element per line indented by its depth: the
 * stored request keeps the indentation of the PHP that wrote it. A masked
 * value (*****, the supplier login) reads as mask wherever it is.
 *
 * Pure: no lookup, no translation.
 */
final class CodeLines
{
    public const string JSON = 'json';
    public const string XML = 'xml';
    public const string TEXT = 'text';

    private const string MASK = '*****';

    /** A string (with the colon after it when it is a key), a number, true, false or null. */
    private const string JSON_TOKEN = '/"(?:[^"\\\\]|\\\\.)*"(?:\s*:)?|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?|true|false|null/';

    private const string XML_TOKEN = '/<!--.*?-->|<\?.*?\?>|<[^>]*>/';

    /**
     * @return list<list<array{t: string, c: string}>> one list of pieces per line; [] for an empty text
     */
    public static function of(string $text, string $format): array
    {
        $lines = self::lines($text, $format);

        return array_map(static fn (string $line): array => match ($format) {
            self::JSON => self::json($line),
            self::XML => self::xml($line),
            default => $line === '' ? [] : [self::piece($line, str_contains($line, self::MASK) ? 'mask' : '')],
        }, $lines);
    }

    /**
     * The text's lines as the viewer numbers them (XML laid out again).
     *
     * @return list<string>
     */
    public static function lines(string $text, string $format): array
    {
        $text = rtrim(str_replace(["\r\n", "\r"], "\n", $text));
        if (trim($text) === '') {
            return [];
        }

        return $format === self::XML ? self::indented($text) : explode("\n", $text);
    }

    /**
     * One element per line, two spaces per level; text that is not markup
     * stays on its element's line.
     *
     * @return list<string>
     */
    private static function indented(string $xml): array
    {
        $flat = (string) preg_replace('/>\s+</', ">\n<", trim($xml));
        $depth = 0;
        $out = [];
        foreach (explode("\n", $flat) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $closes = str_starts_with($line, '</');
            if ($closes) {
                $depth = max(0, $depth - 1);
            }
            $out[] = str_repeat('  ', $depth) . $line;
            $opens = !$closes
                && str_starts_with($line, '<')
                && !str_starts_with($line, '<?')
                && !str_starts_with($line, '<!')
                && !str_ends_with($line, '/>')
                && !str_contains($line, '</');
            if ($opens) {
                $depth++;
            }
        }

        return $out;
    }

    /** @return list<array{t: string, c: string}> */
    private static function json(string $line): array
    {
        $pieces = [];
        $at = 0;
        preg_match_all(self::JSON_TOKEN, $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            [$whole, $start] = $match[0];
            $pieces[] = self::piece(substr($line, $at, $start - $at), 'punct');
            if (str_starts_with($whole, '"')) {
                $end = (int) strrpos($whole, '"') + 1;
                $string = substr($whole, 0, $end);
                $colon = substr($whole, $end);
                $pieces[] = self::piece($string, $colon !== '' ? 'key' : (str_contains($string, self::MASK) ? 'mask' : 'str'));
                $pieces[] = self::piece($colon, 'punct');
            } else {
                $pieces[] = self::piece($whole, 'num');
            }
            $at = $start + strlen($whole);
        }
        $pieces[] = self::piece(substr($line, $at), 'punct');

        return self::joined($pieces);
    }

    /** @return list<array{t: string, c: string}> */
    private static function xml(string $line): array
    {
        $pieces = [];
        $at = 0;
        preg_match_all(self::XML_TOKEN, $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            [$whole, $start] = $match[0];
            $pieces[] = self::text(substr($line, $at, $start - $at));
            $pieces[] = self::piece($whole, str_starts_with($whole, '<?') || str_starts_with($whole, '<!') ? 'muted' : 'tag');
            $at = $start + strlen($whole);
        }
        $pieces[] = self::text(substr($line, $at));

        return self::joined($pieces);
    }

    /** @return array{t: string, c: string} */
    private static function text(string $text): array
    {
        $kind = match (true) {
            trim($text) === '' => '',
            str_contains($text, self::MASK) => 'mask',
            default => 'str',
        };

        return self::piece($text, $kind);
    }

    /** @return array{t: string, c: string} */
    private static function piece(string $text, string $kind): array
    {
        // Whitespace has no colour.
        return ['t' => $text, 'c' => trim($text) === '' ? '' : $kind];
    }

    /**
     * Empty pieces dropped, neighbours of one kind joined: fewer spans.
     *
     * @param list<array{t: string, c: string}> $pieces
     * @return list<array{t: string, c: string}>
     */
    private static function joined(array $pieces): array
    {
        $out = [];
        foreach ($pieces as $piece) {
            if ($piece['t'] === '') {
                continue;
            }
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['c'] === $piece['c']) {
                $out[$last]['t'] .= $piece['t'];
                continue;
            }
            $out[] = $piece;
        }

        return $out;
    }
}
