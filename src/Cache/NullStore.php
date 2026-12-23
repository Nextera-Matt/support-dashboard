<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Cache;

/** Used when APCu is not available: every read misses and L2 does the work. */
final class NullStore implements MemoryStore
{
    public function get(string $key): mixed
    {
        return null;
    }

    public function set(string $key, array $entry, int $ttlSeconds): void
    {
    }

    public function delete(string $key): void
    {
    }
}
