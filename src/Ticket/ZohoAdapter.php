<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

/** Mock Zoho Desk adapter. A real one would use OAuth 2.0 and Zoho's REST API. */
final readonly class ZohoAdapter implements TicketSource
{
    public function __construct(private MockTicketTable $table)
    {
    }

    public function fetchOpenTickets(): array
    {
        return $this->table->openTickets($this->sourceName());
    }

    public function sourceName(): string
    {
        return 'zoho';
    }

    public function label(): string
    {
        return 'Zoho Desk';
    }
}
