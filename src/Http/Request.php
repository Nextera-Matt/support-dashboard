<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Http;

final readonly class Request
{
    /** @param array<mixed> $form */
    public function __construct(
        public string $method,
        public string $path,
        public bool $https = false,
        private array $form = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        $https = $_SERVER['HTTPS'] ?? '';

        return new self(
            is_string($method) ? $method : 'GET',
            is_string($uri) ? explode('?', $uri, 2)[0] : '/',
            $https !== '' && $https !== 'off',
            $_POST,
        );
    }

    /** A form field, or null if it is missing or not a plain string. */
    public function formValue(string $name): ?string
    {
        $value = $this->form[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
