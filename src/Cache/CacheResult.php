<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Cache;

/** @template-covariant T */
final readonly class CacheResult
{
    /** @param T $value */
    public function __construct(public mixed $value, public CacheTier $tier)
    {
    }
}
