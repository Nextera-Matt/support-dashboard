<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Cache;

/** The L1 tier. Small on purpose, so the cache can be tested without APCu. */
interface MemoryStore
{
    /** Returns null when there is no entry. */
    public function get(string $key): mixed;

    /** @param array<string, mixed> $entry */
    public function set(string $key, array $entry, int $ttlSeconds): void;

    public function delete(string $key): void;
}
