<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use NexteraMatt\SupportDashboard\Auth\User;
use Throwable;

/** Renders the plain PHP templates in templates/. */
final class View
{
    private const string TEMPLATES = __DIR__ . '/../templates/';

    /** @param array<string, mixed> $data variables for the page template */
    public static function page(
        string $title,
        string $template,
        array $data = [],
        ?User $user = null,
        string $csrfToken = '',
    ): string {
        $data = [...$data, 'csrfToken' => $csrfToken];

        return self::render('layout', [
            'title' => $title,
            'content' => self::render($template, $data),
            'user' => $user,
            'csrfToken' => $csrfToken,
        ]);
    }

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, mixed> $data */
    private static function render(string $template, array $data): string
    {
        // Buffered, so an error part way through cannot send half a page.
        ob_start();
        try {
            // Odd names, so that they cannot clash with a template variable such as $data.
            (static function (string $__template, array $__data): void {
                extract($__data, EXTR_SKIP);
                require self::TEMPLATES . $__template . '.php';
            })($template, $data);
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
