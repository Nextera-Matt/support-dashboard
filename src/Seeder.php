<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * Creates the demo users and synthetic tickets on the first request.
 * The random seed and the reference date are fixed, so every install gets the
 * same data.
 */
final readonly class Seeder
{
    /** Stored in SQLite's user_version. Increase it if the schema or data changes. */
    private const int VERSION = 1;
    private const int RANDOM_SEED = 20260115;
    private const string REFERENCE_DATE = '2026-01-15 09:00:00';

    private const int TICKETS_PER_SOURCE = 24;
    private const int EVERY_NTH_CLOSED = 6;

    private const array SOURCE_PREFIXES = [
        'ubersmith_1' => 'UB1',
        'ubersmith_2' => 'UB2',
        'zoho' => 'ZD',
    ];

    /** ID, name, role, team. */
    private const array USERS = [
        ['alex', 'Alex Example', 'engineer', 'Systems'],
        ['sam', 'Sam Sample', 'engineer', 'Systems'],
        ['priya', 'Priya Placeholder', 'engineer', 'Networks'],
        ['jo', 'Jo Demo', 'engineer', 'Networks'],
        ['morgan', 'Morgan Mock', 'team_lead', null],
        ['robin', 'Robin Test', 'admin', null],
    ];

    private const array ENGINEERS_BY_TEAM = [
        'Systems' => ['alex', 'sam'],
        'Networks' => ['priya', 'jo'],
    ];

    private const array SUBJECTS_BY_TEAM = [
        'Systems' => [
            'Unable to access control panel',
            'Requesting RAID rebuild status',
            'Disk space alert on virtual server',
            'Migration request to new plan',
            'Backup job did not complete',
        ],
        'Networks' => [
            'Server not responding to ping',
            'DNS not resolving for example.com',
            'Intermittent packet loss',
            'Firewall rule change request',
            'Additional IP address request',
        ],
    ];

    private const array PRIORITIES = ['low', 'normal', 'normal', 'normal', 'high', 'high', 'urgent'];

    public function __construct(private PDO $db)
    {
    }

    public function seedIfNeeded(): void
    {
        if ($this->isSeeded()) {
            return;
        }

        // Take the write lock before checking again: of several first requests,
        // one seeds and the others wait here, then find the work done.
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            if (!$this->isSeeded()) {
                $this->createTables();
                $this->insertUsers();
                $this->insertTickets();
                $this->db->exec('PRAGMA user_version = ' . self::VERSION);
            }
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    /** @phpstan-impure another process can change the answer between two calls */
    private function isSeeded(): bool
    {
        $stmt = $this->db->prepare('PRAGMA user_version');
        $stmt->execute();
        $version = $stmt->fetchColumn();
        $stmt->closeCursor();

        return $version === self::VERSION;
    }

    private function createTables(): void
    {
        $this->db->exec('DROP TABLE IF EXISTS tickets');
        $this->db->exec('DROP TABLE IF EXISTS users');
        $this->db->exec('CREATE TABLE users (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            role TEXT NOT NULL,
            team TEXT,
            sort_order INTEGER NOT NULL
        )');
        $this->db->exec('CREATE TABLE tickets (
            id TEXT PRIMARY KEY,
            subject TEXT NOT NULL,
            priority TEXT NOT NULL,
            status TEXT NOT NULL,
            source TEXT NOT NULL,
            team TEXT NOT NULL,
            assignee_id TEXT REFERENCES users (id),
            updated_at TEXT NOT NULL
        )');
    }

    private function insertUsers(): void
    {
        $insert = $this->db->prepare('INSERT INTO users (id, name, role, team, sort_order) VALUES (?, ?, ?, ?, ?)');
        foreach (self::USERS as $order => $user) {
            $insert->execute([...$user, $order]);
        }
    }

    private function insertTickets(): void
    {
        $random = new Randomizer(new Mt19937(self::RANDOM_SEED));
        $reference = new DateTimeImmutable(self::REFERENCE_DATE, new DateTimeZone('UTC'));
        $insert = $this->db->prepare(
            'INSERT INTO tickets (id, subject, priority, status, source, team, assignee_id, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach (self::SOURCE_PREFIXES as $source => $prefix) {
            for ($number = 1; $number <= self::TICKETS_PER_SOURCE; $number++) {
                $team = $random->getInt(0, 1) === 0 ? 'Systems' : 'Networks';
                $otherTeam = $team === 'Systems' ? 'Networks' : 'Systems';
                // Most tickets sit with their own team. Some are unassigned, and
                // a few are helped along by an engineer from the other team.
                $assignee = match ($random->getInt(0, 9)) {
                    0, 1 => null,
                    2 => self::pick($random, self::ENGINEERS_BY_TEAM[$otherTeam]),
                    default => self::pick($random, self::ENGINEERS_BY_TEAM[$team]),
                };
                $age = $random->getInt(0, 3 * 86_400);

                $insert->execute([
                    sprintf('%s-%05d', $prefix, $number),
                    self::pick($random, self::SUBJECTS_BY_TEAM[$team]),
                    self::pick($random, self::PRIORITIES),
                    $number % self::EVERY_NTH_CLOSED === 0 ? 'closed' : 'open',
                    $source,
                    $team,
                    $assignee,
                    $reference->modify("-{$age} seconds")->format('Y-m-d\TH:i:s\Z'),
                ]);
            }
        }
    }

    /** @param non-empty-list<string> $options */
    private static function pick(Randomizer $random, array $options): string
    {
        return $options[$random->getInt(0, count($options) - 1)];
    }
}
