<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Auth\User;
use NexteraMatt\SupportDashboard\Auth\UserDirectory;
use NexteraMatt\SupportDashboard\Cache\CacheTier;
use NexteraMatt\SupportDashboard\Cache\TieredCache;
use NexteraMatt\SupportDashboard\Dashboard;
use NexteraMatt\SupportDashboard\Database;
use NexteraMatt\SupportDashboard\Http\HttpException;
use NexteraMatt\SupportDashboard\Seeder;
use NexteraMatt\SupportDashboard\Ticket\Priority;
use NexteraMatt\SupportDashboard\Ticket\Ticket;
use NexteraMatt\SupportDashboard\Ticket\TicketAggregator;
use PHPUnit\Framework\TestCase;

final class DashboardTest extends TestCase
{
    use TempDir {
        setUp as private createDir;
    }
    use CapturesErrorLog;

    private FakeSource $one;
    private FakeSource $two;
    private Dashboard $dashboard;

    protected function setUp(): void
    {
        $this->createDir();
        $db = Database::open($this->dir);
        (new Seeder($db))->seedIfNeeded();

        $this->one = new FakeSource('one', [
            self::ticket('1', Priority::Urgent, 'Systems', 'alex', '2026-01-01T00:00:00Z'),
            self::ticket('2', Priority::Low, 'Systems', null, '2026-01-03T00:00:00Z'),
            self::ticket('3', Priority::High, 'Networks', 'priya', '2026-01-02T00:00:00Z'),
        ]);
        $this->two = new FakeSource('two', [
            self::ticket('4', Priority::High, 'Networks', 'alex', '2026-01-04T00:00:00Z'),
            self::ticket('5', Priority::Low, 'Networks', null, '2026-01-05T00:00:00Z'),
        ]);
        $this->dashboard = new Dashboard(
            new TicketAggregator([$this->one, $this->two], new TieredCache(new ArrayStore(), $this->dir . '/cache')),
            new UserDirectory($db),
        );
    }

    public function testScopeAppliesToRowsAndTotalsEvenWithAWarmCache(): void
    {
        $all = $this->dashboard->dataFor(self::lead());
        self::assertSame(['5', '4', '2', '3', '1'], self::ids($all->tickets));

        $data = $this->dashboard->dataFor(self::engineer());
        self::assertSame(CacheTier::Memory, $data->sources[0]->tier);
        self::assertSame(['4', '2', '1'], self::ids($data->tickets));
        self::assertSame(['urgent' => 1, 'high' => 1, 'normal' => 0, 'low' => 1], $data->byPriority);
        self::assertNull($data->workload);
        self::assertNull($data->cacheStatus);

        self::assertCount(5, $this->dashboard->dataFor(self::lead())->tickets, 'a narrow view was not cached');
        self::assertSame(1, $this->one->calls);
    }

    public function testTeamLeadSeesWorkload(): void
    {
        $data = $this->dashboard->dataFor(self::lead());

        self::assertNotNull($data->workload);
        self::assertSame(
            ['Alex Example' => 2, 'Sam Sample' => 0, 'Priya Placeholder' => 1, 'Jo Demo' => 0, 'Unassigned' => 2],
            array_column($data->workload, 'open', 'name'),
        );
        self::assertSame(2, $data->workload[0]['pressing']);
        self::assertNull($data->cacheStatus);
    }

    public function testOneFailingSourceDegradesAndIsRetried(): void
    {
        $this->two->down = true;
        $log = $this->logFrom(function (): void {
            $data = $this->dashboard->dataFor(self::lead());
            self::assertSame(['2', '3', '1'], self::ids($data->tickets));
            self::assertSame(['Two'], $data->failedSources());
            self::assertFalse($data->allSourcesFailed());
        });
        self::assertStringContainsString('fake outage', $log);

        $this->two->down = false;
        self::assertCount(5, $this->dashboard->dataFor(self::lead())->tickets);
        self::assertSame(1, $this->one->calls, 'the healthy source stayed cached');
        self::assertSame(2, $this->two->calls);
    }

    public function testOnlyAdminClearsTheCache(): void
    {
        $this->dashboard->dataFor(self::lead());
        try {
            $this->dashboard->clearCache(self::lead());
            self::fail('A team lead must not clear the cache');
        } catch (HttpException $e) {
            self::assertSame(403, $e->status);
        }

        $admin = new User('robin', 'Robin', 'admin', null);
        self::assertSame(CacheTier::Memory, $this->dashboard->dataFor($admin)->sources[0]->tier);
        $this->dashboard->clearCache($admin);
        self::assertSame(CacheTier::Upstream, $this->dashboard->dataFor($admin)->sources[0]->tier);
    }

    public function testUnknownRoleIsDenied(): void
    {
        $this->expectException(HttpException::class);
        $this->dashboard->dataFor(new User('alex', 'Alex', 'owner', 'Systems'));
    }

    private static function engineer(): User
    {
        return new User('alex', 'Alex', 'engineer', 'Systems');
    }

    private static function lead(): User
    {
        return new User('morgan', 'Morgan', 'team_lead', null);
    }

    private static function ticket(string $id, Priority $priority, string $team, ?string $assignee, string $at): Ticket
    {
        return new Ticket($id, 'Subject', $priority, 'fake', $team, $assignee, $at);
    }

    /**
     * @param list<Ticket> $tickets
     * @return list<string>
     */
    private static function ids(array $tickets): array
    {
        return array_map(static fn (Ticket $ticket): string => $ticket->id, $tickets);
    }
}
