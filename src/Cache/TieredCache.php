<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Cache;

use Closure;
use JsonException;
use UnexpectedValueException;

/**
 * Two-tier read-through cache.
 *
 * L1 is shared memory with a short life. L2 is one JSON file per key with a
 * longer life, and survives a restart. A problem with the cache itself never
 * breaks a request: a bad entry is a miss, and a failed write is logged.
 */
final readonly class TieredCache
{
    private const int LOCK_POLL_MICROSECONDS = 20_000;

    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock */
    public function __construct(
        private MemoryStore $memory,
        private string $directory,
        private int $l1TtlSeconds = 30,
        private int $l2TtlSeconds = 300,
        private int $lockWaitMs = 10_000,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    /**
     * If $load throws, nothing is stored and the exception reaches the caller.
     *
     * @template T
     * @param Closure(): array<mixed> $load fetches the value as plain data
     * @param Closure(array<mixed>): T $hydrate builds the result, throwing UnexpectedValueException on bad data
     * @return CacheResult<T>
     */
    public function remember(string $key, Closure $load, Closure $hydrate): CacheResult
    {
        $hit = $this->lookup($key, $hydrate);
        if ($hit !== null) {
            return $hit;
        }

        // One process loads; the rest wait, then find its result in the cache.
        $lock = $this->acquireLock($key);
        try {
            $hit = $lock === null ? null : $this->lookup($key, $hydrate);
            if ($hit !== null) {
                return $hit;
            }

            $data = $load();
            $value = $hydrate($data);
            $this->store($key, $data);

            return new CacheResult($value, CacheTier::Upstream);
        } finally {
            if ($lock !== null) {
                fclose($lock);
            }
        }
    }

    public function forget(string $key): void
    {
        // L2 first, so a concurrent read cannot copy the old file back into L1.
        $path = $this->path($key);
        if (is_file($path) && !@unlink($path) && is_file($path)) {
            error_log("Cache: could not delete {$path}");
        }
        $this->memory->delete($key);
    }

    /** @return array{memory: ?int, file: ?int} seconds left in each tier, null when absent */
    public function status(string $key): array
    {
        $now = ($this->clock)();
        $memory = $this->validate($key, $this->memory->get($key), $this->l1TtlSeconds);
        $file = $this->validate($key, $this->readFile($key), $this->l2TtlSeconds);

        return [
            'memory' => $memory === null ? null : $memory['expires'] - $now,
            'file' => $file === null ? null : $file['expires'] - $now,
        ];
    }

    /**
     * @template T
     * @param Closure(array<mixed>): T $hydrate
     * @return CacheResult<T>|null
     */
    private function lookup(string $key, Closure $hydrate): ?CacheResult
    {
        $entry = $this->validate($key, $this->memory->get($key), $this->l1TtlSeconds);
        if ($entry !== null) {
            try {
                return new CacheResult($hydrate($entry['value']), CacheTier::Memory);
            } catch (UnexpectedValueException $e) {
                error_log("Cache: ignoring bad L1 entry for {$key}: {$e->getMessage()}");
            }
        }

        $entry = $this->validate($key, $this->readFile($key), $this->l2TtlSeconds);
        if ($entry !== null) {
            try {
                $result = new CacheResult($hydrate($entry['value']), CacheTier::File);
                $this->storeInMemory($key, $entry['value'], $entry['expires']);

                return $result;
            } catch (UnexpectedValueException $e) {
                error_log("Cache: ignoring bad L2 entry for {$key}: {$e->getMessage()}");
            }
        }

        return null;
    }

    /**
     * Accepts an entry only if it is well formed, belongs to this key and
     * expires within the time this cache could have given it.
     *
     * @return array{expires: int, value: array<mixed>}|null
     */
    private function validate(string $key, mixed $entry, int $maxTtl): ?array
    {
        if (!is_array($entry) || ($entry['key'] ?? null) !== $key) {
            return null;
        }
        $expires = $entry['expires'] ?? null;
        $value = $entry['value'] ?? null;
        if (!is_int($expires) || !is_array($value)) {
            return null;
        }
        $now = ($this->clock)();
        if ($expires <= $now || $expires > $now + $maxTtl) {
            return null;
        }

        return ['expires' => $expires, 'value' => $value];
    }

    /** @param array<mixed> $value */
    private function store(string $key, array $value): void
    {
        $expires = ($this->clock)() + $this->l2TtlSeconds;
        $this->storeInMemory($key, $value, $expires);

        try {
            $json = json_encode(['key' => $key, 'expires' => $expires, 'value' => $value], JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            error_log("Cache: could not encode {$key}: {$e->getMessage()}");
            return;
        }

        // Write to a temporary file and rename it, so readers see the old
        // entry or the new one, never half of one.
        $path = $this->path($key);
        $temp = $this->ensureDirectory() ? @tempnam($this->directory, 'tmp') : false;
        if ($temp === false) {
            error_log("Cache: could not create a file in {$this->directory}");
            return;
        }
        if (@file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $path)) {
            @unlink($temp);
            error_log("Cache: could not write {$path}");
        }
    }

    /**
     * L1 never outlives the L2 entry it came from.
     *
     * @param array<mixed> $value
     */
    private function storeInMemory(string $key, array $value, int $l2Expires): void
    {
        $now = ($this->clock)();
        $expires = min($now + $this->l1TtlSeconds, $l2Expires);
        if ($expires > $now) {
            $this->memory->set($key, ['key' => $key, 'expires' => $expires, 'value' => $value], $expires - $now);
        }
    }

    private function readFile(string $key): mixed
    {
        $path = $this->path($key);
        $json = is_file($path) ? @file_get_contents($path) : false;

        return $json === false ? null : json_decode($json, true);
    }

    /**
     * Returns null if the lock cannot be had in time. The caller then loads
     * without it: a slow answer is better than none.
     *
     * @return resource|null
     */
    private function acquireLock(string $key)
    {
        $handle = $this->ensureDirectory() ? @fopen($this->path($key) . '.lock', 'c') : false;
        if ($handle === false) {
            return null;
        }

        $deadline = hrtime(true) + $this->lockWaitMs * 1_000_000;
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if (hrtime(true) >= $deadline) {
                fclose($handle);
                return null;
            }
            usleep(self::LOCK_POLL_MICROSECONDS);
        }

        return $handle;
    }

    private function ensureDirectory(): bool
    {
        return is_dir($this->directory) || @mkdir($this->directory, 0700, true) || is_dir($this->directory);
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.json';
    }
}
