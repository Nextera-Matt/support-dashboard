<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Auth;

use RuntimeException;

/**
 * Holds the chosen demo user's ID, a CSRF token and a one-off notice.
 * The role is not stored: it is looked up from the user on every request.
 */
final class Session
{
    public function __construct(bool $https)
    {
        $started = session_start([
            'name' => 'support_dashboard_demo',
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $https,
            'cookie_path' => '/',
            'cache_limiter' => '',
        ]);
        if (!$started) {
            throw new RuntimeException('Could not start a session');
        }
        if ($this->read('csrf') === null) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
    }

    public function userId(): ?string
    {
        return $this->read('user_id');
    }

    public function csrfToken(): string
    {
        return $this->read('csrf') ?? throw new RuntimeException('Session has no CSRF token');
    }

    public function isValidCsrfToken(?string $token): bool
    {
        return $token !== null && hash_equals($this->csrfToken(), $token);
    }

    /** Starts again with a new session ID and token, so nothing carries over from before. */
    public function logIn(string $userId): void
    {
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $userId, 'csrf' => bin2hex(random_bytes(32))];
    }

    public function logOut(): void
    {
        $_SESSION = [];
        $name = session_name();
        session_destroy();
        if (is_string($name)) {
            setcookie($name, '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    public function setNotice(string $notice): void
    {
        $_SESSION['notice'] = $notice;
    }

    public function takeNotice(): ?string
    {
        $notice = $this->read('notice');
        unset($_SESSION['notice']);

        return $notice;
    }

    /** Releases the session lock, so a slow page does not block the user's other requests. */
    public function close(): void
    {
        session_write_close();
    }

    private function read(string $name): ?string
    {
        $value = $_SESSION[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
