<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\SyncActivityView;

/**
 * The dashboard's sync activity, read the way the jobs card above it reads:
 * each row names its job with its log type under it and says how long it ran
 * in minutes, and the list narrows to one job's rows.
 */
#[CoversClass(SyncActivityView::class)]
final class SyncActivityViewTest extends TestCase
{
    /** @var array<string, array{en: string, ro: string}> */
    private static array $lang = [];

    /** The English words, from Novoton's and Travel Core's packs. */
    private static function t(): \Closure
    {
        if (self::$lang === []) {
            /** @var array<string, array{en: string, ro: string}> $novoton */
            $novoton = require dirname(__DIR__, 3) . '/lang_keys.php';
            /** @var array<string, array{en: string, ro: string}> $core */
            $core = require dirname(__DIR__, 7) . '/addon-travel-core/app/addons/travel_core/lang_keys.php';
            self::$lang = $novoton + $core;
        }

        return static function (string $key, array $params): string {
            self::assertArrayHasKey($key, self::$lang, 'a label the packs have');

            return strtr(self::$lang[$key]['en'], array_map('strval', $params));
        };
    }

    /**
     * A sync_log row as SyncLogRepository::findPaginated() gives it.
     *
     * @return array<string, mixed>
     */
    private static function row(string $type, ?int $seconds, string $status = 'completed', string $error = ''): array
    {
        return [
            'log_id' => '7',
            'sync_type' => $type,
            'sync_date' => '2026-12-05 12:38:00',
            'products_total' => '120',
            'products_updated' => '118',
            'products_failed' => '2',
            'duration_seconds' => $seconds === null ? null : (string) $seconds,
            'error_message' => $error === '' ? null : $error,
            'status' => $status,
        ];
    }

    public function testARowNamesItsJobWithItsTypeUnderIt(): void
    {
        $rows = SyncActivityView::rows([
            self::row('add_hotels_as_products', 905),
            self::row('hotelinfo', 33),
            self::row('exchange_rates', 0),
        ], self::t());

        self::assertSame([
            'date' => '2026-12-05 12:38:00',
            'name' => 'Add products',
            'code' => 'add_hotels_as_products',
            'total' => 120,
            'updated' => 118,
            'failed' => 2,
            'status' => 'completed',
            'error' => '',
            'duration' => '15 min 5 s',
        ], $rows[0]);

        self::assertSame('Hotel info', $rows[1]['name'], "the batched sync's own row is its job's");
        self::assertSame('hotelinfo', $rows[1]['code']);
        self::assertSame('33 s', $rows[1]['duration']);

        self::assertSame('', $rows[2]['name'], 'a type no job writes keeps its code alone');
        self::assertSame('exchange_rates', $rows[2]['code']);
        self::assertSame('0 s', $rows[2]['duration']);
    }

    /** A run still going has no duration yet: the card prints a dash, not "0 s". */
    public function testARunStillGoingHasNoDuration(): void
    {
        $rows = SyncActivityView::rows([self::row('hotels', null, 'running')], self::t());

        self::assertSame('', $rows[0]['duration']);
        self::assertSame('Full sync', $rows[0]['name'], "the full price sync's row takes the table's default type");
        self::assertSame('running', $rows[0]['status']);
    }

    public function testAFailedRowKeepsItsError(): void
    {
        $rows = SyncActivityView::rows([self::row('room_price', 61, 'failed', 'Novoton API timed out')], self::t());

        self::assertSame('failed', $rows[0]['status']);
        self::assertSame('Novoton API timed out', $rows[0]['error']);
        self::assertSame('1 min 1 s', $rows[0]['duration']);
    }

    /**
     * The filter lists the jobs with rows in the jobs card's order, each with
     * its rows of every type it logs under, then the types no job writes, A
     * to Z.
     */
    public function testTheFilterListsTheJobsWithRowsInTheirOrder(): void
    {
        $choices = SyncActivityView::choices([
            'exchange_rates' => 3,
            'room_price' => 4,
            'hotelinfo' => 2,
            'hotel_info_batched' => 5,
            'cron_price_update' => 1,
            'resort_list' => 6,
        ], '', self::t());

        self::assertSame([
            ['value' => 'resort_list', 'label' => 'Resort list (6)'],
            ['value' => 'hotel_info_batched', 'label' => 'Hotel info (7)'],
            ['value' => 'room_price', 'label' => 'Availability check (4)'],
            ['value' => 'cron_price_update', 'label' => 'cron_price_update (1)'],
            ['value' => 'exchange_rates', 'label' => 'exchange_rates (3)'],
        ], $choices);
    }

    /** After the chosen job's rows are deleted, the select still says what the list shows. */
    public function testTheChosenJobStaysAChoiceWithNoRowsLeft(): void
    {
        self::assertSame([['value' => 'room_price', 'label' => 'Availability check (0)']], SyncActivityView::choices([], 'room_price', self::t()));
        self::assertSame([], SyncActivityView::choices([], '', self::t()));
    }

    /** A row with no type is listed under every job only (the empty value is "All jobs"); a numeric type is still a choice. */
    public function testOddTypesAreHandled(): void
    {
        $choices = SyncActivityView::choices(['' => 2, '2019' => 1], '', self::t());

        self::assertSame([['value' => '2019', 'label' => '2019 (1)']], $choices);
    }

    public function testARequestedValueIsAJobATypeOfItsOwnOrNothing(): void
    {
        $counts = ['hotelinfo' => 2, 'exchange_rates' => 3];

        self::assertSame('hotel_info_batched', SyncActivityView::selected('hotelinfo', $counts), 'a type a job logs under stands for the job');
        self::assertSame('room_price', SyncActivityView::selected('room_price', $counts), 'a job, rows or not');
        self::assertSame('exchange_rates', SyncActivityView::selected('exchange_rates', $counts));
        self::assertSame('', SyncActivityView::selected('cron_price_update', $counts), 'a type the log has no rows of');
        self::assertSame('', SyncActivityView::selected("x' OR '1'='1", $counts));
        self::assertSame('', SyncActivityView::selected('', $counts));

        self::assertSame(['hotel_info_batched', 'hotelinfo'], SyncActivityView::types('hotel_info_batched'));
        self::assertSame(['offers_update', 'product_import'], SyncActivityView::types('offers_update'));
        self::assertSame(['room_price'], SyncActivityView::types('room_price'));
        self::assertSame(['exchange_rates'], SyncActivityView::types('exchange_rates'));
        self::assertSame([], SyncActivityView::types(''), 'every type');
    }

    public function testTheButtonsKeepTheJobChosen(): void
    {
        self::assertSame(
            ['all' => 'novoton_holidays.manage', 'failed' => 'novoton_holidays.manage?activity=failed'],
            SyncActivityView::links(''),
        );
        self::assertSame(
            ['all' => 'novoton_holidays.manage?job=room_price', 'failed' => 'novoton_holidays.manage?activity=failed&job=room_price'],
            SyncActivityView::links('room_price'),
        );
    }
}
