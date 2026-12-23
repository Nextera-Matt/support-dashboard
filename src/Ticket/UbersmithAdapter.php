<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

/**
 * Mock Ubersmith adapter, used once for each of two instances of the platform.
 *
 * A real one would call Ubersmith's HTTP API: requests to /api/2.0/ with the
 * operation in a `method` parameter, HTTP authentication with an API token,
 * and a JSON response.
 */
final readonly class UbersmithAdapter implements TicketSource
{
    public function __construct(private MockTicketTable $table, private int $instance)
    {
    }

    public function fetchOpenTickets(): array
    {
        return $this->table->openTickets($this->sourceName());
    }

    public function sourceName(): string
    {
        return "ubersmith_{$this->instance}";
    }

    public function label(): string
    {
        return "Ubersmith {$this->instance}";
    }
}
