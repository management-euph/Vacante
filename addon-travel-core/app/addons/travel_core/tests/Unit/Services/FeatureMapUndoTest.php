<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Helpers\SessionAccessor;
use Tygh\Addons\TravelCore\Services\FeatureMapUndo;

/**
 * The Undo link of Feature Mappings' last bulk action: kept in the admin's
 * session, used once, only by the link of that action's notice.
 */
final class FeatureMapUndoTest extends TestCase
{
    /** @var array<array-key, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->saved = $_SESSION ?? [];
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->saved;
    }

    public function testTheLastActionIsUndoneOnce(): void
    {
        $undo = new FeatureMapUndo(new SessionAccessor());
        $token = $undo->remember([3 => ['status' => 'A']]);

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $token);
        self::assertSame([3 => ['status' => 'A']], $undo->take($token));
        self::assertNull($undo->take($token), 'already undone');
        self::assertArrayNotHasKey(FeatureMapUndo::KEY, $_SESSION);
    }

    public function testAnOlderNoticesLinkUndoesNothing(): void
    {
        $undo = new FeatureMapUndo(new SessionAccessor());
        $old = $undo->remember([1 => ['status' => 'D']]);
        $new = $undo->remember([2 => ['status' => 'A']]);

        self::assertNotSame($old, $new);
        self::assertNull($undo->take($old));
        self::assertNull($undo->take(''));
        self::assertSame([2 => ['status' => 'A']], $undo->take($new), 'the last action stays undoable');
    }

    public function testASessionWithoutOneUndoesNothing(): void
    {
        $_SESSION[FeatureMapUndo::KEY] = 'broken';

        self::assertNull((new FeatureMapUndo(new SessionAccessor()))->take('abc'));
    }
}
