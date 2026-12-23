<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Auth;

use NexteraMatt\SupportDashboard\Field;

final readonly class User
{
    public function __construct(
        public string $id,
        public string $name,
        public string $role,
        public ?string $team,
    ) {
    }

    /** @param array<mixed> $row */
    public static function fromArray(array $row): self
    {
        return new self(
            Field::string($row, 'id'),
            Field::string($row, 'name'),
            Field::string($row, 'role'),
            Field::nullableString($row, 'team'),
        );
    }

    public function roleLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->role));
    }
}
