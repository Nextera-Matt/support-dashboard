# Support operations dashboard

[![CI](https://github.com/Nextera-Matt/support-dashboard/actions/workflows/ci.yml/badge.svg)](https://github.com/Nextera-Matt/support-dashboard/actions/workflows/ci.yml)

Open tickets from three support queues in one page, limited to what each person's role allows, with a two-tier cache in front of the slow part. Plain PHP and SQLite, with no framework and no runtime packages.

I built the original at THG Ingenuity, where the support team had to watch three ticket queues each shift: two instances of Ubersmith, and Zoho Desk. This is a from-scratch recreation for my portfolio. All data is synthetic and generated locally, and nothing here contacts a real ticketing platform.

![The dashboard as a team lead: totals by priority, the cache tier and time for each source, workload per engineer, and the ticket list](docs/dashboard.png)

## Quick start

You need PHP 8.3 or later with `pdo_sqlite`, and [Composer](https://getcomposer.org/).

```bash
git clone https://github.com/Nextera-Matt/support-dashboard.git
cd support-dashboard
composer install
php -S localhost:8000 -t public
```

Open <http://localhost:8000> and choose a demo user. The first request creates the data in `var/`. Delete `var/` to start again.

**The login page is a demo identity picker, not authentication.** There are no passwords, and anyone can choose anyone. Do not put real data behind it.

| Demo user | Role | Sees |
| --- | --- | --- |
| Alex, Sam (Systems), Priya, Jo (Networks) | Engineer | Their own tickets and their team's |
| Morgan | Team lead | All tickets, and workload per engineer |
| Robin | Admin | The same as a team lead, plus cache status and a button to clear it |

## Seeing the cache work

The page shows where each source's data came from and how long it took. The three mock sources each wait 400 ms, to stand in for a slow API. **That delay is simulated**, so these timings show the mechanism and are not a benchmark. From one local run without APCu:

| | Ubersmith 1 | Ubersmith 2 | Zoho Desk | Total |
| --- | --- | --- | --- | --- |
| First load, simulated upstream | 401.5 ms | 401.3 ms | 400.8 ms | 1,203.8 ms |
| Reload, L2 file | 0.3 ms | 0.1 ms | 0.1 ms | 0.6 ms |

To see what happens when a source is down:

```bash
rm -rf var
DASHBOARD_FAIL_SOURCE=zoho php -S localhost:8000 -t public
```

The page still loads, with the other two sources and this notice:

> **Some tickets are missing.** Could not reach: Zoho Desk. Lists and totals below leave those tickets out.

## Configuration

All settings are optional environment variables.

| Variable | Default | Purpose |
| --- | --- | --- |
| `DASHBOARD_UPSTREAM_DELAY_MS` | `400` | Simulated delay for each source |
| `DASHBOARD_FAIL_SOURCE` | none | Simulate an outage of `ubersmith_1`, `ubersmith_2` or `zoho` |
| `DASHBOARD_L1_TTL` | `30` | Seconds an entry lives in memory. `0` turns L1 off |
| `DASHBOARD_L2_TTL` | `300` | Seconds an entry lives on disk. `0` turns caching off |
| `DASHBOARD_VAR_DIR` | `var/` | Where the database and cache files go |

L1 needs the [APCu](https://www.php.net/apcu) extension. Without it, the dashboard uses the L2 files alone and says so on the page.

## How it works

```
Ubersmith 1 ─┐
Ubersmith 2 ─┼─ TicketSource ─ TieredCache ─ merge ─ filter by role ─ page
Zoho Desk   ─┘                 L1 APCu, 30 s
                               L2 files, 5 min
```

Each platform sits behind the [`TicketSource`](src/Ticket/TicketSource.php) interface. The adapters here read seeded data. A real one would call the platform's API and return the same `Ticket` objects.

## Design decisions

### Caching

- **Cache everything, filter afterwards.** The cache holds each source's full list and knows nothing about users. Permissions are applied after it on every request, so one role's view cannot be served to another.
- **One entry per source.** When a source fails, the others stay cached and only the failed one is tried again.
- **Failures are never cached.** An outage is not remembered after it ends.
- **One loader at a time.** When an entry expires, one request takes a file lock and fetches. The others wait, then read its result. After 10 seconds a waiting request fetches for itself rather than failing.
- **Entries are not trusted.** Files are JSON, written to a temporary file and renamed. An entry that is damaged, expired or for another key counts as a miss.

### Roles

- **The role never comes from the request.** The session holds a user ID, and the role is read from the database each time. There is no `role` parameter.
- **Denied unless listed.** An unknown role or permission gets nothing. See [`Rbac`](src/Auth/Rbac.php).
- **Totals use the filtered list,** so a count cannot reveal tickets that the rows hide.
- **Every POST needs a CSRF token,** checked in one place. The session ID changes at login, and the cookie is `HttpOnly` and `SameSite=Lax`.

### Failure

- **A source that fails costs only its own tickets.** The page says which source is missing. If all of them fail, the page returns 503.
- **Users get a short message and a correct status code.** Details go to PHP's error log only.
- **A problem with the cache is logged, not shown.** The request carries on without it.

## Limitations

- There is no real authentication and there are no real platform adapters.
- Sources are read one after another, so a cold load takes as long as all of them together.
- Nothing warms the cache ahead of time. The first visitor after an entry expires waits for the fetch.
- While a source is down, each page load tries it again. There is no back-off.
- The file lock and the L1 cache work within one server, not across several.
- `php -S` is for local use. Behind another web server, serve only `public/` and send unknown paths to `public/index.php`.

## Tests

```bash
composer analyse   # PHPStan at its highest level
composer test      # PHPUnit
```

The HTTP tests start PHP's built-in server and use it as a browser would. They cover forged roles, cross-team access, CSRF, damaged cache files, a damaged database and parallel first requests. They need Linux and the `curl`, `pcntl` and `posix` extensions. The one APCu test is skipped when that extension is missing.

## Licence

MIT. See [LICENSE](LICENSE). Made by [Matt Hodges](https://matthodges.uk).
