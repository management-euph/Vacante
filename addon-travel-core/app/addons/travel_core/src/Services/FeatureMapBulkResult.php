<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * What one of Feature Mappings' bulk actions did (FeatureMapBulk), for its
 * notice and its Undo.
 */
final readonly class FeatureMapBulkResult
{
    /**
     * @param string $action FeatureMapBulk::ACTIVATE, DEACTIVATE, DELETE or LINK
     * @param int $selected the values found among the ones asked for
     * @param int $changed the values the action changed
     * @param int $unchanged the values it left as they were: already in that
     *                       state, already linked, or (delete) a fixed list's
     *                       standard values
     * @param int $failed (link) the values it could not link
     * @param int $aliases (delete) the provider values deleted with them
     * @param string $name the changed value's name, when it changed one
     * @param array<int, array<string, int|string|null>> $undo map_id => the fields that put it back
     */
    public function __construct(
        public string $action,
        public int $selected = 0,
        public int $changed = 0,
        public int $unchanged = 0,
        public int $failed = 0,
        public int $aliases = 0,
        public string $name = '',
        public array $undo = [],
    ) {
    }
}
