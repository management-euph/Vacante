<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\SessionAccessor;

/**
 * The Undo of Feature Mappings' last bulk action, kept in the admin's
 * session: what the action changed (FeatureMapBulkResult::$undo) under a
 * token that the notice's Undo link carries. One Undo at a time, used once;
 * the next action replaces it.
 */
final class FeatureMapUndo
{
    public const string KEY = 'travel_core_fm_undo';

    public function __construct(private readonly SessionAccessor $session)
    {
    }

    /**
     * @param array<int, array<string, int|string|null>> $rows map_id => fields
     * @return string the token for the Undo link
     */
    public function remember(array $rows): string
    {
        $token = bin2hex(random_bytes(8));
        $this->session->set(self::KEY, ['token' => $token, 'rows' => $rows]);

        return $token;
    }

    /**
     * The rows to put back, once; null when the token is not the last
     * action's (an older notice, or already undone).
     *
     * @return array<array-key, mixed>|null
     */
    public function take(string $token): ?array
    {
        $stored = $this->session->get(self::KEY);
        if ($token === '' || !is_array($stored) || !is_string($stored['token'] ?? null) || !hash_equals($stored['token'], $token)) {
            return null;
        }
        $this->session->unset(self::KEY);

        return is_array($stored['rows'] ?? null) ? $stored['rows'] : null;
    }
}
