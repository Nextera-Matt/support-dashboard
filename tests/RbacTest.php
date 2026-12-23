<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Auth\Rbac;
use NexteraMatt\SupportDashboard\Auth\User;
use NexteraMatt\SupportDashboard\Ticket\Priority;
use NexteraMatt\SupportDashboard\Ticket\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RbacTest extends TestCase
{
    #[DataProvider('ticketCases')]
    public function testTicketVisibility(string $role, ?string $team, ?string $assignee, bool $expected): void
    {
        $user = new User('alex', 'Alex', $role, $team);
        $ticket = new Ticket('T-1', 'Subject', Priority::Low, 'zoho', 'Systems', $assignee, '2026-01-01T00:00:00Z');

        self::assertSame($expected, Rbac::canViewTicket($user, $ticket));
    }

    /** @return array<string, array{string, ?string, ?string, bool}> */
    public static function ticketCases(): array
    {
        return [
            'engineer, own team, a colleague' => ['engineer', 'Systems', 'sam', true],
            'engineer, own team, unassigned' => ['engineer', 'Systems', null, true],
            'engineer, other team, assigned to them' => ['engineer', 'Networks', 'alex', true],
            'engineer, other team, someone else' => ['engineer', 'Networks', 'sam', false],
            'engineer, other team, unassigned' => ['engineer', 'Networks', null, false],
            'engineer without a team' => ['engineer', null, null, false],
            'team lead' => ['team_lead', null, 'sam', true],
            'admin' => ['admin', null, 'sam', true],
            'unknown role, even for their own ticket' => ['superuser', 'Systems', 'alex', false],
        ];
    }

    public function testOnlyListedPermissionsAreGranted(): void
    {
        $engineer = new User('a', 'A', 'engineer', 'Systems');
        $lead = new User('b', 'B', 'team_lead', null);
        $admin = new User('c', 'C', 'admin', null);
        $unknown = new User('d', 'D', 'Admin', null);

        self::assertFalse(Rbac::can($engineer, Rbac::VIEW_WORKLOAD));
        self::assertTrue(Rbac::can($lead, Rbac::VIEW_WORKLOAD));
        self::assertFalse(Rbac::can($lead, Rbac::MANAGE_CACHE));
        self::assertTrue(Rbac::can($admin, Rbac::MANAGE_CACHE));
        self::assertFalse(Rbac::can($admin, 'no_such_permission'));
        self::assertFalse(Rbac::can($unknown, Rbac::MANAGE_CACHE));
        self::assertFalse(Rbac::canViewAnyTickets($unknown));
    }
}
