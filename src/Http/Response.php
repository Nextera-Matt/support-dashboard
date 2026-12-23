<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Http;

final readonly class Response
{
    private const array SECURITY_HEADERS = [
        'Content-Security-Policy' => "default-src 'none'; style-src 'self'; form-action 'self'; "
            . "base-uri 'none'; frame-ancestors 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        'Cache-Control' => 'no-store',
    ];

    /** @param array<string, string> $headers */
    public function __construct(
        public int $status,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    public static function redirect(string $path): self
    {
        return new self(303, '', ['Location' => $path]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        header('Content-Type: text/html; charset=utf-8');
        foreach ([...self::SECURITY_HEADERS, ...$this->headers] as $name => $value) {
            header("{$name}: {$value}");
        }
        echo $this->body;
    }
}
