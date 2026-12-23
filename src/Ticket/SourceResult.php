<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

use NexteraMatt\SupportDashboard\Cache\CacheTier;

/** What happened when one source was read. A null tier means it failed. */
final readonly class SourceResult
{
    public function __construct(
        public string $name,
        public string $label,
        public ?CacheTier $tier,
        public float $milliseconds,
    ) {
    }

    public function failed(): bool
    {
        return $this->tier === null;
    }
}
