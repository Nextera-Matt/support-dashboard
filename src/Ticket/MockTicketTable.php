<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

use PDO;
use RuntimeException;

/**
 * Stands in for the remote platforms: reads one source's seeded tickets after
 * a simulated network delay. The delay is artificial, and exists so that the
 * effect of the cache can be seen.
 */
final readonly class MockTicketTable
{
    public function __construct(
        private PDO $db,
        private int $simulatedDelayMs = 0,
        private string $simulatedFailure = '',
    ) {
    }

    /** @return list<Ticket> */
    public function openTickets(string $source): array
    {
        usleep($this->simulatedDelayMs * 1000);

        if ($source === $this->simulatedFailure) {
            throw new RuntimeException("Simulated outage of {$source}");
        }

        $stmt = $this->db->prepare(
            "SELECT id, subject, priority, source, team, assignee_id, updated_at
             FROM tickets
             WHERE source = ? AND status = 'open'"
        );
        $stmt->execute([$source]);

        $tickets = [];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $tickets[] = Ticket::fromArray($row);
        }

        return $tickets;
    }
}
