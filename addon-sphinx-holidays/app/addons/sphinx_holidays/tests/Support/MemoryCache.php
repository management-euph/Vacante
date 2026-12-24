<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Support;

use Tygh\Addons\TravelCore\Contracts\CacheServiceInterface;

/** A cache that lives as long as the test; $ttls says for how long each value was kept. */
final class MemoryCache implements CacheServiceInterface
{
    /** @var array<string, mixed> */
    public array $values = [];

    /** @var array<string, int|null> */
    public array $ttls = [];

    #[\Override]
    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    #[\Override]
    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $this->values[$key] = $value;
        $this->ttls[$key] = $ttl;

        return true;
    }

    #[\Override]
    public function delete(string $key): bool
    {
        unset($this->values[$key], $this->ttls[$key]);

        return true;
    }

    #[\Override]
    public function cleanup(): int
    {
        return 0;
    }
}
