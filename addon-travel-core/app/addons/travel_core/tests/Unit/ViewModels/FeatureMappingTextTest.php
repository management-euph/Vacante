<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\LabelStub;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingText;

/**
 * The Feature Mappings checks in words: every sentence has its text and its
 * placeholders in both languages.
 */
final class FeatureMappingTextTest extends TestCase
{
    protected function setUp(): void
    {
        LabelStub::use('en');
    }

    protected function tearDown(): void
    {
        LabelStub::reset();
    }

    /** @return array{tab: string, field: string, values: int, value: string} */
    private static function used(string $tab, string $field, int $values = 0, string $value = ''): array
    {
        return ['tab' => $tab, 'field' => $field, 'values' => $values, 'value' => $value];
    }

    public function testWhatAFeatureIsUsedFor(): void
    {
        self::assertSame('Packages › Transport', FeatureMappingText::uses([self::used('packages', 'transport')]));
        self::assertSame('Transport', FeatureMappingText::uses([self::used('packages', 'transport')], 'packages'), 'on its own tab');
        self::assertSame(
            'Hotels › Hotel facilities, Room facilities, Packages › Transport',
            FeatureMappingText::uses([self::used('hotels', 'hotel_facility'), self::used('hotels', 'room_facility'), self::used('packages', 'transport')]),
        );
        self::assertSame(
            'Nights, Hotels › City, Circuits › Transport',
            FeatureMappingText::uses([self::used('hotels', 'city'), self::used('circuits', 'transport'), self::used('packages', 'nights')], 'packages'),
            'this tab\'s own first, as the script writes them',
        );
        self::assertSame('Hotels › Hotel facilities: Spa', FeatureMappingText::uses([self::used('hotels', 'hotel_facility', 1, 'Spa')]));
        self::assertSame('Hotels › Hotel facilities (3 values)', FeatureMappingText::uses([self::used('hotels', 'hotel_facility', 3)]));
        self::assertSame('', FeatureMappingText::uses([]));
    }

    public function testWhatIsWrongWithARow(): void
    {
        $problem = static fn (string $kind, array $clashes = [], string $need = 'list'): array => ['kind' => $kind, 'clashes' => $clashes, 'need' => $need];
        $text = static fn (array $of, string $field = 'transport'): string => FeatureMappingText::problem($of, FeatureUses::CIRCUITS, $field, 99);

        self::assertSame('', $text($problem(FeatureMappingChecks::NO_FEATURE)));
        self::assertSame('Feature #99 no longer exists. Choose another one.', $text($problem(FeatureMappingChecks::GONE)));
        self::assertSame('Also used by Packages › Transport. Change one of the two.', $text($problem(FeatureMappingChecks::SHARED, [self::used('packages', 'transport')])));
        self::assertSame(
            'Also used by Tags, Packages › Transport. Each detail needs a feature of its own.',
            $text($problem(FeatureMappingChecks::SHARED, [self::used('circuits', 'tags'), self::used('packages', 'transport')])),
        );
        foreach (['list', 'number', 'checkbox'] as $need) {
            self::assertStringStartsWith('Cannot hold this', $text($problem(FeatureMappingChecks::STYLE, [], $need)), $need);
        }
        self::assertSame('None of its values is linked to a month yet. Link them under Month values.', $text($problem(FeatureMappingChecks::NOT_LINKED), 'month'));
    }

    /** Every detail has a name on its tab, and every sentence its placeholders, in both languages. */
    public function testEveryTextInBothLanguages(): void
    {
        $details = [
            FeatureUses::HOTELS => array_keys(HotelFeatureSettings::FIELDS),
            FeatureUses::CIRCUITS => CircuitFeatureConfig::FIELDS,
            FeatureUses::PACKAGES => PackageFeatureConfig::FIELDS,
        ];
        foreach (['en', 'ro'] as $lang) {
            LabelStub::use($lang);
            foreach ($details as $tab => $fields) {
                foreach ($fields as $field) {
                    self::assertStringNotContainsString('?', FeatureMappingText::detail($tab, $field), "{$lang}: {$tab}.{$field}");
                }
            }
        }

        $placeholders = [
            'fgu_used' => ['[use]'],
            'fgu_values' => ['[detail]', '[count]'],
            'fgu_also_one' => ['[use]'],
            'fgu_also_many' => ['[use]'],
            'fgu_not_linked_transport' => [],
            'fgu_not_linked_month' => [],
            'fgu_tab_count' => ['[count]'],
            'fgu_attention_unset' => ['[details]'],
            'fgu_attention_own_values' => ['[detail]', '[count]'],
            'fgu_attention_none_circuits' => ['[count]'],
            'fgu_attention_none_packages' => ['[count]'],
            'fgu_style_list' => [],
            'fgu_style_list_many' => [],
            'fgu_style_number' => [],
            'fgu_style_checkbox' => [],
            'fga_title' => [],
            'fga_writes' => ['[count]', '[total]', '[features]'],
            'fga_writes_none' => [],
            'fga_same_feature' => ['[details]', '[id]'],
            'fga_skips_all' => ['[count]'],
            'fga_skips_rest' => ['[count]'],
            'fga_skips_no_feature' => ['[details]'],
            'fga_skips_gone' => ['[details]'],
            'fga_skips_shared' => ['[details]'],
            'fga_skips_style' => ['[details]'],
            'fga_skips_not_linked' => ['[details]'],
            'fga_partly' => ['[detail]', '[linked]', '[unlinked]', '[unlinked]'],
            'fga_months' => ['[detail]', '[count]'],
            'fga_save_first' => [],
        ];
        /** @var array<string, array<string, string>> $labels */
        $labels = require dirname(__DIR__, 3) . '/lang_keys.php';
        $ours = array_filter(array_keys($labels), static fn (string $key): bool => preg_match('/^travel_core\.fg[ua]_/', $key) === 1);
        self::assertEqualsCanonicalizing(array_map(static fn (string $key): string => 'travel_core.' . $key, array_keys($placeholders)), $ours, 'the list above names them all');
        foreach ($placeholders as $key => $expected) {
            foreach (['en', 'ro'] as $lang) {
                preg_match_all('/\[[a-z]+\]/', $labels['travel_core.' . $key][$lang], $m);
                self::assertEqualsCanonicalizing($expected, $m[0], "{$lang}: {$key}");
            }
        }
    }
}
