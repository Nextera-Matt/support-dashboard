<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Ticket\Ticket;
use NexteraMatt\SupportDashboard\Ticket\TicketSource;
use RuntimeException;

final class FakeSource implements TicketSource
{
    public int $calls = 0;

    /** @param list<Ticket> $tickets */
    public function __construct(private string $name, private array $tickets, public bool $down = false)
    {
    }

    public function fetchOpenTickets(): array
    {
        $this->calls++;

        return $this->down ? throw new RuntimeException('fake outage') : $this->tickets;
    }

    public function sourceName(): string
    {
        return $this->name;
    }

    public function label(): string
    {
        return ucfirst($this->name);
    }
}
