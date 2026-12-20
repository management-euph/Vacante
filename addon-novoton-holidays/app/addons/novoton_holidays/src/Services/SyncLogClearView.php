<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\NovotonHolidays\Repository\SyncLogRepository;

/**
 * What the activity card's "Delete logs…" dialog says (components/activity.tpl,
 * js/addons/novoton_holidays/sync-log-clear.js), worked out here for every
 * choice it offers: rows older than 7, 14 or 30 days, or all of them, keeping
 * the failed runs or not. The page swaps these as the admin chooses, so the
 * number shown before the delete is the one SyncLogRepository::clear() deletes
 * (the counts come from its own condition), and the words, plurals included,
 * are made once, in PHP.
 *
 * Pure: the counts and a translator in, arrays out.
 */
final class SyncLogClearView
{
    /** The choice the dialog opens on: the oldest week's worth, failed runs kept. */
    public const string DEFAULT_CHOICE = 'older_7';

    /**
     * @param array<string, array{keep_failed: int, with_failed: int}> $counts SyncLogRepository::clearCounts()
     * @param int $total the rows in the log
     * @param callable(string, array<string, int|string>): string $t a label with its placeholders filled and its
     *                                                               plural forms chosen
     *
     * @return array{total: int, ages: list<array{days: int, label: string}>, choices: array<string, array{keep_failed: array{n: int, line: string, button: string}, with_failed: array{n: int, line: string, button: string}}>, initial: array{n: int, line: string, button: string}}
     */
    public static function build(array $counts, int $total, callable $t): array
    {
        $ages = [];
        foreach (SyncLogRepository::CLEAR_AGES as $days) {
            $ages[] = ['days' => $days, 'label' => $t('novoton_holidays.dash_logs_clear_days', ['[n]' => $days])];
        }

        $choices = [];
        foreach ([...SyncLogRepository::CLEAR_AGES, null] as $days) {
            $choice = $days === null ? 'all' : 'older_' . $days;
            $choices[$choice] = [
                'keep_failed' => self::words($counts[$choice]['keep_failed'] ?? 0, $total, $t),
                'with_failed' => self::words($counts[$choice]['with_failed'] ?? 0, $total, $t),
            ];
        }

        return [
            'total' => $total,
            'ages' => $ages,
            'choices' => $choices,
            'initial' => $choices[self::DEFAULT_CHOICE]['keep_failed'] ?? self::words(0, $total, $t),
        ];
    }

    /**
     * One choice: how many rows go, the line saying so, and the button's words.
     *
     * @param callable(string, array<string, int|string>): string $t
     *
     * @return array{n: int, line: string, button: string}
     */
    private static function words(int $n, int $total, callable $t): array
    {
        $n = max(0, $n);
        if ($n === 0) {
            return [
                'n' => 0,
                'line' => $t('novoton_holidays.dash_logs_clear_none', []),
                'button' => $t('novoton_holidays.dash_logs_clear_submit_none', []),
            ];
        }

        return [
            'n' => $n,
            'line' => $t('novoton_holidays.dash_logs_clear_line', ['[n]' => $n, '[total]' => $total]),
            'button' => $t('novoton_holidays.dash_logs_clear_submit', ['[n]' => $n]),
        ];
    }
}
