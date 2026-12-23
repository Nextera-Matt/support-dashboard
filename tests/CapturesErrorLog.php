<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

/** Sends error_log() to a file, to keep test output clean and to check what was logged. */
trait CapturesErrorLog
{
    /** @param \Closure(): void $action */
    private function logFrom(\Closure $action): string
    {
        $file = $this->dir . '/error.log';
        $previous = ini_set('error_log', $file);
        try {
            $action();
        } finally {
            ini_set('error_log', (string) $previous);
        }

        return is_file($file) ? (string) file_get_contents($file) : '';
    }
}
