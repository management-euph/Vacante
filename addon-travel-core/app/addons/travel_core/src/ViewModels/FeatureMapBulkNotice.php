<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapBulk;
use Tygh\Addons\TravelCore\Services\FeatureMapBulkResult;

/**
 * The notices after one of Feature Mappings' bulk actions: what changed,
 * with an Undo link when it can be undone, and a warning for what was left
 * as it was (a fixed list's values, which can't be deleted; values that
 * could not be linked).
 *
 * Messages are HTML (CS-Cart shows a notice's message as is): the names in
 * them are escaped here.
 */
final class FeatureMapBulkNotice
{
    /**
     * @param string $typeLabel the feature's name ("Star Rating")
     * @param string $featureName the CS-Cart feature its values are written to ('' when none)
     * @param string $undoHref the Undo link's address ('' when it can't be undone)
     * @param (callable(string, array<string, string>): string)|null $translate a label's text (CS-Cart's __() when null)
     * @return list<array{0: 'N'|'W', 1: string}> [notification type, message]
     */
    public static function messages(
        FeatureMapBulkResult $result,
        string $typeLabel,
        string $featureName,
        string $undoHref,
        ?callable $translate = null,
    ): array {
        $translate ??= static fn (string $key, array $vars): string => TypeCoerce::toString(__($key, $vars));
        $vars = [
            '[count]' => (string) $result->changed,
            '[value]' => self::html($result->name),
            '[type]' => self::html($typeLabel),
            '[feature]' => self::html($featureName),
            '[aliases]' => (string) $result->aliases,
        ];
        $notices = [];

        $done = self::doneKey($result);
        if ($featureName === '' && in_array($done, ['travel_core.fm_done_linked', 'travel_core.fm_done_linked_one'], true)) {
            // "Link missing variants" on the dashboard: every feature's values
            $done = 'travel_core.fm_done_linked_all';
        }
        if ($done !== '') {
            $undo = $undoHref !== '' && $result->undo !== []
                ? ' <a class="cm-post" href="' . self::html($undoHref) . '">' . $translate('travel_core.fm_done_undo', []) . '</a>'
                : '';
            $notices[] = ['N', $translate($done, $vars) . $undo];
        }

        if ($result->action === FeatureMapBulk::DELETE && $result->unchanged > 0) {
            $notices[] = ['W', $translate('travel_core.fm_done_kept_fixed', ['[count]' => (string) $result->unchanged] + $vars)];
        }
        if ($result->action === FeatureMapBulk::LINK && $result->failed > 0) {
            $notices[] = ['W', $translate('travel_core.fm_done_link_failed', ['[count]' => (string) $result->failed] + $vars)];
        }

        return $notices;
    }

    /** The language key of the main notice ('' when there is none). */
    public static function doneKey(FeatureMapBulkResult $result): string
    {
        $one = $result->changed === 1 && $result->name !== '';

        return match ($result->action) {
            FeatureMapBulk::ACTIVATE => $result->changed === 0
                ? 'travel_core.fm_done_none_active'
                : ($one ? 'travel_core.fm_done_activated_one' : 'travel_core.fm_done_activated'),
            FeatureMapBulk::DEACTIVATE => $result->changed === 0
                ? 'travel_core.fm_done_none_disabled'
                : ($one ? 'travel_core.fm_done_disabled_one' : 'travel_core.fm_done_disabled'),
            FeatureMapBulk::DELETE => $result->changed === 0
                ? ''
                : ($one ? 'travel_core.fm_done_deleted_one' : 'travel_core.fm_done_deleted'),
            FeatureMapBulk::LINK => match (true) {
                $result->changed === 0 => $result->failed === 0 ? 'travel_core.fm_done_link_none' : '',
                $one => 'travel_core.fm_done_linked_one',
                default => 'travel_core.fm_done_linked',
            },
            default => '',
        };
    }

    private static function html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
