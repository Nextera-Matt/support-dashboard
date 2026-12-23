<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Auth;

use NexteraMatt\SupportDashboard\Ticket\Ticket;

/**
 * Three roles, each seeing progressively more. Anything not listed is denied,
 * including a role or permission that does not exist.
 */
final class Rbac
{
    public const string VIEW_OWN_TICKETS = 'view_own_tickets';
    public const string VIEW_TEAM_TICKETS = 'view_team_tickets';
    public const string VIEW_ALL_TICKETS = 'view_all_tickets';
    public const string VIEW_WORKLOAD = 'view_workload';
    public const string MANAGE_CACHE = 'manage_cache';

    private const array PERMISSIONS = [
        'engineer' => [self::VIEW_OWN_TICKETS, self::VIEW_TEAM_TICKETS],
        'team_lead' => [self::VIEW_ALL_TICKETS, self::VIEW_WORKLOAD],
        'admin' => [self::VIEW_ALL_TICKETS, self::VIEW_WORKLOAD, self::MANAGE_CACHE],
    ];

    public static function can(User $user, string $permission): bool
    {
        return in_array($permission, self::PERMISSIONS[$user->role] ?? [], true);
    }

    public static function canViewAnyTickets(User $user): bool
    {
        return self::can($user, self::VIEW_OWN_TICKETS)
            || self::can($user, self::VIEW_TEAM_TICKETS)
            || self::can($user, self::VIEW_ALL_TICKETS);
    }

    public static function canViewTicket(User $user, Ticket $ticket): bool
    {
        return self::can($user, self::VIEW_ALL_TICKETS)
            || (self::can($user, self::VIEW_OWN_TICKETS) && $ticket->assigneeId === $user->id)
            || (self::can($user, self::VIEW_TEAM_TICKETS) && $ticket->team === $user->team);
    }
}
