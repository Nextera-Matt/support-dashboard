<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Http;

use RuntimeException;

/** An expected failure. Its message is shown to the user, so keep internals out of it. */
final class HttpException extends RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
