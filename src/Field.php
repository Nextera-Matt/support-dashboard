<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use UnexpectedValueException;

/** Typed reads from rows and decoded JSON, where nothing about the shape is guaranteed. */
final class Field
{
    /** @param array<mixed> $row */
    public static function string(array $row, string $name): string
    {
        return self::nullableString($row, $name)
            ?? throw new UnexpectedValueException("Field '{$name}' is missing");
    }

    /** @param array<mixed> $row */
    public static function nullableString(array $row, string $name): ?string
    {
        $value = $row[$name] ?? null;
        if ($value !== null && (!is_string($value) || $value === '')) {
            throw new UnexpectedValueException("Field '{$name}' is not a non-empty string");
        }

        return $value;
    }
}
