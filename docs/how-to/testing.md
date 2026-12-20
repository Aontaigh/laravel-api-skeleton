# Testing

The full suite of checks to run before opening a pull request: PHPUnit suites,
the coverage floor, static analysis, the version parity and CVE-floor gates, the production
npm audit, OpenAPI example verification, Semgrep, Zizmor, the Dockerfile and shell lints, the
base image reference check, and the adversarial auth pen test. Run everything through Sail so the PHP version matches CI - both run the
8.5.12 patch [`.php-version`](../../.php-version) pins. CI
([.github/workflows/ci.yml](../../.github/workflows/ci.yml)) runs the same gates as parallel
jobs behind one **All Quality Gates** check.

## Prerequisites

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan migrate:fresh --seed   # fresh state for the pen test
```

The unit suite runs with `QUEUE_CONNECTION=sync` (set in `phpunit.xml`), so
queued listeners (audit writes, notifications) execute inline and are
assertable without a worker.

**The vendored Sail runtime must be committed.** `compose.yaml` builds from `./docker/8.5`, so
a clone without those four files cannot build the image at all: `docker compose build` fails
on the missing build context, before anything in the application is involved. Verify with
`git ls-files docker/8.5`, which must list `Dockerfile`, `php.ini`, `start-container`, and
`supervisord.conf`. CI never notices this, because every GitHub Actions job runs PHP on the
runner rather than in the image.

**`node_modules` belongs to the container.** `compose.yaml` mounts the `sail-node-modules`
volume over `/var/www/html/node_modules`, so the container owns a Linux tree while the host
keeps its own macOS one. Native packages ship one binary per platform, and `npm ci` installs
only the one matching the machine it ran on, so `./vendor/bin/sail npm ci` is the command that
installs the container's copy; an `npm ci` on the host writes to the host tree the container
never reads. The mount point is re-chowned to `sail` on every start
(`docker/8.5/start-container`), so the volume stays writable on any host uid.

### What a Fresh Seed Gives You

`migrate:fresh --seed` starts from a known, deliberately small state: **4
Users, 1 API client, 4 Roles, and 0 Auth Audit Logs, Web Sessions, or Webhook
Endpoints.** Two things about that state surprise people:

- **A User has no `status` attribute.** `filter[status]` is _derived_ from
  `suspended_at` and `deleted_at`, which is why a seeded User reads back with
  no status: it is active because both columns are null, not because a column
  says so. The filter's three values map to those columns - `active` is
  `suspended_at` null and not trashed, `suspended` is `suspended_at` set and
  not trashed, `deleted` is trashed (and needs `deleted` in the list before the
  query drops its soft-delete scope).
- **The empty tables are the point.** Several probes assert on the _absence_ of
  rows, so seeding extra Auth Audit Logs by hand can make a probe fail for a
  reason unrelated to the probe. Add fixtures only when a probe asks for them.

CI seeds with `artisan migrate --force --seed` rather than `migrate:fresh`,
because a CI database is already empty. Locally, `migrate:fresh` is what
guarantees the state above.

### Parallel Workers and Tokenized Databases

`composer test` and `composer test:coverage` run `artisan test --parallel` through
ParaTest. Each worker gets its own database (`testing_test_1`, `testing_test_2`, ...)
and cache prefix. The suite must still produce the same counts as a serial run.

Only classes that use `RefreshDatabase`, `DatabaseMigrations`, `DatabaseTransactions`
or `DatabaseTruncation` are switched to a worker database. `tests/TestCase.php`
enforces that: a class with none of those traits that queries the database fails at
teardown. Add a trait to any class that reaches the database without one.

`--processes` defaults to `auto` (the container's CPU count). Override it with
`composer test -- --processes=2`. Debug serially with
`./vendor/bin/sail artisan test`, which runs against the shared `testing` database.

Never overlap two parallel runs. Tokens restart at 1, so two concurrent runs share
`testing_test_1..N` and the interference reads as flakiness: duplicate-key errors in
the seeder (`1062`, `1213` deadlocks on `permissions` / `roles`), count assertions
that see the other run's rows, and failures that vanish in isolation. Before
re-running after a "flake", confirm no earlier run is still alive - a stopped agent
task or a backgrounded command is the usual suspect. Checking from the host misses
it because PHPUnit runs in the container:

```bash
./vendor/bin/sail exec laravel.test ps aux | grep -i phpunit
```

Reset and remove the worker databases with `--recreate-databases` and
`--drop-databases`. Collision reads its own flags only before the first option it
does not define, so put them first:

```bash
./vendor/bin/sail artisan test --parallel --drop-databases
./vendor/bin/sail artisan test --parallel --drop-databases --coverage-clover=storage/coverage/clover.xml
```

Appending `--drop-databases` to `composer test:coverage` puts it after
`--coverage-clover`, so Collision does not see it; use the artisan form above for
coverage plus clean-up. Under PAO, those two flags do nothing; set
`./vendor/bin/sail bash -c 'PAO_DISABLE=1 composer test -- --drop-databases'` to
turn PAO off. `--functional` is unsupported because `GeoipUpdateCommandTest` writes
a fixed path. If a worker database is missing the grant, run the Sail init script
inside the MySQL container:

```bash
./vendor/bin/sail exec mysql bash /docker-entrypoint-initdb.d/10-create-testing-database.sh
```

### Two Network Namespaces, One Port Number

This trips up nearly everyone, including agents:

| Where You Run It                                                                     | Base URL                         | Why                                                                                                                    |
| ------------------------------------------------------------------------------------ | -------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| **On the host** (`curl`, a browser, `httpClient`)                                    | `http://localhost:$APP_PORT/api` | `compose.yaml` publishes the container's port 80 as host port `${APP_PORT:-80}`, so ask Compose which one it published |
| **Inside Sail** (`sail exec ... curl`, and everything in `scripts/pen-test-auth.sh`) | `http://localhost/api`           | port 80 is nginx _inside_ the container, always - `APP_PORT` never affects it                                          |

A fresh clone ships `APP_URL=http://localhost` and no `APP_PORT`, so both rows
resolve to port 80. If you remapped ports to free up 80 (see the port-collision
entry in the [README](../../README.md)), only the **host** row moves.

`scripts/pen-test-auth.sh` runs its probes through `sail exec`, so its default
`PEN_TEST_BASE=http://localhost/api` is correct **from inside the container**.
Launch the script **from the host**, not inside the container: it invokes `sail exec`
for every probe, and the app container has no Docker daemon, so an in-container run
fails every check with `Docker or Podman is not running` and reports a wall of `FAIL`s
that say nothing about the app.
Probing port 80 from your shell returns nothing, and probing your host port from
inside the container returns nothing - neither is a broken app. Check both
namespaces, deriving the host port so the command works whatever you remapped:

```bash
HP="$(docker compose port laravel.test 80 | awk -F: '{print $NF}')"
curl -s -o /dev/null -w '%{http_code}\n' "http://localhost:${HP}/api/users"     # host
./vendor/bin/sail exec laravel.test curl -s -o /dev/null -w '%{http_code}\n' \
  http://localhost/api/users                                                   # in container
```

Both answer `401` because the endpoint needs a token; a `000` means you used the
wrong namespace, not that the API is down.

## Quality Gates

Run in this order; stop at the first failure. Step 3 is the quick local loop; step 4 replaces it
when you need the coverage gate.

Each scanner runs from a pinned container image through its wrapper, so the image pin, the
threshold and the target live in one place and cannot drift from `ci.yml`. Override one only to
try a newer engine:

```bash
export HADOLINT_IMAGE=hadolint/hadolint:v2.15.1-debian@sha256:9a3944b7fddcb947d1ffd90829ac1a6e5c30479223358f249d8b96c7d0019e27
export SHELLCHECK_IMAGE=koalaman/shellcheck:v0.11.0@sha256:61862eba1fcf09a484ebcc6feea46f1782532571a34ed51fedf90dd25f925a8d
export ZIZMOR_IMAGE=ghcr.io/zizmorcore/zizmor:1.31.1@sha256:42d409dbb851d4c5d35a058cf042b828bea1e3f2884378c526eb0974780e18d9
export ACTIONLINT_IMAGE=rhysd/actionlint@sha256:b1934ee5f1c509618f2508e6eb47ee0d3520686341fec936f3b79331f9315667
```

**Everything except steps 7, 7a, 7b, 8, 9, 9a, 9b and 10 runs through `./vendor/bin/sail`**, npm
included: `node_modules` is a volume the container owns (see [Prerequisites](#prerequisites)),
so an `npm ci` on the host installs macOS native modules into a tree the container never reads.
The project requires
`^8.5.12` - the patch [`.php-version`](../../.php-version) pins and `docker/8.5` builds - and a
host PHP older than that fails inside `platform_check.php` before any code
loads. Scripts that load `vendor/` therefore must run through Sail or on a host
PHP at or above that floor (`herd use php@8.5`, `asdf local php 8.5.12`); plain
scripts that do not load `vendor/`, such as `scripts/verify-app-version.php`, can
run on the host.

| Step | Run It          | Command                                           | Checks                                                                                                               | Pass Condition                                    |
| ---- | --------------- | ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| 1    | Sail            | `./vendor/bin/sail composer lint`                 | Pint style check (`lint:fix` to auto-fix)                                                                            | Exit 0                                            |
| 1a   | Sail            | `./vendor/bin/sail composer lint:composer`        | `composer.json` and `composer.lock` are in sync - `--strict` fails on a stale hash                                   | `is valid`                                        |
| 1b   | Sail            | `./vendor/bin/sail composer lint:links`           | Markdown link and anchor resolution                                                                                  | `Link Lint Passed`                                |
| 1c   | Sail            | `./vendor/bin/sail npm run lint:npm`              | The lock's root `engines.node` and `engines.npm` ranges match `package.json`, which `npm ci` never compares         | `Lock File Engines Match`                         |
| 1d   | Sail            | `./vendor/bin/sail composer verify:php-version`   | `.php-version`, `composer.json`, `docker/8.5/Dockerfile`, and the workflows all declare one PHP and one Node version | `Runtime Version Parity Passed`                   |
| 1e   | Sail            | `./vendor/bin/sail composer verify:php-cve-floor` | The pin, and the PHP running this gate, meet the patched release for their line                                      | `PHP Patch Verified`                              |
| 1f   | Sail            | `./vendor/bin/sail composer verify:service-parity` | CI's `services:` images are `compose.yaml`'s pinned database and cache, and every job that installs the lock offers the extensions it requires | `Service Stack Parity Passed`                     |
| 2    | Sail            | `./vendor/bin/sail composer analyse`              | Larastan at level 10 with strict, deprecation, and PHPUnit rules ([phpstan.neon](../../phpstan.neon))                   | `No errors`                                       |
| 3    | Sail            | `./vendor/bin/sail composer test`                 | Parallel PHPUnit suite (unit + feature); quick local loop                                                            | All pass                                          |
| 4    | Sail            | `./vendor/bin/sail composer test:coverage:check`  | Replaces step 3: parallel suite plus the 90% line-coverage gate over `app/`                                          | `Coverage Gate Passed`, and `PHPUnit Warnings: 0` |
| 5    | Sail            | `./vendor/bin/sail composer verify:version`       | `composer.json`, `docs/reference/openapi.yaml`, and the git tag agree                                                          | `is in Sync`                                      |
| 6    | Sail            | `./vendor/bin/sail composer audit --locked`       | Known Composer advisories                                                                                            | `No security vulnerability advisories found`      |
| 6a   | Sail            | `./vendor/bin/sail npm run audit:prod`            | npm advisories in production dependencies only (`--omit=dev --audit-level=critical`)                                | `found 0 vulnerabilities`                         |
| 7    | **host**        | `bash scripts/semgrep.sh`                         | SAST with Laravel security rules                                                                                     | `0 findings`                                      |
| 7a   | **host**        | `bash scripts/run-hadolint.sh`                    | `docker/8.5/Dockerfile`, the vendored Sail runtime, at the exceptions [`.hadolint.yaml`](../../.hadolint.yaml) names    | `Hadolint Passed`                                 |
| 7b   | **host**        | `bash scripts/run-shellcheck.sh`                  | ShellCheck over every tracked shell script, `docker/8.5/start-container` included                                    | `Shell Lint Passed`                               |
| 8    | **host**        | `bash scripts/run-zizmor.sh`                      | GitHub Actions workflow audit, scoped to `.github/workflows/`                                                        | `Zizmor Passed`                                   |
| 9    | **host**        | `bash scripts/run-actionlint.sh`                  | Workflow syntax (`actionlint`) plus the runner labels in [.github/actionlint.yaml](../../.github/actionlint.yaml)       | `Actionlint Passed`                               |
| 9a   | **host**        | `python3 scripts/lint/lint-runner-labels.py`      | Moving aliases (`ubuntu-latest`) in `runs-on`, including expression fallbacks actionlint cannot evaluate             | `Runner Label Lint Passed`                        |
| 9b   | **host**        | `python3 scripts/lint/check-base-image-refs.py`   | Every `FROM` and `COPY --from=` in `docker/8.5/Dockerfile` carries a digest and resolves in its registry; a rate-limited probe is inconclusive | `Base Image References Resolved`                  |
| 10   | host            | `npx --yes -p "renovate@44.82.4" renovate-config-validator` | `renovate.json` schema; pinned to `RENOVATE_PACKAGE_VERSION` in CI                                                    | Exit 0                                            |
| 11   | Sail, seeded DB | `./vendor/bin/sail composer verify:openapi`       | Replays every example in [openapi.yaml](../reference/openapi.yaml) against a live app                                             | `All OpenAPI Examples Verified`                   |
| 12   | Sail, seeded DB | `bash scripts/pen-test-auth.sh`                   | Live adversarial HTTP probes (see below)                                                                             | `Fail: 0`                                         |

Steps 7a, 7b, 8, 9 and 9b run on the host because each needs a Docker CLI the app container
does not have; step 7 runs there because its engine is either the pinned image or a matching
host CLI, and step 9b also needs buildx. Step 9a matches CI's `workflow-lint` job with only
Python 3, and step 10 is the Renovate config validator, pinned to the version
`RENOVATE_PACKAGE_VERSION` sets in `ci.yml` so the local run and the gate resolve
the same engine.

**npm's release-age policy needs npm 11.10.0 or newer.** `.npmrc` sets
`min-release-age=7`, which npm added in 11.10.0 ([npm/cli#8965](https://github.com/npm/cli/pull/8965));
npm 10 ignores the key silently. `package.json` therefore declares `engines.npm >=11.10.0`, and
`engine-strict=true` turns an older npm into `EBADENGINE` at `npm ci` instead of a policy that was
never read. The `.nvmrc` Node (24.22.1) bundles npm 11.19.1, and the CI Node matrix installs that
same version on every leg before `npm ci`.

**The npm audit is scoped to what ships.** `npm audit --omit=dev --audit-level=critical` fails on a
critical advisory in a production dependency; dev-only advisories surface through Dependabot
instead, because the dev tree is not deployed and an unfixable transitive range would otherwise
block every merge. `composer audit` remains the Composer half of the same job.

**The Sail base image is pinned by digest.** `docker/8.5/Dockerfile` pins Ubuntu Noble by tag and
index digest, as Docker's build best practices recommend for reproducibility. Dependabot's
`/docker/8.5` entry refreshes the digest within that tag, while a line change is a deliberate
migration; step 9b requires a digest and resolves the reference against the registry, so an
unpinned or pruned base fails review rather than a build. A registry rate limit is reported as
inconclusive, not as a dead reference.

Zizmor needs both the pinned image and CI's scope to reproduce CI:

- **Use the pinned image.** `scripts/run-zizmor.sh` pins it, and the `zizmor` job in
  [ci.yml](../../.github/workflows/ci.yml) calls that same script, so the local run and the gate
  cannot resolve different engines. `ghcr.io/woodruffw/zizmor:latest` reports 11
  findings the pinned image does not, so `:latest` turns a green gate red for no reason.
- **Scope it to `.github/workflows/`.** Pointing it at the repository root also reports
  findings from the vendored toolkit and exits non-zero.

CI runs these steps as thirteen parallel jobs, behind one `All Quality Gates`
summary job. `All Quality Gates` fails when any other job fails, is cancelled, or is
skipped - so a cancelled job fails the build even though nothing was reported as broken.

`composer ci` chains `lint:composer`, `lint`, `lint:links`, `analyse`,
`verify:php-version`, `verify:php-cve-floor`, `verify:service-parity`, `semgrep`,
`test:coverage:check`, `verify:openapi`, `verify:version`, `composer audit --locked`, and
`audit:npm`. It does **not** cover Zizmor, `actionlint`, the runner-label lint, hadolint,
ShellCheck, the base image reference check, or the Renovate config, and the live pen test
(step 12) runs locally only - so it is a pre-flight check rather than a full substitute for
CI.

A link that points at a gitignored local file (`.env.testing.local`, `.env.*.local`) resolves on
the developer's machine and answers `400` on a runner, so step 1b passes locally and the **Link
Check** job fails in CI with nothing to reproduce locally. Name such a file in backticks instead
of linking it - a link to a file no clone contains is dead for every reader, not only for CI.

> [!IMPORTANT]
> `composer ci` includes `verify:openapi`, which needs a running app and a seeded
> database. Run `./vendor/bin/sail artisan migrate:fresh --seed` first and make sure the
> stack serves HTTP on `localhost`, or the chain fails on step 11 of 12 rather than on
> anything you changed.
>
> Seeding first is not sufficient on its own if the app and the suite share a database.
> `phpunit.xml` forces `DB_DATABASE=testing` for the suite, and `.env.ci` points the app at
> that same database, so step 4's `RefreshDatabase` clears the rows step 11 needs. Either keep
> the app on its own database (`sample_api_app`, as `.env.example` sets) or re-seed between
> step 4 and step 11. CI does not meet this because it runs those two gates as separate jobs,
> each with its own database.

> [!NOTE]
> Step 11's admin login queues an audit write - with `QUEUE_CONNECTION=redis`, drain the
> queue once before verifying:
> `./vendor/bin/sail artisan queue:work --stop-when-empty`
>
> The queue must not be `sync` for this step. With a sync queue the webhook test ping is
> processed inside the request, so the delivery is no longer pending and the example's
> `last_status_code` / `last_error` shape fails while every other example passes. `phpunit.xml`
> sets `sync` for the suite, so set the driver in the app's own `.env` for step 11.

> [!NOTE]
> These scripts **write to the working tree and to the database**, so re-seed between
> runs:
>
> - `scripts/pen-test-auth.sh` rotates the demo client's secret and writes
>   `storage/app/pen-test-body.json` and `storage/app/pen-test-cookies.txt`. Without a
>   fresh seed, `ClientShowSuccess` fails and step 12 also exercises the seeded demo
>   client, so re-seed after step 11 and before step 12.
> - `scripts/semgrep.sh --sarif --output semgrep.sarif` writes a SARIF file at the repo
>   root; the default invocation writes nothing.
> - Step 12 creates fixture Users named `probe.filter.a`, `probe.filter.b`, and
>   `probe.filter.c` on every run.

> [!NOTE]
> Do not add baseline entries to silence new static-analysis findings - the typed
> accessors and narrowed properties the codebase uses exist to keep level 10 green.

> [!NOTE]
> On hosts where composer lacks `Composer\Config::disableProcessTimeout` (anything not
> invoked through the repo's `composer dev` wrapper), step 4 dies at composer's
> 300-second process timeout. Run the two halves directly:
> `./vendor/bin/sail artisan test --coverage-clover=storage/coverage/clover.xml`
> then `./vendor/bin/sail php scripts/check-coverage-threshold.php 90`.

## Test Suites

Two suites, one rule each: **unit tests never touch the database, feature tests
always do.**

| Suite            | Base Class                                               | Database                                         | Covers                                                                  |
| ---------------- | -------------------------------------------------------- | ------------------------------------------------ | ----------------------------------------------------------------------- |
| `tests/Unit/`    | [UnitTestCase](../../tests/UnitTestCase.php)                | Forbidden - any query fails the test at teardown | Query builders, Support parsers, DTOs, checks, notification mail bodies |
| `tests/Feature/` | [TestCase](../../tests/TestCase.php) with `RefreshDatabase` | Real MySQL (`testing` database)                  | HTTP endpoints, Actions, middleware, console commands, queued listeners |

## What the Suite Covers

| Area               | Where                                                     | What Is Exercised                                                                                                                                                                                                                     |
| ------------------ | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| HTTP endpoints     | `tests/Feature/Http/Controllers/`                         | Every route in [routes/api.php](../../routes/api.php): auth, two-factor, password reset, email verification, sessions, users, tokens, API clients, audit logs, roles, permissions, teams, webhooks, CSP reports, app-info, system status |
| Actions            | `tests/Feature/Actions/`                                  | Registration, credential finalisation, token creation, session revocation, password change, user and team admin - against the real database                                                                                           |
| Middleware         | `tests/Feature/Http/Middleware/`                          | Session-version gate, account-active gate, session-activity touch, security headers                                                                                                                                                   |
| Console commands   | `tests/Feature/Console/Commands/`                         | `health:record` persistence                                                                                                                                                                                                           |
| Authorisation      | `tests/Feature/Authorization/`, `tests/Feature/Policies/` | Every Policy decision path and role matrix row                                                                                                                                                                                        |
| Listeners          | `tests/Feature/Listeners/`                                | Exactly-once audit persistence and OTP dispatch                                                                                                                                                                                       |
| Models and Support | `tests/Feature/Models/`, `tests/Feature/Support/`         | Scopes, casts, envelope helpers                                                                                                                                                                                                       |
| Query layer        | `tests/Unit/Queries/`                                     | Sort, filter, include, and sparse-fieldset state - no database                                                                                                                                                                        |
| Services and DTOs  | `tests/Unit/Services/`, `tests/Unit/DataTransferObjects/` | User-agent parser, health checks and registry, permission catalogue, CSP report parser                                                                                                                                                |
| Support            | `tests/Unit/Support/`                                     | Parse grammar, E.164 phones, input bounds                                                                                                                                                                                             |
| Notifications      | `tests/Unit/Notifications/`                               | Reset-link, password-changed, verification, and two-factor mail bodies, config-driven destinations                                                                                                                                    |
| Resources          | `tests/Unit/Http/Resources/`                              | Sparse fieldsets and serialisation branches                                                                                                                                                                                           |
| Rules              | `tests/Unit/Rules/`                                       | Custom validation rules against hostile input                                                                                                                                                                                         |
| Providers          | `tests/Unit/Providers/`                                   | Default password policy                                                                                                                                                                                                               |

## Layout

```text
tests/
├── Concerns/             # AssertsApiEnvelope, MakesStatefulSpaRequests, FakesBreachLookup, BuildsGeoLiteCityDatabase
├── Feature/
│   ├── Actions/          # Action units against the real database (auth, sessions, tokens, users, clients)
│   ├── Authorization/    # Gate and role-matrix checks
│   ├── Console/Commands/ # Scheduled command behaviour (health:record)
│   ├── Http/Controllers/ # Endpoint tests mirroring routes/api.php
│   ├── Http/*.php        # Cross-cutting HTTP tests (CORS, docs, security probes, rate-limit key safety)
│   ├── Http/Middleware/  # Gate middleware in isolation
│   ├── Listeners/        # Queued listener behaviour (audit, OTP dispatch)
│   ├── Models/           # Model scopes, casts, and helpers
│   ├── Policies/         # Policy decision paths
│   ├── Services/         # Permission catalogue
│   └── Support/          # Envelope and auth support helpers
└── Unit/
    ├── Actions/          # Token and auth units, no database
    ├── Config/           # .env.example parity checks
    ├── DataTransferObjects/ # System health result DTO
    ├── Http/Resources/   # Sparse fieldsets and serialisation branches
    ├── Notifications/    # Mail message bodies
    ├── Providers/        # Default password policy
    ├── Queries/          # Query builder state per resource
    ├── Rules/            # Custom validation rules
    ├── Services/         # User-agent parser, health checks and registry, permission catalogue
    └── Support/          # Parsers, E.164 phones, input bounds, security headers
```



[scripts/pen-test-auth.sh](../../scripts/pen-test-auth.sh) drives live HTTP probes
against a running Sail stack: account enumeration, SQLi-shaped input, rate
limits, bearer and reset-token abuse, replay, remember-me and CSRF boundaries,
suspension and soft-delete handling, web-session IDOR, credential rotation on
password reset, session-activity tracking, email verification, team management
boundaries, role and phone hardening, session show/revoke-others, CSP report
abuse, security.txt, webhook management, client secret rotation, live role and
ability drift (scoped PATs, admin-issued tokens, machine-token revocation),
credential lifecycle edges (reset broker vs role change, deactivation, ability
reorder), retired flat auth paths, and comma-separated list filters (any-of
semantics, per-filter caps, non-canonical key forms, allow-list hints,
per-value rejection, and authorising scope). 51 sections print `PASS` /
`FAIL` / `WARN` lines and the script exits non-zero on any failure.

```bash
./vendor/bin/sail artisan migrate:fresh --seed
bash scripts/pen-test-auth.sh
```

> [!IMPORTANT]
> `migrate:fresh --seed` wipes the local database.

### One Probe Is Expected to Flake

**Section 23, `Timing Side-Channel (Rough)`, is a single-sample measurement and
will intermittently report `FAIL` or `WARN`.** It times one login attempt for an
unknown User against one with a wrong password, then compares the two with a 3x
threshold:

```
INFO  Timing ratio unknown/wrong: 4.11x (u=0.412s w=0.100s)
WARN  Timing side-channel - ratio > 3x may aid enumeration
```

On a cold container, a first request paying autoload cost against a warm one, or
another process competing for CPU, is enough to trip that ratio. It is a load
artefact, not a regression: re-run the script and it usually passes, and a
sustained ratio _is_ worth investigating.

The right fix is for the probe to take the median of several samples per side
rather than one, which would make it a reliable signal instead of noise. Until
then, **treat an isolated section 23 failure as inconclusive and re-run** - and
do not "fix" it by widening the threshold, which would hide the real case.

The stateful probes (remember-me cookies, CSRF, session-activity touch) need
`SESSION_DRIVER=redis` and `CACHE_STORE=redis` in `.env`. With the `array`
driver the script detects the downgrade and exercises the registry through
tinker-seeded rows instead, warning where a cookie flow could not be exercised.

> [!CAUTION]
> The script creates and mutates accounts and must only run against `local`.

## Coverage Floor

Step 4 enforces 90% line coverage over `app/`, measured by
[check-coverage-threshold.php](../../scripts/check-coverage-threshold.php). The
only exclusion is `TelescopeServiceProvider.php` (published vendor scaffolding,
never booted in `testing`). Note that `composer test` does not refresh the
coverage artefact - run `test:coverage:check` (or `test:coverage`) before
reading the percentage. When new code lands without covering its rejection
paths, the gate fails; that is the intended friction.

### `#[CoversClass]` On a Trait Fails the Coverage Run

**A plain suite run will be green while the coverage run fails.** PHPUnit
reports `OK, but there were issues!` followed by one warning per affected test,
and exits non-zero, so `test:coverage:check` cannot pass:

```
OK, but there were issues!
Tests: 1394, Assertions: 5613, PHPUnit Warnings: 301.

301 tests triggered 301 PHPUnit warnings:
  Class App\Http\Requests\Concerns\AppliesDateRangeFilters is not a valid target
  for code coverage
```

**Why.** PHPUnit maps each `#[CoversClass]` to a coverage _target_. A trait is
not a resolvable target for that attribute - it needs `#[CoversTrait]` - so
`Mapper::mapTarget()` throws and PHPUnit downgrades it to a warning. The
attribution for every **other** class listed in the same file collapses with it,
which is why unrelated DTOs and Actions then report `0%` on classes the suite
plainly executes. The report is mis-attributed, not truncated, and the file list
looks implausible precisely because the runs are otherwise green.

**The fix is to drop the attribute.** On a feature test, list the classes the
HTTP path actually runs - the controller, its FormRequest, the DTO, the Resource,
the Policy, the Query classes - and do not name the concern:

```php
// incorrect - a trait is not a target for CoversClass
#[CoversClass(AppliesDateRangeFilters::class)]
#[CoversClass(UserIndexController::class)]

// correct - every real class on the path, no trait
#[CoversClass(UserIndexController::class)]
#[CoversClass(UserIndexRequest::class)]
#[CoversClass(UserFilterQuery::class)]
#[CoversClass(UserFilters::class)]
```

Interfaces have the same constraint and the same fix.

**How to spot it in review.** Coverage is per-run, so a plain `composer test`
will not show this. Read the coverage run's summary line, not just its exit code:
`PHPUnit Warnings: N` with `N > 0` is a failure even when the tests all pass.
When auditing coverage that looks wrongly low, check for
`is not a valid target for code coverage` in the output before suspecting PCOV,
Xdebug, or the container.

## Documentation Sync

After changing an endpoint: update [openapi.yaml](../reference/openapi.yaml), re-run step 5,
and check [README.md](../../README.md) and [permissions.md](../reference/permissions.md) still
match. Release notes go to [CHANGELOG.md](../../CHANGELOG.md) under
`[Unreleased]`.

Security engineering rules: [security-engineering-standards.md](../explanation/security-engineering-standards.md).
Measured evidence: [platform-assurance.md](../explanation/platform-assurance.md).
