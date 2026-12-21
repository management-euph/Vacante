<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\SyncLogClearView;
use Tygh\Addons\TravelCore\Services\DestinationPicker;

/**
 * The words of the "Delete logs…" dialog, for every choice it offers, in the
 * labels the store has (lang_keys.php) and with Romanian's three plural
 * forms: "Șterge 1 rând", "Șterge 5 rânduri", "Șterge 25 de rânduri".
 */
#[CoversClass(SyncLogClearView::class)]
final class SyncLogClearViewTest extends TestCase
{
    /** @var array<string, array<string, string>>|null */
    private static ?array $labels = null;

    /** @return callable(string, array<string, int|string>): string */
    private static function translator(string $lang): callable
    {
        if (self::$labels === null) {
            /** @var array<string, array<string, string>> $labels */
            $labels = require dirname(__DIR__, 3) . '/lang_keys.php';
            self::$labels = $labels;
        }
        $labels = self::$labels;

        // As the controller's: __() fills the placeholders, then plurals() picks the forms.
        return static function (string $key, array $params) use ($labels, $lang): string {
            self::assertArrayHasKey($key, $labels);

            return DestinationPicker::plurals(strtr($labels[$key][$lang], array_map('strval', $params)));
        };
    }

    /** @return array<string, array{keep_failed: int, with_failed: int}> */
    private static function counts(): array
    {
        return [
            'older_7' => ['keep_failed' => 5, 'with_failed' => 6],
            'older_14' => ['keep_failed' => 1, 'with_failed' => 1],
            'older_30' => ['keep_failed' => 0, 'with_failed' => 0],
            'all' => ['keep_failed' => 25, 'with_failed' => 31],
        ];
    }

    public function testEachChoiceSaysHowManyRowsGoInRomanian(): void
    {
        $view = SyncLogClearView::build(self::counts(), 40, self::translator('ro'));

        self::assertSame(['older_7', 'older_14', 'older_30', 'all'], array_keys($view['choices']));
        self::assertSame(['n' => 5, 'line' => 'Rânduri de șters: 5 din 40.', 'button' => 'Șterge 5 rânduri'], $view['choices']['older_7']['keep_failed']);
        self::assertSame('Șterge 6 rânduri', $view['choices']['older_7']['with_failed']['button']);
        self::assertSame('Șterge 1 rând', $view['choices']['older_14']['keep_failed']['button']);
        self::assertSame('Șterge 25 de rânduri', $view['choices']['all']['keep_failed']['button']);
        self::assertSame('Rânduri de șters: 31 din 40.', $view['choices']['all']['with_failed']['line']);
    }

    /** With nothing to delete the dialog says so, and its button has no number (the page turns it off). */
    public function testAChoiceWithNothingToDeleteSaysSo(): void
    {
        $none = SyncLogClearView::build(self::counts(), 40, self::translator('ro'))['choices']['older_30']['keep_failed'];

        self::assertSame(['n' => 0, 'line' => 'Nimic de șters cu aceste opțiuni.', 'button' => 'Șterge'], $none);
    }

    public function testTheAgesAndTheChoiceItOpensOn(): void
    {
        $ro = SyncLogClearView::build(self::counts(), 40, self::translator('ro'));
        self::assertSame([
            ['days' => 7, 'label' => '7 zile'],
            ['days' => 14, 'label' => '14 zile'],
            ['days' => 30, 'label' => '30 de zile'],
        ], $ro['ages']);
        self::assertSame($ro['choices']['older_7']['keep_failed'], $ro['initial'], 'a week, failed runs kept');
        self::assertSame(40, $ro['total']);

        $en = SyncLogClearView::build(self::counts(), 40, self::translator('en'));
        self::assertSame('30 days', $en['ages'][2]['label']);
        self::assertSame('Delete 1 row', $en['choices']['older_14']['keep_failed']['button']);
        self::assertSame('Rows to delete: 5 of 40.', $en['initial']['line']);
    }

    /** A choice the counts lack counts as nothing to delete, never as a guess. */
    public function testAMissingCountIsNothingToDelete(): void
    {
        $view = SyncLogClearView::build([], 3, self::translator('en'));

        self::assertSame(0, $view['choices']['all']['with_failed']['n']);
        self::assertSame(0, $view['initial']['n']);
    }

    /** The notice after the delete takes the same plural forms. */
    public function testTheNoticeAfterTheDeleteIsWordedForTheCount(): void
    {
        $t = self::translator('ro');

        self::assertSame('Jurnal de sincronizare: 1 rând șters.', $t('novoton_holidays.dash_logs_cleared', ['[n]' => 1]));
        self::assertSame('Jurnal de sincronizare: 12 rânduri șterse.', $t('novoton_holidays.dash_logs_cleared', ['[n]' => 12]));
        self::assertSame('Jurnal de sincronizare: 120 de rânduri șterse.', $t('novoton_holidays.dash_logs_cleared', ['[n]' => 120]));
        self::assertSame('Sync log: 2 rows deleted.', self::translator('en')('novoton_holidays.dash_logs_cleared', ['[n]' => 2]));
    }
}
