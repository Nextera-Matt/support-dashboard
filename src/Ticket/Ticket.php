<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Ticket;

use NexteraMatt\SupportDashboard\Field;
use UnexpectedValueException;

final readonly class Ticket
{
    public function __construct(
        public string $id,
        public string $subject,
        public Priority $priority,
        public string $source,
        public string $team,
        public ?string $assigneeId,
        /** UTC, as YYYY-MM-DDTHH:MM:SSZ, so string order is time order. */
        public string $updatedAt,
    ) {
    }

    /**
     * Used for database rows and for cache entries, so a damaged entry is
     * rejected here instead of reaching the page.
     *
     * @param array<mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $updatedAt = Field::string($row, 'updated_at');
        if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $updatedAt) !== 1) {
            throw new UnexpectedValueException('Ticket has an invalid updated_at');
        }

        return new self(
            id: Field::string($row, 'id'),
            subject: Field::string($row, 'subject'),
            priority: Priority::tryFrom(Field::string($row, 'priority'))
                ?? throw new UnexpectedValueException('Ticket has an unknown priority'),
            source: Field::string($row, 'source'),
            team: Field::string($row, 'team'),
            assigneeId: Field::nullableString($row, 'assignee_id'),
            updatedAt: $updatedAt,
        );
    }

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'priority' => $this->priority->value,
            'source' => $this->source,
            'team' => $this->team,
            'assignee_id' => $this->assigneeId,
            'updated_at' => $this->updatedAt,
        ];
    }
}
