<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * Pins the search-results stylesheet: what the hotel page shows under its
 * search bar besides the room cards (a supplier's live search still running,
 * no rooms), and the booking page's map pin. The two theme copies stay
 * byte-identical (ThemeMirrorTest only walks .tpl files), nothing of the
 * suppliers' old results pages is left (their offer cards, the hotel header
 * strip, the terms pop-up and its timeline), and every class it styles is
 * still drawn by a template or a script.
 */
final class SearchResultsCssTest extends TestCase
{
    private static function css(string $theme): string
    {
        $path = dirname(__DIR__, 6)
            . '/design/themes/' . $theme . '/css/addons/travel_core/search-results.css';
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    public function testThemeCopiesAreByteIdentical(): void
    {
        self::assertSame(self::css('responsive'), self::css('nova_theme'));
    }

    public function testTheBookingPagesMapLinkHasAPin(): void
    {
        // Map-pin before the booking page's "show map" link: a masked inline
        // SVG tinted with currentColor (no external request).
        $rule = self::extractRule(self::css('responsive'), '.travel-booking-page .travel-hotel-map-link::before');
        self::assertStringContainsString('background-color: currentColor', $rule);
        self::assertStringContainsString('mask: url("data:image/svg+xml,', $rule);
    }

    public function testALiveSearchAndNoRoomsAreStyled(): void
    {
        $css = self::css('responsive');

        foreach ([
            '.travel-search-results-page .travel-loading-message',
            '.travel-search-results-page .travel-spinner',
            '.travel-search-results-page .travel-from-price',
            '.travel-search-results-page .travel-no-results',
            '.travel-search-results-page .travel-alt-date-chip',
            '.travel-search-results-page .travel-request-box',
        ] as $selector) {
            self::assertMatchesRegularExpression('/^' . preg_quote($selector, '/') . '\\s*[,{]/m', $css, $selector);
        }
        $still = self::extractRule($css, '@media (prefers-reduced-motion: reduce)');
        self::assertStringContainsString('.travel-search-results-page .travel-spinner', $still);
        self::assertStringContainsString('animation: none', $still, 'no spinning for reduced motion');
    }

    public function testTheOldResultsPagesAreGone(): void
    {
        $css = self::css('responsive');

        foreach ([
            '.travel-offer-card', '.travel-hotel-header', '.travel-hotel-location', '.travel-availability-',
            '.travel-terms-link', '.travel-terms-timeline', '.travel-terms-modal', 'skeleton', 'shimmer',
            '.sphinx-loading-message',
        ] as $old) {
            self::assertStringNotContainsString($old, $css, $old);
        }
    }

    public function testEveryClassItStylesIsStillDrawn(): void
    {
        preg_match_all('/\.([a-z][a-z0-9_-]*)/', (string) preg_replace('~/\*.*?\*/|url\([^)]*\)~s', '', self::css('responsive')), $found);
        $classes = array_values(array_unique($found[1]));
        self::assertNotEmpty($classes);

        $markup = self::markup();
        foreach ($classes as $class) {
            self::assertMatchesRegularExpression('/(?<![\w-])' . preg_quote($class, '/') . '(?![\w-])/', $markup, $class . ': styled, drawn nowhere');
        }
    }

    /** Every add-on's templates and scripts (the bundles aside). */
    private static function markup(): string
    {
        $markup = '';
        $repo = dirname(__DIR__, 7);
        $dirs = array_merge((array) glob($repo . '/addon-*/design/themes', GLOB_ONLYDIR), (array) glob($repo . '/addon-*/js', GLOB_ONLYDIR));
        self::assertNotEmpty($dirs);
        foreach ($dirs as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator((string) $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = $file instanceof \SplFileInfo ? $file->getPathname() : '';
                if (preg_match('/\.(tpl|js)$/', $path) === 1 && preg_match('/react19-bundle|react-vendor|\.min\.js$/', $path) !== 1) {
                    $markup .= (string) file_get_contents($path) . "\n";
                }
            }
        }

        return $markup;
    }

    /** The body of the FIRST css block whose selector line contains $selector. */
    private static function extractRule(string $css, string $selector): string
    {
        $start = strpos($css, $selector);
        self::assertNotFalse($start, "selector not found: {$selector}");
        $open = strpos($css, '{', $start);
        $close = strpos($css, '}', (int) $open);
        self::assertNotFalse($open);
        self::assertNotFalse($close);

        return substr($css, (int) $open, (int) $close - (int) $open);
    }
}
