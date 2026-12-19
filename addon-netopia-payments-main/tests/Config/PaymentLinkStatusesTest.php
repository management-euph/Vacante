<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Config;

use Netopia\CsCart\Config\PaymentLinkStatuses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentLinkStatuses::class)]
final class PaymentLinkStatusesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /**
     * @return iterable<string, array{mixed, list<string>}>
     */
    public static function savedValues(): iterable
    {
        yield 'the default' => ['F,D', ['F', 'D']];
        yield 'spaces and lower case' => [' f , d ', ['F', 'D']];
        yield 'repeats' => ['F,F,D,f', ['F', 'D']];
        yield 'junk dropped' => ['F,,XX,1,D;', ['F']];
        yield 'empty' => ['', []];
        yield 'not a string' => [null, []];
        yield 'a list' => [['F', 'd'], ['F', 'D']];
        yield 'a code => Y map' => [['F' => 'Y', 'D' => 'Y'], ['F', 'D']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('savedValues')]
    public function testParse(mixed $value, array $expected): void
    {
        self::assertSame($expected, PaymentLinkStatuses::parse($value));
    }

    public function testLockedIsProcessedCompleteAndEveryMethodsPaidStatuses(): void
    {
        self::assertSame(['P', 'C', 'B'], PaymentLinkStatuses::locked([[]]));
        self::assertSame(['P', 'C'], PaymentLinkStatuses::locked([]));
        self::assertSame(
            ['P', 'C', 'B', 'K', 'E'],
            PaymentLinkStatuses::locked([[], ['status_map_3' => 'K', 'status_map_8_full' => 'E']]),
        );
    }

    public function testTriggersOnlyForATickedStatusThatIsNotPaid(): void
    {
        $locked = PaymentLinkStatuses::locked([[]]);

        self::assertTrue(PaymentLinkStatuses::triggers('F', 'F,D', $locked));
        self::assertTrue(PaymentLinkStatuses::triggers('d', 'F,D', $locked));
        self::assertFalse(PaymentLinkStatuses::triggers('O', 'F,D', $locked));
        self::assertFalse(PaymentLinkStatuses::triggers('', 'F,D', $locked));
        // A paid status typed into the old text field never sends a link.
        self::assertFalse(PaymentLinkStatuses::triggers('P', 'F,D,P', $locked));
        self::assertFalse(PaymentLinkStatuses::triggers('B', 'B', $locked));
    }

    public function testChecklistPutsTheUsualChoicesFirstAndPaidStatusesApart(): void
    {
        $statuses = [
            'P' => 'Processed', 'C' => 'Complete', 'O' => 'Open', 'F' => 'Failed', 'D' => 'Declined',
            'B' => 'Backordered', 'I' => 'Canceled', 'A' => 'Awaiting transfer',
        ];

        $list = PaymentLinkStatuses::checklist($statuses, PaymentLinkStatuses::locked([[]]));

        self::assertSame(['F', 'D', 'O', 'I', 'A'], array_column($list['open'], 'code'));
        self::assertSame(['P', 'C', 'B'], array_column($list['locked'], 'code'));
        self::assertSame('netopia_pls_hint_f', $list['open'][0]['hint']);
        self::assertSame('', $list['open'][4]['hint'], 'a store\'s own status has no hint');
        self::assertSame('Awaiting transfer', $list['open'][4]['name']);
    }

    public function testChecklistSkipsWhatIsNotAStatusCode(): void
    {
        $list = PaymentLinkStatuses::checklist(['F' => 'Failed', 'XX' => 'Bad', '' => 'Empty', 'g' => ''], []);

        self::assertSame(['F', 'G'], array_column($list['open'], 'code'));
        self::assertSame('G', $list['open'][1]['name'], 'a status with no name shows its code');
    }

    public function testEveryLanguageVariableTheChecklistUsesExistsInEnglishAndRomanian(): void
    {
        $template = (string) file_get_contents(
            self::ROOT . '/design/backend/templates/addons/netopia_payments/hooks/addons/addon_settings.post.tpl',
        );
        preg_match_all('/__\("(netopia_[a-z0-9_]+)"\)/', $template, $m);
        $keys = array_unique([...$m[1], ...array_values(PaymentLinkStatuses::HINTS)]);
        self::assertContains('netopia_pls_summary_email', $keys);

        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents(self::ROOT . "/var/langs/{$lang}/addons/netopia_payments.po");
            foreach ($keys as $key) {
                self::assertStringContainsString("msgctxt \"Languages::{$key}\"", $po, "{$key} missing in {$lang}");
            }
        }
    }

    public function testTheSummaryNamesTheStatusesInBothLanguages(): void
    {
        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents(self::ROOT . "/var/langs/{$lang}/addons/netopia_payments.po");
            foreach (['netopia_pls_summary_email', 'netopia_pls_summary_no_email'] as $key) {
                self::assertMatchesRegularExpression(
                    '/msgctxt "Languages::' . $key . '"\nmsgid "[^\n]*\[statuses\][^\n]*"\nmsgstr "[^\n]*\[statuses\][^\n]*"/',
                    $po,
                    "{$key} ({$lang}) must keep the [statuses] placeholder",
                );
            }
        }
    }
}
