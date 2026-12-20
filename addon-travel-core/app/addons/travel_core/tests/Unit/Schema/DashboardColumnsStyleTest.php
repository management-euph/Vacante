<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The providers' dashboards (Novoton, Sphinx, Eurosite) in two columns once
 * they are wide enough: the long cards on the left, the short ones (Tools,
 * Destinations, Hotel availability) in a 460 px column beside them, the
 * tiles across both. Narrower, one column, exactly as before. Travel Core's
 * styles, opted into with travel-cron--columns; every other travel-cron
 * page (Travel Core -> Tools) keeps its 1200 px column.
 *
 * Source-text assertions on admin_styles.css; the layout itself was checked
 * in a browser at 1440, 1600, 1920 and 2560 px.
 */
final class DashboardColumnsStyleTest extends TestCase
{
    private static function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 6) . '/design/backend/css/addons/travel_core/admin_styles.css');
    }

    /** The whole at-rule that opens with $opening, its nested blocks included. */
    private static function block(string $opening): string
    {
        $css = self::css();
        $start = strpos($css, $opening);
        self::assertIsInt($start, $opening);
        $depth = 0;
        $length = strlen($css);
        for ($i = $start; $i < $length; ++$i) {
            if ($css[$i] === '{') {
                ++$depth;
            } elseif ($css[$i] === '}' && --$depth === 0) {
                return substr($css, $start, $i - $start + 1);
            }
        }
        self::fail("{$opening} does not close");
    }

    /** The two-column rules. */
    private static function wide(): string
    {
        return self::block('@container travel-cron (min-width: 1500px) {');
    }

    /** Where the dashboard becomes the container those rules measure. */
    private static function container(): string
    {
        return self::block("@media (min-width: 1500px) {\n    .travel-cron--columns {");
    }

    /** The CSS outside both. */
    private static function narrow(): string
    {
        return str_replace([self::wide(), self::container()], '', self::css());
    }

    public function testBelowTheBreakpointEveryBlockKeepsItsColumnOf1200Px(): void
    {
        $narrow = self::narrow();

        self::assertMatchesRegularExpression('/\n\.travel-cron \{\s*max-width: 1200px;\s*\}/', $narrow, 'every other travel-cron page is unchanged');
        self::assertMatchesRegularExpression('/\.travel-cron--columns \{\s*max-width: 1760px;\s*\}/', $narrow, 'capped for very wide screens');
        self::assertMatchesRegularExpression('/\.travel-cron--columns > \* \{\s*max-width: 1200px;\s*\}/', $narrow);
        self::assertStringNotContainsString('.travel-cron-layout {', $narrow, 'no grid below the breakpoint');
        self::assertDoesNotMatchRegularExpression('/\bcontainer(-type|-name)?\s*:/', $narrow, 'and no container: below 1500 px the page is as it was');
        self::assertSame(1, substr_count(self::css(), '@container'), 'one breakpoint');
    }

    /**
     * The dashboard is the container, measured on its own width, but only on
     * a screen where two columns can fit: a container's width cannot follow
     * its content, so in a box as wide as what it holds it would fold to
     * nothing. There it gets 900 px instead, one column (checked in a
     * browser: 0 px without it). Named, so no other container in the admin
     * answers the query.
     */
    public function testTheDashboardIsTheContainerOnlyOnAWideScreen(): void
    {
        self::assertMatchesRegularExpression('/^@media \(min-width: 1500px\) \{\s*\.travel-cron--columns \{\s*container: travel-cron \/ inline-size;\s*contain-intrinsic-inline-size: 900px;\s*\}\s*\}$/', self::container());
        self::assertSame(1, substr_count(self::css(), 'container: travel-cron'), 'the one container');
        self::assertStringNotContainsString('container-type', self::css());
    }

    public function testFromTheBreakpointTheShortCardsMoveBesideTheLongOnes(): void
    {
        $wide = self::wide();

        self::assertMatchesRegularExpression('/\.travel-cron--columns > \* \{\s*max-width: none;\s*\}/', $wide);
        self::assertMatchesRegularExpression('/\.travel-cron-layout \{[^}]*display: grid;[^}]*grid-template-columns: minmax\(0, 1fr\) 460px;[^}]*grid-template-rows: auto 1fr;[^}]*align-items: start;/', $wide);
        self::assertMatchesRegularExpression('/\.travel-cron-layout > \* \{\s*grid-column: 1;\s*min-width: 0;\s*\}/', $wide, 'everything else in the long column, never wider than it');
        self::assertMatchesRegularExpression('/\.travel-cron-layout > \.travel-cron-layout__side \{\s*grid-column: 2;\s*grid-row: 1 \/ span 2;\s*\}/', $wide, 'beside Needs attention and the long cards');
    }

    /** At 460 px the short cards fit without scrolling sideways: the destinations table needs 680 px on one line. */
    public function testTheShortCardsFitTheirColumn(): void
    {
        $wide = self::wide();

        self::assertMatchesRegularExpression('/\.travel-cron-layout__side \.travel-cron-tools__groups \{\s*grid-template-columns: minmax\(0, 1fr\);\s*\}/', $wide, 'the tool groups one under another');
        self::assertMatchesRegularExpression('/\.travel-cron-layout__side \.travel-cron-card__head > \.btn \{\s*flex: none;\s*white-space: nowrap;\s*\}/', $wide);
        self::assertMatchesRegularExpression('/\.travel-cron-layout__side \.travel-dest-card__table th,\s*\.travel-cron-layout__side \.travel-dest-card__table td:first-child,\s*\.travel-cron-layout__side \.travel-dest-card__table td:nth-child\(2\) \{\s*white-space: normal;\s*\}/', $wide);

        // The table's cells stay on one line everywhere else.
        $picker = (string) file_get_contents(dirname(__DIR__, 6) . '/design/backend/css/addons/travel_core/destination-picker.css');
        self::assertMatchesRegularExpression('/\.travel-dest-card__table td,\s*\.travel-dest-card__table th \{\s*white-space: nowrap;\s*\}/', $picker);
    }
}
