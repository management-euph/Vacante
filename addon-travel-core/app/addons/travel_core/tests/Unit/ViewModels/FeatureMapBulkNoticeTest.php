<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureMapBulk;
use Tygh\Addons\TravelCore\Services\FeatureMapBulkResult;
use Tygh\Addons\TravelCore\ViewModels\FeatureMapBulkNotice;

/**
 * The notices after one of Feature Mappings' bulk actions: what changed and
 * its Undo, and a warning for what stayed (a fixed list's standard values,
 * values that could not be linked).
 */
final class FeatureMapBulkNoticeTest extends TestCase
{
    /**
     * @return list<array{0: 'N'|'W', 1: string}>
     */
    private static function messages(FeatureMapBulkResult $result, string $feature = 'Meals', string $undoHref = ''): array
    {
        return FeatureMapBulkNotice::messages(
            $result,
            'Meal Plan',
            $feature,
            $undoHref,
            // "key{[name]=value,...}": which label, with what
            static function (string $key, array $vars): string {
                $pairs = [];
                foreach ($vars as $name => $value) {
                    $pairs[] = $name . '=' . $value;
                }

                return $key . ($pairs === [] ? '' : '{' . implode(',', $pairs) . '}');
            },
        );
    }

    public function testDisablingSaysHowManyWithAnUndoLink(): void
    {
        $result = new FeatureMapBulkResult(FeatureMapBulk::DEACTIVATE, selected: 3, changed: 3, undo: [1 => ['status' => 'A']]);

        self::assertSame([[
            'N',
            'travel_core.fm_done_disabled{[count]=3,[value]=,[type]=Meal Plan,[feature]=Meals,[aliases]=0}'
            . ' <a class="cm-post" href="admin.php?dispatch=travel_feature_mappings.undo&amp;token=ab">travel_core.fm_done_undo</a>',
        ]], self::messages($result, undoHref: 'admin.php?dispatch=travel_feature_mappings.undo&token=ab'));
    }

    public function testOneValueIsNamedAndEscaped(): void
    {
        $result = new FeatureMapBulkResult(FeatureMapBulk::ACTIVATE, selected: 1, changed: 1, name: '<b>All Inclusive</b>');

        [[$type, $message]] = self::messages($result);

        self::assertSame('N', $type);
        self::assertStringStartsWith('travel_core.fm_done_activated_one{', $message);
        self::assertStringContainsString('[value]=&lt;b&gt;All Inclusive&lt;/b&gt;', $message);
        self::assertStringNotContainsString('cm-post', $message, 'no Undo without its link');
    }

    public function testNothingChangedSaysSo(): void
    {
        self::assertSame('travel_core.fm_done_none_active', FeatureMapBulkNotice::doneKey(new FeatureMapBulkResult(FeatureMapBulk::ACTIVATE, selected: 2, unchanged: 2)));
        self::assertSame('travel_core.fm_done_none_disabled', FeatureMapBulkNotice::doneKey(new FeatureMapBulkResult(FeatureMapBulk::DEACTIVATE, selected: 2, unchanged: 2)));
        self::assertSame('travel_core.fm_done_link_none', FeatureMapBulkNotice::doneKey(new FeatureMapBulkResult(FeatureMapBulk::LINK, selected: 2, unchanged: 2)));
        self::assertSame('', FeatureMapBulkNotice::doneKey(new FeatureMapBulkResult('drop')));
    }

    public function testDeletingFromAFixedListWarnsAboutTheStandardValuesItKept(): void
    {
        $result = new FeatureMapBulkResult(FeatureMapBulk::DELETE, selected: 5, changed: 2, unchanged: 3, aliases: 6);

        $messages = self::messages($result, undoHref: 'unused');

        self::assertSame(['N', 'W'], array_column($messages, 0));
        self::assertSame('travel_core.fm_done_deleted{[count]=2,[value]=,[type]=Meal Plan,[feature]=Meals,[aliases]=6}', $messages[0][1], 'a delete has no Undo');
        self::assertSame('travel_core.fm_done_kept_fixed{[count]=3,[value]=,[type]=Meal Plan,[feature]=Meals,[aliases]=6}', $messages[1][1]);
    }

    public function testDeletingOnlyStandardValuesOnlyWarns(): void
    {
        $messages = self::messages(new FeatureMapBulkResult(FeatureMapBulk::DELETE, selected: 2, unchanged: 2));

        self::assertSame(['W'], array_column($messages, 0));
        self::assertStringStartsWith('travel_core.fm_done_kept_fixed{[count]=2,', $messages[0][1]);
    }

    public function testLinkingSaysWhatFailed(): void
    {
        $messages = self::messages(new FeatureMapBulkResult(FeatureMapBulk::LINK, selected: 5, changed: 3, failed: 2));

        self::assertSame(['N', 'W'], array_column($messages, 0));
        self::assertStringStartsWith('travel_core.fm_done_linked{[count]=3,', $messages[0][1]);
        self::assertStringStartsWith('travel_core.fm_done_link_failed{[count]=2,', $messages[1][1]);

        $failedOnly = self::messages(new FeatureMapBulkResult(FeatureMapBulk::LINK, selected: 1, failed: 1));
        self::assertSame(['W'], array_column($failedOnly, 0), 'not "no value to link" as well');
    }

    public function testLinkingEveryFeatureFromTheDashboardNamesNone(): void
    {
        $messages = self::messages(new FeatureMapBulkResult(FeatureMapBulk::LINK, selected: 4, changed: 4), feature: '');

        self::assertStringStartsWith('travel_core.fm_done_linked_all{[count]=4,', $messages[0][1]);

        $one = self::messages(new FeatureMapBulkResult(FeatureMapBulk::LINK, selected: 1, changed: 1, name: 'Twin'), feature: '');
        self::assertStringStartsWith('travel_core.fm_done_linked_all{[count]=1,', $one[0][1]);
    }
}
