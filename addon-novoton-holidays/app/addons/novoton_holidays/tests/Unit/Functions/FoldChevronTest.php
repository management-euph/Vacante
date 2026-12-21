<?php

declare(strict_types=1);

namespace {
    // Load the procedural helpers in the GLOBAL namespace, as CS-Cart does.
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }

    require_once dirname(__DIR__, 3) . '/functions/helpers.php';
}

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Functions {

    use PHPUnit\Framework\TestCase;

    /**
     * The pages Novoton's controllers print themselves (the price
     * comparison, the price check) fold their sections with the admin's
     * arrow: the drawing of Travel Core's components/fold_chevron.tpl, right
     * while folded and down when unfolded. No ▶ is drawn in text, and no
     * fold shows the browser's own marker.
     */
    final class FoldChevronTest extends TestCase
    {
        private static function read(string $relative): string
        {
            return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
        }

        public function testItIsTravelCoresArrow(): void
        {
            $tpl = (string) file_get_contents(dirname(__DIR__, 7) . '/addon-travel-core/design/backend/templates/addons/travel_core/components/fold_chevron.tpl');
            $drawing = trim((string) preg_replace('/\{\*.*?\*\}/s', '', $tpl));

            self::assertStringStartsWith('<svg class="travel-fold-chevron"', $drawing);
            self::assertSame($drawing, fn_novoton_holidays_fold_chevron(), 'the same drawing as the dashboards\'');
        }

        /** The price comparison's sections: the class open on the toggle turns its arrow. */
        public function testThePriceComparisonsSectionsFoldWithIt(): void
        {
            $page = self::read('controllers/backend/novoton_price_compare.php');

            self::assertSame(4, preg_match_all('/<span class="collapsible-toggle" onclick="toggleSection\(\\\\\'[a-z-]+\\\\\'\)">\' \. fn_novoton_holidays_fold_chevron\(\) \. \'[A-Z]/', $page), 'every section, the arrow before its name');
            self::assertStringContainsString('btn.classList.toggle("open",el.classList.contains("open"));', $page);
            self::assertStringContainsString('.collapsible-toggle.open .travel-fold-chevron { transform: rotate(90deg); }', $page);
            self::assertStringContainsString('.collapsible-content:not(.open) { display: none; }', $page);
            self::assertMatchesRegularExpression('/\.collapsible-toggle \{[^}]*display: inline-flex; align-items: center;/', $page);
        }

        /** The price check's debug fold, on the stream pages' CSS. */
        public function testThePriceChecksDebugFoldsWithIt(): void
        {
            self::assertStringContainsString(
                'echo \'<details><summary class="travel-fold">\' . fn_novoton_holidays_fold_chevron() . \'Debug: first resort request/response</summary>\';',
                self::read('controllers/backend/novoton_prices.php'),
            );

            $css = self::read('functions/helpers.php');
            self::assertStringContainsString('summary.travel-fold { display: flex; align-items: center; gap: 4px; list-style: none; cursor: pointer; }', $css);
            self::assertStringContainsString('summary.travel-fold::-webkit-details-marker { display: none; }', $css);
            self::assertStringContainsString('details[open] > summary > .travel-fold-chevron { transform: rotate(90deg); }', $css);
            self::assertStringContainsString('@media (prefers-reduced-motion: reduce) { .travel-fold-chevron { transition: none; } }', $css);
        }

        /**
         * No fold of Novoton's admin draws ▶ in text or keeps the browser's
         * marker. (The ▲ / ▼ in the Hotels list's headings say which way it
         * is sorted, as on CS-Cart's own lists: not a fold.)
         */
        public function testNoOtherArrowIsLeft(): void
        {
            $files = glob(dirname(__DIR__, 3) . '/controllers/backend/*.php') ?: [];
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(dirname(__DIR__, 6) . '/design/backend/templates/addons/novoton_holidays', \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'tpl') {
                    $files[] = $file->getPathname();
                }
            }
            self::assertGreaterThan(20, count($files));

            foreach ($files as $file) {
                $src = (string) file_get_contents($file);
                self::assertDoesNotMatchRegularExpression('/&#9654;|&#x25B6;|\x{25B6}/ui', $src, basename($file));
                preg_match_all('/<summary\b[^>]*>/', $src, $m);
                foreach ($m[0] as $tag) {
                    self::assertStringContainsString('travel-fold', $tag, basename($file) . ': ' . $tag);
                }
            }
        }
    }
}
