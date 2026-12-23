<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use InvalidArgumentException;

/** Settings, all optional, read from environment variables. */
final readonly class Config
{
    public function __construct(
        public string $varDir,
        public int $upstreamDelayMs = 400,
        public string $failSource = '',
        public int $l1TtlSeconds = 30,
        public int $l2TtlSeconds = 300,
    ) {
    }

    public static function fromEnvironment(string $defaultVarDir): self
    {
        return new self(
            varDir: self::string('DASHBOARD_VAR_DIR', $defaultVarDir),
            upstreamDelayMs: self::int('DASHBOARD_UPSTREAM_DELAY_MS', 400, 10_000),
            failSource: self::string('DASHBOARD_FAIL_SOURCE', ''),
            l1TtlSeconds: self::int('DASHBOARD_L1_TTL', 30, 86_400),
            l2TtlSeconds: self::int('DASHBOARD_L2_TTL', 300, 86_400),
        );
    }

    private static function string(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }

    private static function int(string $name, int $default, int $max): int
    {
        $value = filter_var(
            self::string($name, (string) $default),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => $max]],
        );
        if (!is_int($value)) {
            throw new InvalidArgumentException("{$name} must be a whole number from 0 to {$max}");
        }

        return $value;
    }
}
