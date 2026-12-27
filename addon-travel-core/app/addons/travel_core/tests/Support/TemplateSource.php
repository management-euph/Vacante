<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Support;

/**
 * Read a Smarty template the way a test that says WHEN something prints
 * should read it. This add-on's test job has no Smarty, so its template
 * tests read the source; a search for a piece of text answers "it is there",
 * never "it is there only then". code() leaves the comments out, parts() and
 * branches() cut the rest along its {if} blocks, so that a test can say what
 * a condition covers and that nothing stands outside it.
 */
final class TemplateSource
{
    /** The tags that open, divide and close an {if} block. */
    private const string TAGS = '/\{(if\s[^}]*|elseif\s[^}]*|else|\/if)\}/';

    /** The template without its comments, and without the space around it. */
    public static function code(string $path): string
    {
        $source = file_get_contents($path);
        if ($source === false) {
            throw new \RuntimeException("cannot read {$path}");
        }

        return trim((string) preg_replace('/\{\*.*?\*\}/s', '', $source));
    }

    /**
     * The code cut at its own level: every {if} block whole, with all that is
     * inside it, and the text before, between and after them. Space alone is
     * left out.
     *
     * @return list<string>
     */
    public static function parts(string $code): array
    {
        $parts = [];
        $from = 0;
        $depth = 0;
        foreach (self::tags($code) as [$tag, $at, $end]) {
            if (str_starts_with($tag, 'if ')) {
                if ($depth === 0) {
                    $parts[] = substr($code, $from, $at - $from);
                    $from = $at;
                }
                $depth++;
            } elseif ($tag === '/if') {
                $depth--;
                if ($depth === 0) {
                    $parts[] = substr($code, $from, $end - $from);
                    $from = $end;
                }
            }
            if ($depth < 0) {
                throw new \RuntimeException('an {/if} without its {if}');
            }
        }
        if ($depth !== 0) {
            throw new \RuntimeException('an {if} without its {/if}');
        }
        $parts[] = substr($code, $from);

        return array_values(array_filter(array_map('trim', $parts), static fn (string $part): bool => $part !== ''));
    }

    /**
     * One {if} block's own branches: the condition as written ("if $x",
     * "elseif $y", "else") => what it prints.
     *
     * @return array<string, string>
     */
    public static function branches(string $block): array
    {
        if (preg_match('/^\{if\s.*\{\/if\}$/s', $block) !== 1 || count(self::parts($block)) !== 1) {
            throw new \RuntimeException('not one {if} block: ' . substr($block, 0, 80));
        }
        $branches = [];
        $condition = '';
        $from = 0;
        $depth = 0;
        foreach (self::tags($block) as [$tag, $at, $end]) {
            $isOwn = $depth === 1 && !str_starts_with($tag, 'if ');
            $depth += str_starts_with($tag, 'if ') ? 1 : ($tag === '/if' ? -1 : 0);
            if ($isOwn) {
                $branches[$condition] = trim(substr($block, $from, $at - $from));
            }
            if ($isOwn || $condition === '') {
                $condition = $tag;
                $from = $end;
            }
        }

        return $branches;
    }

    /** @return list<array{0: string, 1: int, 2: int}> each tag's words, where it starts and where it ends */
    private static function tags(string $code): array
    {
        preg_match_all(self::TAGS, $code, $found, PREG_OFFSET_CAPTURE);

        return array_map(
            static fn (array $whole, array $words): array => [trim($words[0]), $whole[1], $whole[1] + strlen($whole[0])],
            $found[0],
            $found[1],
        );
    }
}
