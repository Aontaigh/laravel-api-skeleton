# Parallel PHPUnit Runs

Status: In progress
Date: 2026-12-19
Owner: Ben
Harness: omp
Ticket: none

## Goal

Run the skeleton's PHPUnit suite across worker processes with `artisan test --parallel`, locally
under Sail and in GitHub Actions. The suite must stay green and give the same counts on PHPUnit 12.5
and 13.x. The CI coverage step must get at least 2x faster, with the same test, assertion and
covered-statement counts as the serial run. Local `composer test` wall clock (no coverage) is
recorded before and after on the same machine, but not gated: it depends on the machine and on how
many CPUs Docker gives Sail.

## Context

### Measured Baseline

| Measure | Value | Source |
| --- | --- | --- |
| Tests / assertions | 1,465 / 5,843 | CI log, run for `4be8745` |
| PHPUnit-reported duration (pcov on) | 101.44 s | same log |
| Line coverage | 93.11% (5,472 / 5,877 statements), floor 90% | same log |
| `Run PHPUnit With Coverage Gate` step, last 8 green `main` runs | 96, 102, 106, 140, 143, 152, 159, 170 s (median 141.5 s) | Actions API, 2026-11-19 to 2026-12-17 |
| `PHPUnit + Coverage` job | 137 to 213 s | same runs |
| Runner | `ubuntu-26.04` standard; the repo is public, so 4 vCPU / 16 GB (private repos get 2 vCPU / 8 GB) | [GitHub-hosted runners](https://docs.github.com/en/actions/reference/runners/github-hosted-runners) |
| Sum of per-test times, local serial run, no coverage | 28.9 s. Not a wall clock: PHPUnit starts each test's timer after `setUp`, so app boot and migrations are left out | `.phpunit.result.cache`; timer start in PHPUnit's `TestRunHistoryHandler::testPrepared` |
| Local wall clock, `composer test`, serial, no coverage | 2m05s wall (100.3 s PHPUnit), 10 CPUs | measured before the script change |
| Local wall clock, `composer test:coverage:check`, serial | 2m05s wall (117.6 s PHPUnit), 10 CPUs | same run |

### Post-Implementation Measurement

| Measure | Value | Source |
| --- | --- | --- |
| Parallel `composer test` | 1,465 tests / 5,922 assertions; 26.8 s PHPUnit (30.3 s wall) | local Sail, 10 CPUs |
| Parallel `composer test:coverage:check` | 1,465 / 5,922; 36.8 s PHPUnit (41.9 s wall); 93.11% (5,472 / 5,877) | same run |

### Current Setup

- [composer.json](../composer.json): `phpunit/phpunit ^12.5.23 || ^13.3` (13.5.2 locked),
  `laravel/framework` 13.48.0, `nunomaduro/collision` 8.9.6, `laravel/pao` 1.1.6,
  `phpunit/php-code-coverage` 14.6.3, `brianium/paratest` 7.31.0.
- `composer test` runs `artisan config:clear --ansi` and then `artisan test --parallel`.
  `test:coverage` adds `--coverage-clover=storage/coverage/clover.xml` and `--parallel`;
  `test:coverage:check` runs that and then `scripts/check-coverage-threshold.php`.
- [phpunit.xml](../phpunit.xml) forces `DB_DATABASE=testing` and array cache, session and mail drivers,
  plus `QUEUE_CONNECTION=sync`. It sets no `cacheDirectory`, and needs none (Decision 7).
- [compose.yaml](../compose.yaml) mounts Sail's `create-testing-database.sh` as a MySQL init script. That
  script creates `testing` and grants the `sail` user `testing%`, which already covers per-worker
  databases on volumes it initialised.
- The CI `tests` job starts the same MySQL 8.4.13 digest as a service, with `MYSQL_USER=sail` and
  `MYSQL_DATABASE=testing`. The image grants that user only `MYSQL_DATABASE`
  ([MySQL image docs](https://github.com/docker-library/docs/blob/master/mysql/content.md)), so
  `CREATE DATABASE testing_test_1` is denied in CI today.
- [docs/how-to/testing.md](../docs/how-to/testing.md) ("One Suite at a Time Against One Testing
  Database") calls the worker databases `testing_1`, `testing_2`. Laravel actually names them
  `testing_test_1`, `testing_test_2` (`TestDatabases::testDatabase()`).

### How Laravel Parallel Runs Work

- `artisan test --parallel` (Collision) starts ParaTest with
  `--runner=\Illuminate\Testing\ParallelRunner` and sets `LARAVEL_PARALLEL_TESTING=1`. ParaTest gives
  each worker a `TEST_TOKEN` (1..N) and sends whole test files to workers, so a test class always runs
  inside one process.
- `ParallelTestingServiceProvider` does the per-token work. It gives each worker its own database
  (`<db>_test_<token>`), cache prefix (`<prefix>test_<token>_`), `Storage::fake` root and compiled-view
  path. **Only test classes that use `RefreshDatabase`, `DatabaseMigrations`, `DatabaseTransactions`
  or `DatabaseTruncation` are switched to their worker's database.** Any other class still talks to
  the shared `testing` database.
- `--processes` defaults to the CPU core count. `--recreate-databases` and `--drop-databases` run in
  `ParallelRunner`'s process hooks.

### Version Matrix (Packagist, 2026-12-19)

| Package | Constraint That Matters |
| --- | --- |
| `brianium/paratest` 7.31.0 (2026-12-05) | requires `phpunit/phpunit ^13.5.1` |
| `brianium/paratest` 7.20.0 | requires `phpunit/phpunit ^12.5.14 \|\| ^13.0.5`; the newest release Composer picks for PHPUnit 12 |
| `laravel/pao` 1.1.6 | conflicts with `phpunit <12.5.23 \|\| >=13.0.0 <13.1.7 \|\| >=14.0.0`, so the PHPUnit 12 floor is 12.5.23 |
| `nunomaduro/collision` 8.9.6 | conflicts with `phpunit <11.5.50 \|\| >=14.0.0` |
| PHPUnit 12.5 | bugfix support ends 2027-02-05 ([supported versions](https://phpunit.de/supported-versions.html)) |
| PHPUnit 14.0 | planned for 2027-02-05; adds native `--parallel` ([PR 6784](https://github.com/sebastianbergmann/phpunit/pull/6784)) and drops PHP 8.4 |

### Evidence Gathered for This Plan

- **ParaTest spike** (throwaway project, four sleeping tests, run today):
  - PHPUnit 12.5.50 with ParaTest 7.20.0: 3.00 s on 1 process, 1.02 s on 4.
  - PHPUnit 13.5.4 with ParaTest 7.31.0: 3.11 s on 1 process, 1.09 s on 4.
  - A failing suite exits 1 on both. Given two `--runner` flags, ParaTest uses the last one.
- **Composer dry-runs** on a copy of the lock:
  - PHPUnit 13: adding ParaTest locks paratest 7.31.0, `fidry/cpu-core-counter` 1.5.0 and
    `jean85/pretty-package-versions` 2.1.1, and bumps php-code-coverage 14.6.3 to 14.6.4.
  - PHPUnit 12: `composer update phpunit/phpunit:^12.5.23 brianium/paratest --with-dependencies`
    resolves to paratest 7.20.0 and php-code-coverage 12.5.10.
  - `composer validate --strict` passes with `^12.5.23 || ^13.3`.
  - Both dry-runs ignored `ext-igbinary` and `ext-redis`, because the host PHP lacks them. The real
    runs go through Sail.
- **PHPUnit 12 API check**: I compared every attribute and every `$this->`/`self::` method the tests
  call against PHPUnit 12.5, Laravel's testing traits and Mockery. Nothing is missing. The suite does
  not use PHPUnit's own test doubles.
- **Composer argument passing** (probe run today): `composer test -- --filter=X` appends the arguments
  to every command in the script. Putting `@no_additional_args` on a command removes them from that
  command only. A nested `@composer` call receives none.
- **PAO**: when it detects an agent (or `PAO_FORCE=1`), its ParaTest starter appends
  `--runner Laravel\Pao\Drivers\Paratest\WrapperRunner`. Since the last `--runner` wins, that replaces
  Laravel's `ParallelRunner`. A spike today (Laravel 13.48, ParaTest 7.31, PAO 1.1.6, MySQL 8.4.13,
  two workers, each test asserting its database name) showed what that changes:
  - Database switching survives. Under `PAO_FORCE=1`, each test ran on `<db>_test_<token>` and the run
    passed.
  - The process hooks never run, so `--recreate-databases` and `--drop-databases` do nothing. With
    PAO off, `--drop-databases` removed both worker databases. With PAO forced, both remained.
  - Sail forwards agent variables such as `CLAUDECODE` into the container, so an agent's
    `sail composer test` runs under PAO. Sail does not forward `PAO_DISABLE` or `PAO_FORCE`; set them
    inside the container, as in `./vendor/bin/sail bash -c 'PAO_FORCE=1 composer test'`.
  - CI sets `PAO_DISABLE: 'true'`, so no CI job runs PAO. Test Plan step 5 is its only check.
- **Collision flag order** (same spike): Collision reads its own flags only up to the first option it
  does not define, such as `--filter` or `--processes`.
  - `--parallel --drop-databases --processes=2` removed the worker databases.
  - `--parallel --processes=2 --drop-databases` kept them: Collision never saw the flag, and it strips
    the flag from the ParaTest arguments anyway.
  - `--filter=X --parallel` ran serially and failed with PHPUnit's `Unknown option "--parallel"`.
- **Coverage cache** (spike on both legs): when a coverage report is requested, ParaTest warms the
  static-analysis cache once, in its main process, before any worker starts. It needs a cache
  directory for that: without one, the run fails with `Cache for static analysis has not been
  configured` and no test runs. `artisan test --parallel` always has one, because Collision passes
  `--cache-directory=<tmp>/__laravel_test_cache_directory` when `phpunit.xml` names none (in Collision
  since at least 8.5.0).
- **Suite audit**:
  - 120 test files use `RefreshDatabase`, the only database trait in the suite. 11 Feature files use
    none.
  - Four of those 11 query the database anyway. They run against the shared `testing` database today:
    - `tests/Feature/Http/ApiAuthenticationTest.php`: factories and the roles seeder
    - `tests/Feature/Http/ApiExceptionRenderingTest.php`: the seeder in `setUp`, and factories. The
      seeder already runs once per test; with the trait, it runs inside each test's rolled-back
      transaction.
    - `tests/Feature/Http/Middleware/EnsureRequestIdTest.php`: `assertDatabaseHas('auth_audit_logs')`
    - `tests/Feature/Http/Middleware/SecurityHeadersTest.php`: posts to `/api/auth/login`, which reads
      `users`
  - No `#[Depends]` and no `#[DataProviderExternal]` anywhere. Each of the 61 `#[DataProvider]` uses,
    in 51 files, names a static method in the same file. A pattern search of the provider bodies finds
    no database, config, container, filesystem, clock or random calls.
  - The only fixed filesystem path, `storage/framework/testing/geoip/GeoLite2-City.mmdb`, is used by
    two tests in `GeoipUpdateCommandTest` and nowhere else. That is safe only because ParaTest sends
    a whole file to one worker. `--functional` spreads one class's tests across workers and would
    make those two tests race, so the suite does not support it.
  - Logs are asserted through `Log::shouldReceive`, never by reading files.
  - The one timing assertion is a lower bound (`usleep(501_000)` then `> 500`), so CPU contention
    cannot break it.
- **CI grant step** (checked against the pinned MySQL 8.4.13 image, outside Actions):
  - before the grant, `sail` gets `1044 Access denied` on `CREATE DATABASE testing_test_1`
  - the Sail script exits 0 when piped in with `docker exec -i ... bash`
  - after the grant, `sail` can create and drop `testing_test_2`

## Scope

**In:**

- Skeleton:
  - the ParaTest dev dependency and Composer constraints
  - the `test` and `test:coverage` scripts
  - a base `TestCase` guard against database queries in classes that use no database trait
  - database traits on the tests that query the database without one
  - the CI database grant and a PHPUnit 12 compatibility job
  - docs and the changelog

**Out:**

- PHPUnit 14 native `--parallel`
- sharding across CI jobs
- Pest
- the `openapi-examples` job, which stays serial against a live app. Parallel PHPUnit does not change
  its database assumptions: it is a separate job with its own MySQL service, it migrates and seeds
  `testing` with `artisan migrate --force --seed`, and it never starts ParaTest, so it needs no grant
  step and never sees `testing_test_<n>`. Locally, `verify:openapi` uses the app's `.env` database
  through Sail, and `composer ci` runs it after the test run has finished.
- making the frontend (Vitest/Playwright) suites concurrent

## Constraints and Invariants

- Each worker owns its database (`testing_test_<token>`). Any test that reaches the database uses a
  database trait, and the base `TestCase` enforces that.
- `composer test`, `composer test:coverage:check` and the CI step names keep working; only how they
  run changes.
- The coverage gate stays at 90% over `app/`. The parallel Clover report has the same covered/total
  statement counts as a serial run of the same commit.
- PHPUnit warnings still fail the run (`failOnPhpunitWarning` defaults to true on 12.5 and 13.5).
- Two parallel runs never overlap. Tokens restart at 1, so two concurrent runs share
  `testing_test_1..N`.
- CI keeps the repo's workflow rules: one gate per job, pinned actions, `persist-credentials: false`,
  intermediate `env:` for expressions in `run:`, and service images in step with `compose.yaml`
  (`composer verify:service-parity`).
- Composer commands run inside Sail. Host PHP 8.4 fails the 8.5.12 platform check.

## Failure and Edge Cases

| Case | Expected Behaviour | How It Is Proven |
| --- | --- | --- |
| A test fails | Non-zero exit, failing test named | Deliberate failing test on both PHPUnit legs |
| A worker dies (fatal error or `exit()` inside a test) | Non-zero exit; ParaTest raises `WorkerCrashedException` | Deliberate `exit(1)` test on both legs |
| PHPUnit warning (invalid `#[CoversClass]` target) | Non-zero exit, as in serial runs | Deliberate bad target on both legs |
| A class without a database trait queries the database | Fails at teardown with the query count | Guard test plus the four classes listed above |
| `composer test -- --filter=Foo` | `config:clear` ignores the filter; the filtered run is parallel | Run it |
| MySQL user lacks the `testing%` grant | `Access denied ... testing_test_1`; the docs give the fix | Run once before the CI grant step lands |
| Fresh MySQL with no worker databases (every CI job) | Each worker creates `testing_test_<n>` on its first test, then `RefreshDatabase` runs `migrate:fresh` once per worker | CI run in Test Plan step 7, without `--recreate-databases` |
| Worker databases left by an earlier run (local) | Reused; `migrate:fresh` rebuilds the schema on each worker's first test | Test Plan step 6 |
| Two overlapping runs | Unsupported, and documented as such | Docs and rule text |
| `--processes=1` | Same counts as the serial run | Run it |
| PAO active (agent detected, or `PAO_FORCE=1`) | Suite passes on tokenized databases; `--recreate-databases` and `--drop-databases` do nothing | Test Plan step 5, a merge gate, because CI never runs PAO |
| A Collision flag after a PHPUnit or ParaTest option | `--parallel` reaches PHPUnit and fails (exit 2); `--drop-databases` and `--recreate-databases` are dropped silently. The scripts put `--parallel` first, and the docs put Collision flags before the rest | Spike; Test Plan step 4 |
| MySQL service not named `mysql`, so `job.services.mysql.id` is empty | The grant step fails with an `::error::` line naming the cause | Test Plan step 3 |
| The PHPUnit 12 job resolves PHPUnit 13 | The job fails before the suite runs | Test Plan step 3 |
| Parallel cache prefix (`<prefix>test_<token>_`) | Assertions either use the configured prefix or are prefix-agnostic | `ApiRateLimitSharedStoreTest` matches `key LIKE '%<counter>:timer'`, so it is safe |
| CPU contention under 4 workers | No new flakes | 10 back-to-back parallel runs, five with `--order-by=random` |

## Decisions

1. **Runner: ParaTest through `artisan test --parallel`.** This is Laravel's documented path. It is
   the only one that gives each worker its own database, cache prefix, storage fake and view path.
   - Rejected: plain `vendor/bin/paratest`, which skips Laravel's runner hooks.
   - Rejected: PHPUnit 14 `--parallel`. It is unreleased until 2027-02-05, and Laravel's database
     isolation reads ParaTest's `TEST_TOKEN` [INFERENCE: nothing found that wires PHPUnit 14 workers
     into `ParallelTesting`].
2. **`brianium/paratest: ^7.20`.** 7.20 is the newest release that still supports PHPUnit 12.5. With
   this constraint, the PHPUnit 13 lock resolves to the latest 7.x and the PHPUnit 12 leg to 7.20.x.
3. **`phpunit/phpunit: ^12.5.23 || ^13.3`, plus a non-coverage `PHPUnit 12 Compatibility` CI job.**
   The lock stays on 13.5.2. The CI job proves that 12.5 still works (12.5.23 is laravel/pao's floor).
   It fails unless `vendor/bin/phpunit --version` reports 12.x, so a resolve that lands elsewhere
   cannot pass as a 12.5 run. The job is removed when PHPUnit 12 support ends (see Open Questions).
4. **Process count: `auto`.** That means 4 workers on public runners, 2 on private ones, and whatever
   the `vars.GH_RUNNER_NAME` runner provides. Locally, override with
   `composer test -- --processes=N`.
5. **CI grant: run the vendored Sail script inside the service container.** Use
   `docker exec -i "$MYSQL_CONTAINER" bash < vendor/laravel/sail/database/mysql/create-testing-database.sh`,
   with `MYSQL_CONTAINER: ${{ job.services.mysql.id }}`. CI then grants exactly what local Sail
   grants, without a second copy of the SQL. The step first fails with an `::error::` line when the ID
   is empty, which happens when the service is not named `mysql`. Without that check, `docker exec`
   fails with `invalid container name or ID: value is empty`, which does not say why.
   - Rejected: running the tests as root, which drifts from local.
   - Rejected: pre-creating N databases, because N is not known under `auto`.
6. **Base `TestCase` guard.** In `setUp`, call `expectsDatabaseQueryCount(0)` when the class uses no
   database trait. This reuses `UnitTestCase`'s existing guard, which then becomes redundant and is
   removed. A hidden shared-database test then fails in serial and parallel runs alike, instead of
   racing across workers.
7. **No `cacheDirectory` in `phpunit.xml`.** ParaTest warms the coverage cache once, in its main
   process, and needs a cache directory to do it. Collision already passes a temp directory when
   `phpunit.xml` names none (see Evidence), so the attribute would only move the cache.
8. **Composer scripts.**
   - `test`: `@php artisan config:clear --ansi @no_additional_args`, then `@php artisan test --parallel`.
   - `test:coverage`: the same `config:clear` line, then
     `@php artisan test --parallel --coverage-clover=storage/coverage/clover.xml`.
   - `test:coverage:check` is unchanged.
   - There is no `test:serial` script; `./vendor/bin/sail artisan test` is the serial path for
     debugging.
   - Collision flags go before every PHPUnit and ParaTest option (see Evidence).
     `composer test -- --drop-databases` works. `composer test:coverage -- --drop-databases` does
     not, because `--coverage-clover` comes first.
9. **No retries and no serial group.** A flake that appears only in parallel runs means some state is
   shared between tests. Fix the sharing (freeze time, unique names, a database trait); do not
   retry. Martin Fowler's
   [Eradicating Non-Determinism in Tests](https://martinfowler.com/articles/nonDeterminism.html)
   makes the same case.
10. **No `--recreate-databases` or `--drop-databases` in CI.** Laravel already does what they would:
    - The MySQL service starts empty in every job. On each worker's first test,
      `TestDatabases::ensureTestDatabaseExists()` finds `testing_test_<n>` missing and creates it,
      which is what the grant step allows.
    - `RefreshDatabase`, the only database trait the suite uses, runs `migrate:fresh` once per worker
      process, so the schema is rebuilt even when a worker database already exists.
    - `--recreate-databases` only adds a `DROP DATABASE IF EXISTS` per token before the run, and
      under PAO the hook that runs it is skipped (see Risks).
    - Locally, the how-to keeps both flags as the reset and clean-up commands.

## Approach

```mermaid
flowchart LR
  A[Install ParaTest and widen PHPUnit] --> B[Add the TestCase guard and fix flagged classes]
  B --> C[Switch the Composer scripts to --parallel]
  C --> D[Add the CI grant step and the PHPUnit 12 job]
  D --> E[Measure: counts, coverage, timings, 10 runs]
  E --> F[Update skeleton docs and changelog]
```

The change ships as one PR and produces the measurements.

## Implementation

1. **Dependencies** (inside Sail):
   - Set `phpunit/phpunit` to `^12.5.23 || ^13.3` in [composer.json](../composer.json).
   - Run `composer require --dev brianium/paratest:^7.20`.
   - Expect the lock change from the dry-run: paratest 7.31.0, cpu-core-counter 1.5.0,
     pretty-package-versions 2.1.1, and php-code-coverage stays 14.6.3. Stop if it differs.
2. **Composer scripts**: change `test` and `test:coverage` as in Decision 8.
3. **[tests/TestCase.php](../tests/TestCase.php)**:
   - Add `setUp()`. It calls `parent::setUp()`, then `expectsDatabaseQueryCount(0)` when
     `class_uses_recursive(static::class)` contains none of `RefreshDatabase`, `DatabaseMigrations`,
     `DatabaseTransactions` or `DatabaseTruncation`.
   - Remove the now-redundant `setUp()` from [tests/UnitTestCase.php](../tests/UnitTestCase.php) and
     update its docblock.
4. **Flagged classes**: add `use RefreshDatabase;` to the four classes in Context, and to any other
   class the guard flags on the first serial run.
5. **Audit follow-ups**: confirm `ApiRateLimitSharedStoreTest`'s cache assertion is prefix-agnostic:
   it matches `key LIKE '%<counter>:timer'` in
   `tests/Feature/Http/ApiRateLimitSharedStoreTest.php:159-163`, so the parallel cache prefix cannot
   break it. Confirm the vendored `create-testing-database.sh` grants `testing%`.
6. **CI** ([.github/workflows/ci.yml](../.github/workflows/ci.yml)):
   - `tests` job: after `Prepare .env`, add `Grant Parallel Test Databases` (Decision 5). The
     `Run PHPUnit With Coverage Gate` command does not change, and gets no `--recreate-databases`
     (Decision 10).
   - New `tests-phpunit-12` job, named `PHPUnit 12 Compatibility`, copying the `tests` job's runner,
     `timeout-minutes: 15`, MySQL service and extension list (the service-parity check compares them).
     Its steps:
     1. checkout with `persist-credentials: false`
     2. setup-php with `coverage: none`
     3. `ramsey/composer-install`
     4. `composer update 'phpunit/phpunit:^12.5.23' brianium/paratest --with-dependencies --no-interaction --no-progress --no-ansi`
     5. `Require PHPUnit 12`: read the version from `vendor/bin/phpunit --version`, and fail with
        `::error::Expected PHPUnit 12, Resolved <version>` unless it starts with `12.`
     6. `Prepare .env`
     7. the grant step
     8. `composer test`
   - Add it to the `All Quality Gates` `needs:` list and its `check` lines, and to the header comment.
7. **Docs**:
   - Rewrite [docs/how-to/testing.md](../docs/how-to/testing.md) "One Suite at a Time Against One
     Testing Database" as "Parallel Workers and Tokenized Databases". It covers worker databases named
     `testing_test_<token>`, `--processes`, serial debugging with `sail artisan test`, why two runs
     must never overlap, `--recreate-databases` and `--drop-databases` for resetting and removing the
     worker databases, and the fix for a missing grant
     (`./vendor/bin/sail exec mysql bash /docker-entrypoint-initdb.d/10-create-testing-database.sh`).
     It also says three more things. Collision flags go first. Agent runs go through PAO, where those
     two flags do nothing (`./vendor/bin/sail bash -c 'PAO_DISABLE=1 composer test -- --drop-databases'`
     turns PAO off). `--functional` is unsupported, because `GeoipUpdateCommandTest` writes a fixed
     path. For coverage plus clean-up, it gives the manual form
     `./vendor/bin/sail artisan test --parallel --drop-databases --coverage-clover=storage/coverage/clover.xml`,
     because appending `--drop-databases` to `composer test:coverage` puts it after
     `--coverage-clover` and Collision does not see it.
   - Update the quality-gates table row for `composer test`, and the
     [README.md](../README.md) command list.
   - Add a `[Unreleased]` entry to [CHANGELOG.md](../CHANGELOG.md).

## Test Plan

All skeleton commands run through `./vendor/bin/sail` unless the step says CI.

1. Serial baseline on the branch, before the scripts change (Implementation step 2):
   - `artisan test --coverage-clover=...`: record the tests, assertions and Clover
     `statements`/`coveredstatements`.
   - `time ./vendor/bin/sail composer test`, three times: record the median wall clock and the
     output of `./vendor/bin/sail exec laravel.test nproc`.
2. `composer test` and `composer test:coverage:check`: green, with the same test count as step 1,
   identical Clover counts, and an assertion count that matches the serial run of the same commit.
   The guard adds one assertion per test class with no database trait, so the post-change serial
   count is 5,922 rather than the 5,843 baseline. Time `composer test` three times as in step 1 and
   record the median next to the serial one. This is reported in the PR, not gated.
3. Adversarial cases from Failure and Edge Cases, each on a throwaway commit that is never pushed to
   `main`: failing test, worker `exit(1)`, invalid `#[CoversClass]` target, a query in a class with
   no database trait. All must exit non-zero, under both `composer test` and the PHPUnit 12 leg.
   Also run the grant step's `run:` block from a shell with `MYSQL_CONTAINER=`; it must exit 1
   with an `::error::` line naming the empty ID before it reaches `docker exec`. Run the
   `Require PHPUnit 12` command against the 13.x lock; it must exit 1 with
   `::error::Expected PHPUnit 12, Resolved 13.5.2` (or the resolved 13.x version). If either
   block lives inline in `ci.yml`, copy the block verbatim rather than reimplementing it. No wrapper
   script is needed: the grant runs only in CI, and local Sail volumes already carry it; the docs
   give the one-line fix for volumes created before the init script was mounted.
4. `composer test -- --filter=SecurityHeadersTest` and `composer test -- --processes=1`. Then run
   `./vendor/bin/sail bash -c 'PAO_DISABLE=1 composer test -- --drop-databases'`. No
   `testing_test_%` database may be left afterwards.
5. **PAO, a merge gate.** `./vendor/bin/sail bash -c 'PAO_FORCE=1 composer test'` prints PAO's JSON
   with `"tool":"paratest"`, `"result":"passed"` and the test and assertion counts from step 1.
   `SHOW DATABASES LIKE 'testing_test_%'` lists one database per worker. CI never runs PAO, so a
   failure here blocks the merge.
6. Ten back-to-back `composer test` runs, five of them with `-- --order-by=random`: zero failures.
7. CI on the PR: `PHPUnit + Coverage` and `PHPUnit 12 Compatibility` green. Record the
   `Run PHPUnit With Coverage Gate` step time on three runs. The median must be at or below 70 s
   (2x faster than 141.5 s). Otherwise stop and report the numbers. A smaller win merges only if the
   owner accepts it in the PR. Four vCPUs, pcov in every worker and one `migrate:fresh` per worker
   make 2x likely, not certain. The `Require PHPUnit 12` step logs a 12.5.x version.
8. Skeleton gates: `composer lint`, `composer analyse`, `composer verify:service-parity`,
   `composer lint:links`, actionlint, zizmor.

## Rollout and Rollback

- Rollout: one PR. Commit `plans/plan-parallel-tests.md` with it, and record the CI and local
  before/after timings in the PR body.
- Rollback: remove `--parallel` from the two scripts. That restores the serial run. ParaTest, the
  grant step and the guard can stay, because each is harmless in serial runs. To drop PHPUnit 12,
  delete the compatibility job and narrow the constraint back to `^13.3`.

## Risks

- **Hidden shared state that the audit missed.** Mitigated by the guard, the repeat runs and the
  random order.
- **Database wildcard grants (`testing%`) are deprecated in MySQL 8.4** (MySQL 8.4 Reference Manual,
  "GRANT Statement", `dev.mysql.com/doc/refman/8.4/en/grant.html`; the site returns 403 to the link
  checker). Sail relies on them too. If a later MySQL removes them, switch CI to explicit grants for
  `testing_test_1..N`, with N pinned through `--processes`.
- **The PHPUnit 14 upgrade is blocked until ParaTest supports 14.** ParaTest 7.31 requires
  `^13.5.1`. Keeping `--parallel` means waiting for a ParaTest release (or Laravel support for native
  workers) before moving to 14.
- **PAO replaces `ParallelRunner` for agent runs, and CI never runs PAO.** The spike showed that
  database switching still works, but `--recreate-databases` and `--drop-databases` do nothing. The
  workaround is `PAO_DISABLE=1`, set inside `sail bash -c`, because Sail does not forward it. A PAO
  upgrade can break agent runs without failing CI, so re-run Test Plan step 5 whenever the lock
  changes `laravel/pao`.
- **Developer volumes created before Sail's init script was mounted** lack the grant. The docs give
  the one-line fix.
- **The output format changes** (ParaTest printer). Re-check the docs' "PHPUnit Warnings: N" guidance
  against parallel output in Test Plan step 3.

## Audit Fixes (2026-12-19)

A second review of the plan led to these changes:

- **`cacheDirectory` dropped.** ParaTest needs a cache directory to warm the coverage cache, but
  Collision already passes one (see Evidence).
- **PAO is a merge gate.** CI sets `PAO_DISABLE`, so Test Plan step 5 is the only run of the runner
  that agents use. The spike showed that database switching works under PAO and that the drop and
  recreate flags do not.
- **The grant step fails loudly** when `job.services.mysql.id` is empty.
- **The PHPUnit 12 job checks the resolved version** before it runs the suite.
- **Collision flag order** is written down in the plan.
- **`--functional` is unsupported.** A fixed path that one class uses is safe only while ParaTest
  sends whole files to one worker.
- **The data provider claim** is now backed by a search (see Evidence).

## Open Questions

1. Keep the PHPUnit 12 compatibility job past 2027-02-05, when 12.5 bugfix support ends?
   **Recommended: no.** Remove it and narrow to `^13.3` during the PHPUnit 14 upgrade. Until then it
   proves the 12.5 path.
2. Pin `--processes` in CI? **Recommended: no.** `auto` follows the runner. Pin it only if Test Plan
   step 7 shows that memory or MySQL limits make `auto` slower.

## Definition of Done

- [ ] Test Plan steps 1 to 8 pass, with numbers recorded in the PR.
- [ ] Test Plan step 5 passed under PAO, with the same counts as the serial run.
- [ ] CI step median at or below 70 s, or a smaller median the owner accepted in the PR, with
      identical counts and coverage.
- [ ] Local serial and parallel `composer test` wall clocks recorded in the PR, with the CPU count.
- [ ] The PHPUnit 12 and 13 legs are green in GitHub Actions.
- [ ] Skeleton docs and changelog updated. The `testing_1` naming error is fixed.

## References

- [Laravel 13: Running Tests in Parallel](https://laravel.com/docs/13.x/testing#running-tests-in-parallel)
- [Laravel `TestDatabases`](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Testing/Concerns/TestDatabases.php)
  and [`ParallelRunner`](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Testing/ParallelRunner.php)
- [Collision `TestCommand`](https://github.com/nunomaduro/collision/blob/v8.x/src/Adapters/Laravel/Commands/TestCommand.php)
- [ParaTest](https://github.com/paratestphp/paratest) and [Packagist](https://packagist.org/packages/brianium/paratest)
- [PHPUnit Supported Versions](https://phpunit.de/supported-versions.html) and
  [PHPUnit 13.5 Command-Line Options](https://docs.phpunit.de/en/13.5/textui.html)
- [PHPUnit Parallel Test Execution (PR 6784)](https://github.com/sebastianbergmann/phpunit/pull/6784)
- [Laravel PAO Paratest Starter](https://github.com/laravel/pao/blob/main/src/Drivers/Paratest/Starter.php)
- [Sail `create-testing-database.sh`](https://github.com/laravel/sail/blob/1.x/database/mysql/create-testing-database.sh)
- [GitHub Actions Contexts](https://docs.github.com/en/actions/reference/workflows-and-actions/contexts)
  and [Secure Use Reference](https://docs.github.com/en/actions/reference/security/secure-use)
- [Composer Scripts](https://getcomposer.org/doc/articles/scripts.md) and
  [`composer update`](https://getcomposer.org/doc/03-cli.md#update-u-upgrade)
- [Fowler, Eradicating Non-Determinism in Tests](https://martinfowler.com/articles/nonDeterminism.html)
