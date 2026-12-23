<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use PDO;
use RuntimeException;

final class Database
{
    public static function open(string $varDir): PDO
    {
        if (!is_dir($varDir) && !@mkdir($varDir, 0700, true) && !is_dir($varDir)) {
            throw new RuntimeException("Could not create {$varDir}");
        }

        $db = new PDO('sqlite:' . $varDir . '/dashboard.sqlite', options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        // Wait for another request's write to finish rather than failing.
        $db->exec('PRAGMA busy_timeout = 5000');

        return $db;
    }
}
