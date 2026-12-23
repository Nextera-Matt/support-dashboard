<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Database;
use NexteraMatt\SupportDashboard\Seeder;
use PDO;
use PHPUnit\Framework\TestCase;

final class SeederTest extends TestCase
{
    use TempDir;

    public function testSameDataEveryTimeAndOnlyOnce(): void
    {
        $first = Database::open($this->dir . '/one');
        (new Seeder($first))->seedIfNeeded();
        $tickets = self::tickets($first);
        (new Seeder($first))->seedIfNeeded();
        self::assertSame($tickets, self::tickets($first));

        $second = Database::open($this->dir . '/two');
        (new Seeder($second))->seedIfNeeded();
        self::assertSame($tickets, self::tickets($second));
    }

    public function testDataCoversTheCasesTheDemoNeeds(): void
    {
        $db = Database::open($this->dir);
        (new Seeder($db))->seedIfNeeded();
        $prefixes = ['ubersmith_1' => 'UB1-', 'ubersmith_2' => 'UB2-', 'zoho' => 'ZD-'];
        $sources = $status = [];
        foreach (self::tickets($db) as $ticket) {
            self::assertIsString($ticket['source']);
            self::assertIsString($ticket['id']);
            self::assertIsString($ticket['status']);
            self::assertStringStartsWith($prefixes[$ticket['source']], $ticket['id']);
            $sources[] = $ticket['source'];
            $status[] = $ticket['status'];
        }

        self::assertSame(['ubersmith_1' => 24, 'ubersmith_2' => 24, 'zoho' => 24], array_count_values($sources));
        self::assertEquals(['open' => 60, 'closed' => 12], array_count_values($status));
    }

    public function testFailurePartWayLeavesNothingBehind(): void
    {
        $db = Database::open($this->dir);
        // A view with the table's name makes the second DROP TABLE fail.
        $db->exec('CREATE VIEW users AS SELECT 1');
        try {
            (new Seeder($db))->seedIfNeeded();
            self::fail('Seeding should have failed');
        } catch (\PDOException) {
        }
        $stmt = $db->prepare("SELECT count(*) FROM sqlite_master WHERE type = 'table'");
        $stmt->execute();
        self::assertSame(0, $stmt->fetchColumn());
        $stmt->closeCursor();

        $db->exec('DROP VIEW users');
        (new Seeder($db))->seedIfNeeded();
        self::assertCount(72, self::tickets($db));
    }

    /** @return array<array<mixed>> */
    private static function tickets(PDO $db): array
    {
        $stmt = $db->prepare('SELECT * FROM tickets ORDER BY id');
        $stmt->execute();
        $rows = [];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $rows[] = $row;
        }

        return $rows;
    }
}
