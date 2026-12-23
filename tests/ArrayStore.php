<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Cache\MemoryStore;

/** In-process stand-in for APCu. It ignores the TTL: the cache checks expiry itself. */
final class ArrayStore implements MemoryStore
{
    /** @var array<string, mixed> */
    public array $entries = [];

    public function get(string $key): mixed
    {
        return $this->entries[$key] ?? null;
    }

    public function set(string $key, array $entry, int $ttlSeconds): void
    {
        $this->entries[$key] = $entry;
    }

    public function delete(string $key): void
    {
        unset($this->entries[$key]);
    }
}
