<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Cache;

/** Shared memory that outlives a request, but not a restart of PHP. */
final readonly class ApcuStore implements MemoryStore
{
    /** @param string $prefix keeps separate installs on one server apart */
    public function __construct(private string $prefix)
    {
    }

    public static function isAvailable(): bool
    {
        return function_exists('apcu_enabled') && apcu_enabled();
    }

    public function get(string $key): mixed
    {
        $value = apcu_fetch($this->prefix . $key, $found);

        return $found ? $value : null;
    }

    public function set(string $key, array $entry, int $ttlSeconds): void
    {
        apcu_store($this->prefix . $key, $entry, $ttlSeconds);
    }

    public function delete(string $key): void
    {
        apcu_delete($this->prefix . $key);
    }
}
