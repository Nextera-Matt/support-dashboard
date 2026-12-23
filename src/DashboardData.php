<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use NexteraMatt\SupportDashboard\Ticket\SourceResult;
use NexteraMatt\SupportDashboard\Ticket\Ticket;

/** Everything the dashboard page shows, already limited to what the user may see. */
final readonly class DashboardData
{
    /**
     * @param list<Ticket> $tickets
     * @param array<string, int> $byPriority open tickets per priority
     * @param list<SourceResult> $sources
     * @param array<string, string> $userNames name by user ID
     * @param list<array{name: string, team: string, open: int, pressing: int}>|null $workload null if not permitted
     * @param array<string, array{memory: ?int, file: ?int}>|null $cacheStatus null if not permitted
     */
    public function __construct(
        public string $scope,
        public array $tickets,
        public array $byPriority,
        public array $sources,
        public float $milliseconds,
        public array $userNames,
        public ?array $workload,
        public ?array $cacheStatus,
    ) {
    }

    /** @return list<string> */
    public function failedSources(): array
    {
        $failed = array_filter($this->sources, static fn (SourceResult $source): bool => $source->failed());

        return array_values(array_map(static fn (SourceResult $source): string => $source->label, $failed));
    }

    public function allSourcesFailed(): bool
    {
        return count($this->failedSources()) === count($this->sources);
    }
}
