<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Support;

/**
 * What CS-Cart's __() answers in a test: the label's key, or, after use(),
 * the add-on's own text for it (lang_keys.php) with its placeholders filled
 * in, so a test can read the sentence the admin reads.
 *
 * Call reset() in tearDown().
 */
final class LabelStub
{
    /** @var array<string, array<string, string>>|null label => language => text */
    private static ?array $labels = null;

    private static string $lang = 'en';

    public static function use(string $lang = 'en'): void
    {
        /** @var array<string, array<string, string>> $labels */
        $labels = require dirname(__DIR__, 2) . '/lang_keys.php';
        self::$labels = $labels;
        self::$lang = $lang;
    }

    public static function reset(): void
    {
        self::$labels = null;
    }

    /** @param array<string, mixed> $params */
    public static function label(string $key, array $params): string
    {
        if (self::$labels === null) {
            return $key;
        }
        $text = self::$labels[$key][self::$lang] ?? "?{$key}?";
        foreach ($params as $placeholder => $value) {
            $text = str_replace($placeholder, is_scalar($value) ? (string) $value : '', $text);
        }

        return $text;
    }
}
