<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use CurlHandle;
use NexteraMatt\SupportDashboard\Database;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Drives the real site through PHP's built-in server, each test with its own data directory. */
final class HttpTest extends TestCase
{
    use TempDir {
        tearDown as private removeDir;
    }

    private const int WORKERS = 6;

    /** @var resource|null */
    private $server = null;
    private string $address = '';

    protected function tearDown(): void
    {
        $this->stopServer();
        $this->removeDir();
    }

    public function testVisitorIsSentToTheDemoLogin(): void
    {
        $this->startServer();
        $response = $this->request('GET', '/?role=admin');
        self::assertSame(303, $response['status']);
        self::assertStringContainsString('Location: /login', $response['headers']);

        $login = $this->request('GET', '/login');
        self::assertSame(200, $login['status']);
        self::assertStringContainsString('not authentication', $login['body']);
        self::assertMatchesRegularExpression('/Set-Cookie: .*HttpOnly.*SameSite=Lax/i', $login['headers']);
        self::assertStringContainsString("default-src 'none'", $login['headers']);
        self::assertStringNotContainsString('X-Powered-By', $login['headers']);
    }

    public function testRoleInTheRequestIsIgnored(): void
    {
        $this->startServer();
        $page = $this->request('GET', '/login', 'forger');
        $login = $this->request('POST', '/login?role=admin', 'forger', [
            'csrf_token' => self::token($page['body']),
            'user' => 'alex',
            'role' => 'admin',
        ]);
        self::assertSame(303, $login['status']);

        $plain = $this->request('GET', '/', 'forger')['body'];
        $forged = $this->request('GET', '/?role=admin&user=robin&user_id=robin&team=Networks', 'forger', cookies: 'role=admin; user_id=robin')['body'];
        self::assertStringContainsString('Engineer', $forged);
        self::assertStringNotContainsString('Workload per engineer', $forged);
        self::assertStringNotContainsString('Clear cache', $forged);
        self::assertSame(self::rows($plain), self::rows($forged));
    }

    public function testEngineerSeesOnlyOwnAndTeamTicketsAfterALeadWarmedTheCache(): void
    {
        $this->startServer();
        $this->logIn('morgan', 'lead');
        $lead = $this->request('GET', '/', 'lead')['body'];
        self::assertCount(60, self::rows($lead));
        self::assertStringContainsString('Workload per engineer', $lead);

        $this->logIn('alex', 'engineer');
        $rows = self::rows($this->request('GET', '/', 'engineer')['body']);
        $crossTeam = 0;
        foreach ($rows as [$team, $assignee]) {
            self::assertTrue($team === 'Systems' || $assignee === 'Alex Example', "{$team} / {$assignee}");
            $crossTeam += $team === 'Systems' ? 0 : 1;
        }
        self::assertGreaterThan(0, $crossTeam, 'the seed includes a ticket of theirs in the other team');
        self::assertLessThan(60, count($rows));
        self::assertGreaterThan(0, count($rows));
        self::assertSame(count($rows), self::total($this->request('GET', '/', 'engineer')['body']));
    }

    public function testCsrfTokenIsRequired(): void
    {
        $this->startServer();
        $this->request('GET', '/login', 'visitor');
        foreach ([[], ['csrf_token' => 'wrong'], ['csrf_token[]' => 'array']] as $fields) {
            $response = $this->request('POST', '/login', 'visitor', ['user' => 'robin', ...$fields]);
            self::assertSame(403, $response['status']);
        }
        self::assertSame(303, $this->request('GET', '/', 'visitor')['status'], 'still not logged in');

        $this->logIn('robin', 'admin');
        self::assertSame(403, $this->request('POST', '/cache/clear', 'admin', [])['status']);
        self::assertSame(403, $this->request('POST', '/logout', 'admin', [])['status']);
        self::assertSame(200, $this->request('GET', '/', 'admin')['status'], 'still logged in');

        // One visitor's token is no use in another's session.
        $token = self::token($this->request('GET', '/login', 'visitor')['body']);
        self::assertSame(403, $this->request('POST', '/cache/clear', 'admin', ['csrf_token' => $token])['status']);
    }

    public function testLoginChangesTheSessionAndLogoutEndsIt(): void
    {
        $this->startServer();
        $page = $this->request('GET', '/login', 'user');
        $before = $this->sessionId('user');
        $this->request('POST', '/login', 'user', ['csrf_token' => self::token($page['body']), 'user' => 'alex']);
        $after = $this->sessionId('user');
        self::assertNotSame($before, $after);
        self::assertSame(303, $this->requestWithSession($before)['status'], 'the old ID is dead');
        self::assertSame(200, $this->requestWithSession($after)['status']);

        $token = self::token($this->request('GET', '/', 'user')['body']);
        self::assertSame(303, $this->request('POST', '/logout', 'user', ['csrf_token' => $token])['status']);
        self::assertSame(303, $this->requestWithSession($after)['status']);
    }

    public function testBadRequestsGetTheRightStatus(): void
    {
        $this->startServer();
        $token = self::token($this->request('GET', '/login', 'user')['body']);
        $unknown = $this->request('POST', '/login', 'user', ['csrf_token' => $token, 'user' => '<script>']);
        self::assertSame(400, $unknown['status']);
        self::assertStringNotContainsString('<script>', $unknown['body']);

        self::assertSame(404, $this->request('GET', '/nope')['status']);
        $wrongMethod = $this->request('GET', '/cache/clear');
        self::assertSame(405, $wrongMethod['status']);
        self::assertStringContainsString('Allow: POST', $wrongMethod['headers']);
    }

    public function testOnlyAdminCanClearTheCache(): void
    {
        $this->startServer();
        foreach (['alex', 'morgan'] as $user) {
            $body = $this->logIn($user, $user);
            $response = $this->request('POST', '/cache/clear', $user, ['csrf_token' => self::token($body)]);
            self::assertSame(403, $response['status']);
        }

        $body = $this->logIn('robin', 'robin');
        self::assertStringNotContainsString('Upstream (not cached)', $body);
        $response = $this->request('POST', '/cache/clear', 'robin', ['csrf_token' => self::token($body)]);
        self::assertSame(303, $response['status']);
        $body = $this->request('GET', '/', 'robin')['body'];
        self::assertStringContainsString('Cache cleared', $body);
        self::assertSame(3, substr_count($body, 'Upstream (not cached)'));
        self::assertStringNotContainsString('Cache cleared', $this->request('GET', '/', 'robin')['body']);
    }

    public function testCorruptCacheFilesAreReplaced(): void
    {
        // L1 off, so that the damaged files are what gets read.
        $this->startServer(['DASHBOARD_L1_TTL' => '0']);
        $this->logIn('morgan', 'lead');
        $files = (array) glob($this->dir . '/cache/*.json');
        self::assertCount(3, $files);
        foreach ($files as $file) {
            file_put_contents((string) $file, '{"key":"open_tickets:zoho","expires":');
        }

        $response = $this->request('GET', '/', 'lead');
        self::assertSame(200, $response['status']);
        self::assertCount(60, self::rows($response['body']));
        self::assertSame(3, substr_count($response['body'], 'Upstream (not cached)'));
        self::assertSame(3, substr_count($this->request('GET', '/', 'lead')['body'], '<td>L2 file</td>'));
    }

    public function testCorruptDatabaseGivesAGenericError(): void
    {
        file_put_contents($this->dir . '/dashboard.sqlite', str_repeat('not a database ', 100));
        $this->startServer();
        $response = $this->request('GET', '/login');

        self::assertSame(500, $response['status']);
        self::assertStringContainsString('Something went wrong', $response['body']);
        self::assertStringContainsString("default-src 'none'", $response['headers']);
        self::assertStringNotContainsString('SQLSTATE', $response['body']);
        self::assertStringNotContainsString($this->dir, $response['body']);
        self::assertStringContainsString('SQLSTATE', (string) file_get_contents($this->dir . '/server.log'));
    }

    public function testUnknownRoleInTheDatabaseIsDenied(): void
    {
        $this->startServer();
        $this->logIn('robin', 'user');
        Database::open($this->dir)->exec("UPDATE users SET role = 'owner' WHERE id = 'robin'");

        self::assertSame(403, $this->request('GET', '/', 'user')['status']);
    }

    public function testOneSourceDown(): void
    {
        $this->startServer(['DASHBOARD_FAIL_SOURCE' => 'zoho']);
        $body = $this->logIn('morgan', 'lead');

        self::assertCount(40, self::rows($body));
        self::assertSame(40, self::total($body));
        self::assertStringContainsString('Could not reach: Zoho Desk', $body);
        self::assertStringNotContainsString('Simulated outage', $body);
    }

    public function testAllSourcesDown(): void
    {
        $this->startServer();
        $this->logIn('robin', 'user');
        Database::open($this->dir)->exec('DROP TABLE tickets');
        array_map(unlink(...), array_filter((array) glob($this->dir . '/cache/*.json'), is_string(...)));
        $this->stopServer();
        $this->startServer();

        $response = $this->request('GET', '/', 'user');
        self::assertSame(503, $response['status']);
        self::assertStringContainsString('Could not reach: Ubersmith 1, Ubersmith 2, Zoho Desk', $response['body']);
    }

    public function testParallelFirstRequests(): void
    {
        $this->startServer();
        $handles = [];
        $multi = curl_multi_init();
        for ($i = 0; $i < 24; $i++) {
            $handles[] = $handle = $this->handle('GET', '/login');
            curl_multi_add_handle($multi, $handle);
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running > 0);
        foreach ($handles as $handle) {
            self::assertSame(200, curl_getinfo($handle, CURLINFO_RESPONSE_CODE));
        }

        self::assertCount(60, self::rows($this->logIn('morgan', 'lead')));
    }

    public function testInvalidSettingFailsLoudlyInTheLogOnly(): void
    {
        $this->startServer(['DASHBOARD_UPSTREAM_DELAY_MS' => 'fast']);
        $response = $this->request('GET', '/login');

        self::assertSame(500, $response['status']);
        self::assertStringNotContainsString('DASHBOARD_', $response['body']);
        self::assertStringContainsString(
            'DASHBOARD_UPSTREAM_DELAY_MS must be',
            (string) file_get_contents($this->dir . '/server.log'),
        );
    }

    /** @param array<string, string> $env */
    private function startServer(array $env = []): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        // Its own process group, so that the workers can be stopped too.
        $log = ['file', $this->dir . '/server.log', 'a'];
        $sessions = $this->dir . '/sessions';
        if (!is_dir($sessions)) {
            mkdir($sessions);
        }
        $server = proc_open(
            ['setsid', PHP_BINARY, '-d', "session.save_path={$sessions}",
                '-S', $address, '-t', dirname(__DIR__) . '/public'],
            [['file', '/dev/null', 'r'], $log, $log],
            $pipes,
            null,
            [
                'DASHBOARD_VAR_DIR' => $this->dir,
                'DASHBOARD_UPSTREAM_DELAY_MS' => '0',
                'PHP_CLI_SERVER_WORKERS' => (string) self::WORKERS,
                ...$env,
            ] + getenv(),
        );
        self::assertIsResource($server);
        $this->server = $server;
        $this->address = $address;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @stream_socket_client("tcp://{$address}", timeout: 1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(50_000);
        }
        throw new RuntimeException('The server did not start: ' . file_get_contents($this->dir . '/server.log'));
    }

    private function stopServer(): void
    {
        if ($this->server !== null) {
            posix_kill(-proc_get_status($this->server)['pid'], SIGKILL);
            proc_close($this->server);
            $this->server = null;
        }
    }

    /** Logs in and returns the dashboard's HTML. */
    private function logIn(string $user, string $jar): string
    {
        $token = self::token($this->request('GET', '/login', $jar)['body']);
        $this->request('POST', '/login', $jar, ['csrf_token' => $token, 'user' => $user]);
        $response = $this->request('GET', '/', $jar);
        self::assertSame(200, $response['status']);

        // A second read, so that callers start with a warm cache.
        return $this->request('GET', '/', $jar)['body'];
    }

    /**
     * @param non-empty-string $method
     * @param array<string, string>|null $form
     * @param string $cookies sent as well as the jar's
     * @return array{status: int, headers: string, body: string}
     */
    private function request(
        string $method,
        string $path,
        ?string $jar = null,
        ?array $form = null,
        string $cookies = '',
    ): array {
        $handle = $this->handle($method, $path);
        if ($jar !== null) {
            curl_setopt($handle, CURLOPT_COOKIEFILE, "{$this->dir}/{$jar}.cookies");
            curl_setopt($handle, CURLOPT_COOKIEJAR, "{$this->dir}/{$jar}.cookies");
        }
        if ($form !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($form));
        }
        if ($cookies !== '') {
            curl_setopt($handle, CURLOPT_COOKIE, $cookies);
        }
        $response = curl_exec($handle);
        self::assertIsString($response, curl_error($handle));
        $split = curl_getinfo($handle, CURLINFO_HEADER_SIZE);

        return [
            'status' => curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            'headers' => substr($response, 0, $split),
            'body' => substr($response, $split),
        ];
    }

    /** @return array{status: int, headers: string, body: string} */
    private function requestWithSession(string $id): array
    {
        return $this->request('GET', '/', cookies: "support_dashboard_demo={$id}");
    }

    /** @param non-empty-string $method */
    private function handle(string $method, string $path): CurlHandle
    {
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL => "http://{$this->address}{$path}",
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT => 20,
        ]);

        return $handle;
    }

    private function sessionId(string $jar): string
    {
        // curl writes the jar when the handle is freed, which has happened by now.
        $cookies = (string) file_get_contents("{$this->dir}/{$jar}.cookies");
        self::assertSame(1, preg_match('/support_dashboard_demo\t(\S+)/', $cookies, $match));

        return $match[1] ?? '';
    }

    private static function token(string $html): string
    {
        self::assertSame(1, preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $html, $match));

        return $match[1] ?? '';
    }

    private static function total(string $html): int
    {
        self::assertSame(1, preg_match('~<dt>Open tickets</dt><dd>(\d+)</dd>~', $html, $match));

        return (int) ($match[1] ?? -1);
    }

    /** @return list<array{string, string}> team and assignee of each ticket row */
    private static function rows(string $html): array
    {
        preg_match_all('~<td class="priority-.*?</td>\s*<td>(.*?)</td>\s*<td>(.*?)</td>~s', $html, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [$match[1], $match[2]], $matches);
    }
}
