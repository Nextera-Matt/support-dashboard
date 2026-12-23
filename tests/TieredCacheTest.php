<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Cache\CacheResult;
use NexteraMatt\SupportDashboard\Cache\CacheTier;
use NexteraMatt\SupportDashboard\Cache\MemoryStore;
use NexteraMatt\SupportDashboard\Cache\NullStore;
use NexteraMatt\SupportDashboard\Cache\TieredCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

final class TieredCacheTest extends TestCase
{
    use TempDir;
    use CapturesErrorLog;

    private int $now = 1_000_000;
    private int $loads = 0;

    public function testReadsFallThroughTheTiers(): void
    {
        $memory = new ArrayStore();
        $cache = $this->cache($memory);

        self::assertSame(CacheTier::Upstream, $this->read($cache)->tier);
        self::assertSame(CacheTier::Memory, $this->read($cache)->tier);

        $memory->entries = [];
        self::assertSame(CacheTier::File, $this->read($cache)->tier);
        self::assertSame(CacheTier::Memory, $this->read($cache)->tier, 'an L2 hit refills L1');
        self::assertSame(1, $this->loads);
    }

    public function testEachTierExpires(): void
    {
        $cache = $this->cache(new ArrayStore());
        $this->read($cache);

        $this->now += 30;
        self::assertSame(CacheTier::File, $this->read($cache)->tier);
        $this->now += 269;
        self::assertSame(CacheTier::File, $this->read($cache)->tier);
        $this->now += 1;
        self::assertSame(CacheTier::Upstream, $this->read($cache)->tier, 'L1 must not outlive L2');
    }

    public function testWorksWithoutAMemoryStore(): void
    {
        $cache = $this->cache(new NullStore());

        self::assertSame(CacheTier::Upstream, $this->read($cache)->tier);
        self::assertSame(CacheTier::File, $this->read($cache)->tier);
        self::assertSame(['memory' => null, 'file' => 300], $cache->status('key'));
    }

    #[DataProvider('damagedFiles')]
    public function testDamagedFileIsAMissAndIsReplaced(string $contents): void
    {
        $cache = $this->cache(new NullStore());
        $this->read($cache);
        file_put_contents($this->cacheFile(), $contents);

        $this->logFrom(function () use ($cache): void {
            $result = $this->read($cache);
            self::assertSame(CacheTier::Upstream, $result->tier);
            self::assertSame('fresh', $result->value);
        });
        self::assertSame(CacheTier::File, $this->read($cache)->tier);
    }

    /** @return array<string, array{string}> */
    public static function damagedFiles(): array
    {
        return [
            'empty' => [''],
            'cut short' => ['{"key":"key","expires":10001'],
            'binary' => ["\x00\xff\x13"],
            'not an object' => ['42'],
            'no value' => ['{"key":"key","expires":1000100}'],
            'expiry of the wrong type' => ['{"key":"key","expires":"1000100","value":["old"]}'],
            'expiry too far ahead' => ['{"key":"key","expires":9999999,"value":["old"]}'],
            'another key' => ['{"key":"other","expires":1000100,"value":["old"]}'],
            'value the caller rejects' => ['{"key":"key","expires":1000100,"value":[]}'],
        ];
    }

    public function testDamagedMemoryEntryFallsBackToTheFile(): void
    {
        $memory = new ArrayStore();
        $cache = $this->cache($memory);
        $this->read($cache);
        $memory->entries['key'] = 'garbage';

        self::assertSame(CacheTier::File, $this->read($cache)->tier);
    }

    public function testFailureIsNotCached(): void
    {
        $cache = $this->cache(new ArrayStore());
        try {
            $cache->remember('key', static fn (): array => throw new RuntimeException('down'), self::hydrate(...));
            self::fail('The exception should reach the caller');
        } catch (RuntimeException $e) {
            self::assertSame('down', $e->getMessage());
        }

        self::assertSame(['memory' => null, 'file' => null], $cache->status('key'));
        self::assertSame(CacheTier::Upstream, $this->read($cache)->tier, 'the lock was released');
    }

    public function testForgetClearsBothTiers(): void
    {
        $cache = $this->cache(new ArrayStore());
        $this->read($cache);
        self::assertSame(['memory' => 30, 'file' => 300], $cache->status('key'));

        $cache->forget('key');
        self::assertSame(['memory' => null, 'file' => null], $cache->status('key'));
        self::assertSame(CacheTier::Upstream, $this->read($cache)->tier);
    }

    public function testUnusableDirectoryDoesNotBreakTheRead(): void
    {
        file_put_contents($this->dir . '/file', '');
        $cache = new TieredCache(new NullStore(), $this->dir . '/file/cache');

        $log = $this->logFrom(function () use ($cache): void {
            self::assertSame('fresh', $this->read($cache)->value);
        });
        self::assertStringContainsString('could not create a file', $log);
    }

    public function testNoTemporaryFilesAreLeft(): void
    {
        $this->read($this->cache(new NullStore()));

        self::assertSame([], glob($this->dir . '/tmp*'));
    }

    public function testLoadsWithoutTheLockWhenItCannotBeHadInTime(): void
    {
        $cache = new TieredCache(new NullStore(), $this->dir, lockWaitMs: 50);
        $holder = fopen($this->cacheFile() . '.lock', 'c');
        self::assertIsResource($holder);
        flock($holder, LOCK_EX);

        self::assertSame(CacheTier::Upstream, $this->read($cache)->tier);
    }

    public function testOneOfManyProcessesLoads(): void
    {
        $children = [];
        for ($i = 0; $i < 8; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                (new TieredCache(new NullStore(), $this->dir))->remember('key', function (): array {
                    file_put_contents($this->dir . '/loads', 'x', FILE_APPEND | LOCK_EX);
                    usleep(200_000);
                    return ['fresh'];
                }, self::hydrate(...));
                posix_kill(posix_getpid(), SIGKILL); // Leave without running PHPUnit's shutdown code.
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        self::assertSame('x', file_get_contents($this->dir . '/loads'));
    }

    private function cache(MemoryStore $memory): TieredCache
    {
        return new TieredCache($memory, $this->dir, clock: fn (): int => $this->now);
    }

    /**
     * @phpstan-impure
     * @return CacheResult<string>
     */
    private function read(TieredCache $cache): CacheResult
    {
        return $cache->remember('key', function (): array {
            $this->loads++;
            return ['fresh'];
        }, self::hydrate(...));
    }

    /** @param array<mixed> $data */
    private static function hydrate(array $data): string
    {
        $value = $data[0] ?? null;

        return is_string($value) ? $value : throw new UnexpectedValueException('no string');
    }

    private function cacheFile(): string
    {
        return $this->dir . '/' . hash('sha256', 'key') . '.json';
    }
}
