<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Cache;

enum CacheTier: string
{
    case Memory = 'L1 memory';
    case File = 'L2 file';
    case Upstream = 'Upstream (not cached)';
}
