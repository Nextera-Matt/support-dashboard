<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

use NexteraMatt\SupportDashboard\Cache\TieredCache;
use Throwable;
use UnexpectedValueException;

/**
 * Merges all sources into one list.
 *
 * Each source's full list is cached under its own key. Nothing here knows who
 * is asking, so one user's view can never be cached and served to another, and
 * a source that fails does not stop the others being cached.
 */
final readonly class TicketAggregator
{
    /** @param list<TicketSource> $sources */
    public function __construct(private array $sources, private TieredCache $cache)
    {
    }

    /** @return array{tickets: list<Ticket>, sources: list<SourceResult>} */
    public function collect(): array
    {
        $tickets = [];
        $results = [];

        foreach ($this->sources as $source) {
            $start = hrtime(true);
            $tier = null;
            try {
                $cached = $this->cache->remember(
                    self::cacheKey($source),
                    static fn (): array => array_map(
                        static fn (Ticket $ticket): array => $ticket->toArray(),
                        $source->fetchOpenTickets(),
                    ),
                    self::hydrate(...),
                );
                $tier = $cached->tier;
                $tickets = [...$tickets, ...$cached->value];
            } catch (Throwable $e) {
                error_log("Ticket source {$source->sourceName()} failed: {$e}");
            }
            $results[] = new SourceResult(
                $source->sourceName(),
                $source->label(),
                $tier,
                (hrtime(true) - $start) / 1e6,
            );
        }

        usort($tickets, static fn (Ticket $a, Ticket $b): int =>
            [$b->updatedAt, $a->id] <=> [$a->updatedAt, $b->id]);

        return ['tickets' => $tickets, 'sources' => $results];
    }

    /** @return array<string, array{memory: ?int, file: ?int}> seconds left in each tier, by source label */
    public function cacheStatus(): array
    {
        $status = [];
        foreach ($this->sources as $source) {
            $status[$source->label()] = $this->cache->status(self::cacheKey($source));
        }

        return $status;
    }

    public function clearCache(): void
    {
        foreach ($this->sources as $source) {
            $this->cache->forget(self::cacheKey($source));
        }
    }

    private static function cacheKey(TicketSource $source): string
    {
        return 'open_tickets:' . $source->sourceName();
    }

    /**
     * @param array<mixed> $rows
     * @return list<Ticket>
     */
    private static function hydrate(array $rows): array
    {
        $tickets = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new UnexpectedValueException('Ticket is not an array');
            }
            $tickets[] = Ticket::fromArray($row);
        }

        return $tickets;
    }
}
