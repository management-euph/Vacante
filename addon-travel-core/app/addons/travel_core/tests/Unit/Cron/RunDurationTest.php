<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Cron;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Cron\RunDuration;

/**
 * How long a run took, as a jobs dashboard's log prints it: "15 min 5 s",
 * not "905 s".
 */
final class RunDurationTest extends TestCase
{
    /** @var array<string, array{en: string, ro: string}> */
    private static array $lang = [];

    /** The English words, from the pack itself. */
    private static function words(int $seconds): string
    {
        if (self::$lang === []) {
            /** @var array<string, array{en: string, ro: string}> $lang */
            $lang = require dirname(__DIR__, 3) . '/lang_keys.php';
            self::$lang = $lang;
        }

        return RunDuration::words(
            $seconds,
            static fn (string $key, array $params): string => strtr(self::$lang[$key]['en'], array_map('strval', $params)),
        );
    }

    /** @return array<string, array{int, string}> */
    public static function durations(): array
    {
        return [
            'nothing' => [0, '0 s'],
            'seconds' => [33, '33 s'],
            'just under a minute' => [59, '59 s'],
            'a minute' => [60, '1 min'],
            'minutes and seconds' => [905, '15 min 5 s'],
            'whole minutes' => [1200, '20 min'],
            'just under an hour' => [3599, '59 min 59 s'],
            'an hour' => [3600, '1 h'],
            'hours and minutes, seconds dropped' => [7559, '2 h 5 min'],
            'a day' => [86400, '24 h'],
            'a clock that went back' => [-5, '0 s'],
        ];
    }

    #[DataProvider('durations')]
    public function testADurationReadsAsMinutesAndSeconds(int $seconds, string $words): void
    {
        self::assertSame($words, self::words($seconds));
    }

    /** The words are labels with their numbers as placeholders, in both languages. */
    public function testTheWordsAreLabels(): void
    {
        $asked = [];
        $t = static function (string $key, array $params) use (&$asked): string {
            $asked[] = [$key, $params];

            return $key;
        };
        RunDuration::words(33, $t);
        RunDuration::words(905, $t);
        RunDuration::words(1200, $t);
        RunDuration::words(7559, $t);
        RunDuration::words(3600, $t);

        self::assertSame([
            ['travel_core.duration_s', ['[s]' => 33]],
            ['travel_core.duration_min_s', ['[m]' => 15, '[s]' => 5]],
            ['travel_core.duration_min', ['[m]' => 20]],
            ['travel_core.duration_h_min', ['[h]' => 2, '[m]' => 5]],
            ['travel_core.duration_h', ['[h]' => 1]],
        ], $asked);

        self::words(0);
        foreach ($asked as [$key]) {
            self::assertNotSame('', self::$lang[$key]['en'] ?? '', $key);
            self::assertNotSame('', self::$lang[$key]['ro'] ?? '', $key);
        }
    }
}
