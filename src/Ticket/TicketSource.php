<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

interface TicketSource
{
    /**
     * Fetch every open ticket from this source, or throw if it cannot.
     * A real adapter calls the platform's API; the mock ones read seeded data.
     *
     * @return list<Ticket>
     */
    public function fetchOpenTickets(): array;

    /** Stable key, used in the cache and on tickets. */
    public function sourceName(): string;

    /** Name shown to users. */
    public function label(): string;
}
