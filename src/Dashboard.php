<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use NexteraMatt\SupportDashboard\Auth\Rbac;
use NexteraMatt\SupportDashboard\Auth\User;
use NexteraMatt\SupportDashboard\Auth\UserDirectory;
use NexteraMatt\SupportDashboard\Http\HttpException;
use NexteraMatt\SupportDashboard\Ticket\Priority;
use NexteraMatt\SupportDashboard\Ticket\Ticket;
use NexteraMatt\SupportDashboard\Ticket\TicketAggregator;

/** Builds one user's view. Permissions are applied here, after the shared cache. */
final readonly class Dashboard
{
    public function __construct(private TicketAggregator $aggregator, private UserDirectory $users)
    {
    }

    public function dataFor(User $user): DashboardData
    {
        if (!Rbac::canViewAnyTickets($user)) {
            throw new HttpException(403, 'Your role does not allow you to view tickets.');
        }

        $start = hrtime(true);
        $collected = $this->aggregator->collect();
        $milliseconds = (hrtime(true) - $start) / 1e6;

        // Everything below uses the filtered list, so totals cannot leak what rows do not show.
        $tickets = array_values(array_filter(
            $collected['tickets'],
            static fn (Ticket $ticket): bool => Rbac::canViewTicket($user, $ticket),
        ));

        $byPriority = [];
        foreach (Priority::cases() as $priority) {
            $byPriority[$priority->value] = 0;
        }
        foreach ($tickets as $ticket) {
            $byPriority[$ticket->priority->value]++;
        }

        $users = $this->users->all();

        return new DashboardData(
            scope: Rbac::can($user, Rbac::VIEW_ALL_TICKETS)
                ? 'All teams'
                : "Assigned to you, or in the {$user->team} team",
            tickets: $tickets,
            byPriority: $byPriority,
            sources: $collected['sources'],
            milliseconds: $milliseconds,
            userNames: array_column($users, 'name', 'id'),
            workload: Rbac::can($user, Rbac::VIEW_WORKLOAD) ? self::workload($tickets, $users) : null,
            cacheStatus: Rbac::can($user, Rbac::MANAGE_CACHE) ? $this->aggregator->cacheStatus() : null,
        );
    }

    public function clearCache(User $user): void
    {
        if (!Rbac::can($user, Rbac::MANAGE_CACHE)) {
            throw new HttpException(403, 'Your role does not allow you to clear the cache.');
        }
        $this->aggregator->clearCache();
    }

    /**
     * @param list<Ticket> $tickets
     * @param list<User> $users
     * @return list<array{name: string, team: string, open: int, pressing: int}>
     */
    private static function workload(array $tickets, array $users): array
    {
        $rows = [];
        foreach ($users as $user) {
            if ($user->role === 'engineer') {
                $rows[] = self::workloadRow($user->name, $user->team ?? '', $user->id, $tickets);
            }
        }
        $rows[] = self::workloadRow('Unassigned', '', null, $tickets);

        return $rows;
    }

    /**
     * @param list<Ticket> $tickets
     * @return array{name: string, team: string, open: int, pressing: int}
     */
    private static function workloadRow(string $name, string $team, ?string $assigneeId, array $tickets): array
    {
        $own = array_filter($tickets, static fn (Ticket $ticket): bool => $ticket->assigneeId === $assigneeId);
        $pressing = array_filter($own, static fn (Ticket $ticket): bool =>
            in_array($ticket->priority, [Priority::Urgent, Priority::High], true));

        return ['name' => $name, 'team' => $team, 'open' => count($own), 'pressing' => count($pressing)];
    }
}
