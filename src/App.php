<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard;

use ErrorException;
use NexteraMatt\SupportDashboard\Auth\Session;
use NexteraMatt\SupportDashboard\Auth\User;
use NexteraMatt\SupportDashboard\Auth\UserDirectory;
use NexteraMatt\SupportDashboard\Cache\ApcuStore;
use NexteraMatt\SupportDashboard\Cache\NullStore;
use NexteraMatt\SupportDashboard\Cache\TieredCache;
use NexteraMatt\SupportDashboard\Http\HttpException;
use NexteraMatt\SupportDashboard\Http\Request;
use NexteraMatt\SupportDashboard\Http\Response;
use NexteraMatt\SupportDashboard\Ticket\MockTicketTable;
use NexteraMatt\SupportDashboard\Ticket\TicketAggregator;
use NexteraMatt\SupportDashboard\Ticket\UbersmithAdapter;
use NexteraMatt\SupportDashboard\Ticket\ZohoAdapter;
use PDO;
use Throwable;

/** Wires the parts together, routes requests and turns failures into error pages. */
final readonly class App
{
    private const array ERROR_TITLES = [
        400 => 'Bad request',
        403 => 'Not allowed',
        404 => 'Page not found',
        405 => 'Method not allowed',
        500 => 'Something went wrong',
    ];

    private function __construct(
        private Request $request,
        private Session $session,
        private UserDirectory $users,
        private Dashboard $dashboard,
    ) {
    }

    public static function run(string $defaultVarDir): void
    {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $response = self::boot(Config::fromEnvironment($defaultVarDir), Request::fromGlobals())->handle();
        } catch (HttpException $e) {
            $response = self::errorPage($e->status, $e->getMessage(), $e->headers);
        } catch (Throwable $e) {
            error_log((string) $e);
            $response = self::errorPage(500, 'The page could not be loaded. Details are in the server log.');
        }
        $response->send();
    }

    private static function boot(Config $config, Request $request): self
    {
        $db = Database::open($config->varDir);
        (new Seeder($db))->seedIfNeeded();
        $users = new UserDirectory($db);

        return new self(
            $request,
            new Session($request->https),
            $users,
            new Dashboard(self::aggregator($config, $db), $users),
        );
    }

    private static function aggregator(Config $config, PDO $db): TicketAggregator
    {
        $table = new MockTicketTable($db, $config->upstreamDelayMs, $config->failSource);
        $memory = ApcuStore::isAvailable()
            ? new ApcuStore('support-dashboard:' . hash('sha256', $config->varDir) . ':')
            : new NullStore();

        return new TicketAggregator(
            [new UbersmithAdapter($table, 1), new UbersmithAdapter($table, 2), new ZohoAdapter($table)],
            new TieredCache($memory, $config->varDir . '/cache', $config->l1TtlSeconds, $config->l2TtlSeconds),
        );
    }

    private function handle(): Response
    {
        $routes = [
            '/' => ['GET' => $this->showDashboard(...)],
            '/login' => ['GET' => $this->showLogin(...), 'POST' => $this->logIn(...)],
            '/logout' => ['POST' => $this->logOut(...)],
            '/cache/clear' => ['POST' => $this->clearCache(...)],
        ];
        $actions = $routes[$this->request->path]
            ?? throw new HttpException(404, 'There is no page at this address.');

        $method = $this->request->method === 'HEAD' ? 'GET' : $this->request->method;
        $action = $actions[$method]
            ?? throw new HttpException(405, 'This address does not accept that method.', [
                'Allow' => implode(', ', array_keys($actions)),
            ]);

        // Checked here, so that no POST route can forget to.
        if ($method === 'POST' && !$this->session->isValidCsrfToken($this->request->formValue('csrf_token'))) {
            throw new HttpException(403, 'This form has expired or did not come from this site. Please try again.');
        }

        return $action();
    }

    private function showDashboard(): Response
    {
        $user = $this->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $notice = $this->session->takeNotice();
        $this->session->close();
        $data = $this->dashboard->dataFor($user);

        return new Response(
            $data->allSourcesFailed() ? 503 : 200,
            View::page('Open tickets', 'dashboard', [
                'data' => $data,
                'notice' => $notice,
                'apcuAvailable' => ApcuStore::isAvailable(),
            ], $user, $this->session->csrfToken()),
        );
    }

    private function showLogin(): Response
    {
        return new Response(200, View::page(
            'Choose a demo user',
            'login',
            ['users' => $this->users->all()],
            csrfToken: $this->session->csrfToken(),
        ));
    }

    private function logIn(): Response
    {
        $user = $this->users->find($this->request->formValue('user') ?? '')
            ?? throw new HttpException(400, 'That is not one of the demo users.');
        $this->session->logIn($user->id);

        return Response::redirect('/');
    }

    private function logOut(): Response
    {
        $this->session->logOut();

        return Response::redirect('/login');
    }

    private function clearCache(): Response
    {
        $user = $this->currentUser()
            ?? throw new HttpException(403, 'Choose a demo user first.');
        $this->dashboard->clearCache($user);
        $this->session->setNotice('Cache cleared. This page was loaded from the simulated upstream sources.');

        return Response::redirect('/');
    }

    /** The only place identity comes from: the server-side session, then the database. */
    private function currentUser(): ?User
    {
        $id = $this->session->userId();

        return $id === null ? null : $this->users->find($id);
    }

    /** @param array<string, string> $headers */
    private static function errorPage(int $status, string $message, array $headers = []): Response
    {
        $title = self::ERROR_TITLES[$status] ?? 'Error';

        return new Response($status, View::page($title, 'error', ['message' => $message]), $headers);
    }
}
