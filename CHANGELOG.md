# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [4.0.5] - 2026-12-20

### Changed

- **Parallel PHPUnit Runs:** `composer test` and `composer test:coverage` now run through `artisan test --parallel` with ParaTest. Each worker gets its own `testing_test_<token>` database; the base `TestCase` fails a test that queries the database without a database trait. CI grants the Sail `testing%` grant to the MySQL service and adds a PHPUnit 12 compatibility job.

## [4.0.4] - 2026-12-17

### Fixed

- **Guzzle Proxy Header:** `guzzlehttp/guzzle` moves from 8.8.0 to 8.8.1, and `guzzlehttp/psr7` moves from 3.6.2 to 3.7.0. Versions before 8.8.1 accept a proxy request header as the HTTP proxy on CLI application servers ([Guzzle Proxy Header Advisory](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw)).

## [4.0.3] - 2026-12-16

### Changed

- **CI Registry Mirror:** CI now reads every Docker Hub image through `mirror.gcr.io` at the same digest: the MySQL and Valkey services, the Hadolint, ShellCheck, actionlint, and Semgrep engines, and the Ubuntu base-image probe. `compose.yaml` and `docker/8.5/Dockerfile` stay canonical; `verify:service-parity` and the base-image probe normalize the registry prefix, and the scripts keep their digest pins. This avoids the hosted runner's anonymous Docker Hub pull quota without changing the image bytes.
- **Documentation Restructured:** `docs/` now follows Diátaxis (`tutorials/`, `how-to/`, `reference/`, `explanation/`); the repository README and cross-links were updated. Flat paths from the previous layout remain as one-line redirect stubs for one release cycle.
- **Docker Bootstrap Uses the Built App Image:** The Quick Start and local-development guide build the pinned PHP 8.5.12 app image and run `composer install` inside it, replacing the floating PHP 8.4 Sail Composer image. The host-only `composer setup` script is removed because its host npm and Artisan steps conflicted with the Sail-first workflow.
- **Dependabot House Cadence:** `.github/dependabot.yml` now runs weekly on Monday 09:00
  Europe/Dublin with documented 7-day cooldown behaviour, `rebase-strategy: auto`,
  grouped minor/patch updates (Composer production vs development, npm production vs
  development, GitHub Actions), and an open pull request cap of 5 per ecosystem.
  Commit subjects keep Dependabot's `chore(deps)` / `chore(deps-dev)` detection.
  The dead root `docker` entry is removed; Sail Ubuntu digest refreshes stay on
  `/docker/8.5`.
- **Renovate Service Stack Parity:** `.github/renovate.json` enables the
  `docker-compose` manager and groups each of MySQL and Valkey with workflow
  `services:` images (`service stack mysql` and `service stack valkey` with
  `service-stack-*` branch slugs), so one pull
  request per engine updates `compose.yaml` and `.github/workflows/ci.yml` together
  and `composer verify:service-parity` stays green. Major line jumps for those
  images remain manual; `minimumReleaseAge` caveats for Docker Hub are documented
  in the config.
- **Renovate Tool and Mirror Pins:** `.github/renovate.json` adds `custom.regex`
  managers for the digest-pinned tool engines (Semgrep, Zizmor, Hadolint,
  ShellCheck, actionlint) and the mirror-prefixed CI service images, so those
  pins stop being hand-bumped and stay grouped with `compose.yaml`. CI pins
  `RENOVATE_PACKAGE_VERSION` to `44.82.4` and the testing runbook names the same
  version, so a fresh runner or laptop validates the config with one engine. Each
  `packageRules` entry states the 7-day `minimumReleaseAge` explicitly so the
  Semgrep Renovate rule passes; the Renovate app is still required for the config
  to run.

### Fixed

- **Symfony Security Advisories Patched:** `composer update "symfony/*"
  --with-all-dependencies` moves the Symfony 8.2 line from 8.2.1 to 8.2.2, clearing
  27 advisories across six packages reported on 2026-12-16, including
  `symfony/error-handler` CVE-2026-149630 and `symfony/routing`
  CVE-2026-149619/CVE-2026-149621. `composer audit --locked` is clean.
- **Docs Links Repointed:** the OpenAPI tooling page now links Stoplight Studio and
  Spectral at their GitHub repositories instead of `stoplight.io`, which answers the
  link gate with `403` for automated runners.

## [4.0.2] - 2026-11-19

### Changed

- **Composer Dependencies Updated:** `composer update` within the declared constraints
  bumps Laravel framework 13.42.0 to 13.43.0, Sanctum 4.4.0 to 4.5.0, Tinker 3.1.0 to 3.2.0,
  Telescope 5.28.0 to 5.29.0, Sail 1.70.0 to 1.71.0, geoip2 3.4.0 to 3.5.0, and the
  transitive set those releases require; `composer.lock` carries the resolved set
- **npm Dev Dependencies Updated:** the Dependabot basic-ftp and proxy-agent bump merged as
  PR #57; the conflicting npm minor-and-patch group PR #56 was closed and the same updates
  applied with `npm update` so the lock file resolves cleanly. Production audit stays clean
- **GitHub Actions Upload-Sarif Bumped:** `github/codeql-action/upload-sarif` 4.38.3 to
  4.39.3, merged as PR #55

## [4.0.1] - 2026-11-19

### Added

- **Branch Hygiene Runbook:** `docs/how-to/branch-hygiene.md` records the trunk model (`main` only),
  the branch lifecycle, and the Dependabot comment commands, and the README, releasing, and
  testing docs link to it. The **All Quality Gates** check it names is the `ci` summary job in
  the workflow
- **Dedicated Session-Revoke IP Ceiling:** `API_AUTH_SESSIONS_REVOKE_IP_CEILING_PER_MINUTE`
  (`api.auth_sessions_revoke_ip_ceiling_per_minute`) gives `auth-sessions-revoke` its own
  per-IP ceiling instead of sharing the password-change bucket; `config/api.php`,
  `.env.example`, `.env.ci`, and the rate-limiting table name it

### Changed

- **Default Database Connection Is MySQL:** `config/database.php` falls back to `mysql`
  rather than `sqlite`, matching every shipped env file, the documented MySQL-only stack, and
  the CI service. A deployment that relied on the old fallback should set
  `DB_CONNECTION=sqlite` explicitly. `post-create-project-cmd` no longer creates
  `database/database.sqlite`
- **`composer ci` Chains the npm Lock Check:** `@lint:npm` now runs beside `lint`, so the
  local chain no longer misses a gate CI runs; the README chain list and releasing runbook
  match
- **PHPUnit Env Trimmed:** `phpunit.xml` no longer sets `PULSE_ENABLED` or
  `NIGHTWATCH_ENABLED`; neither package is installed
- **OpenAPI Corrections:** the client-credentials endpoint documents its RFC 6749 `400`
  error body (was `422`), the password change requires 12 characters, the reset token caps at
  64, `/health` is documented as public and per-IP throttled, login and registration carry
  separate ceilings, `/auth/email/verify` and `/auth/email/resend` document `403`, and the
  runtime example reports PHP 8.5.12
- **Rate-Limit and Permission Docs Corrected:** the session-revoke row names its own key,
  the local-only ceiling wording matches `perIpCeiling()`, the coverage claim covers
  authenticated `/api` routes, and the roles and sessions rows match the seeder and policies
- **Testing and Release Docs Updated:** the obsolete coverage-timeout and `tests/phpstan`
  sections are gone, the releasing gate list is complete, the tag SHA is verified before the
  push, the OpenAPI verify base override is documented, and the runbook removes the
  in-flight compare exemptions after the tag

### Fixed

- **Webhook Delivery Correctness:** `increment('failure_streak')` returns the affected-row
  count, not the new streak, so auto-disable could never trigger at its threshold; the job
  now reads the attribute. `$tries` and `$timeout` follow `api.webhook_delivery_*`,
  `failed()` marks `Exhausted` when a worker dies, a redelivered job skips an already
  `Delivered` row, and a late failure cannot overwrite `Delivered`
- **Webhook SSRF Screening Hardened:** bracketed IPv6 literals are stripped before the IP
  check, CGNAT `100.64.0.0/10` and 6to4 `2002::/16` are screened explicitly, and the guard
  runs again immediately before each delivery so a host that resolves private after
  registration fails instead of sending
- **CSP Log Flooding Capped:** one anonymous report POST can carry thousands of tiny reports;
  the action logs at most 16 per request and records the truncation once
- **Suspended Accounts Cannot Resend Verification Mail:** `/auth/email/resend` now runs
  `active.account` and the baseline `throttle:api`, and a regression test covers the `403`

## [4.0.0] - 2026-11-18

### Added

- **Audit Actor Include:** `GET /api/audit-logs` now accepts `include=actor` beside
  `include=user`, so a row answers both who the event happened to and who performed it.
  The acting principal differs from the subject for a privileged action on another User's
  account and is `null` for a self-service action or a system event. `requiredSelectColumns()`
  keeps `actor_user_id` in the SQL select only while the include is requested.
- **Compact User Reference Payload:** `UserReferenceResource` (`id`, `name`, `email`, `phone`,
  `created_at`, each sparse-aware) replaces `UserResource` for an included party on Audit Logs
  and Web Sessions. The profile payload emits roles, permissions, team, and MFA state, which a
  page of rows repeated per party. The permission-gated `email` allow-list is unchanged: a
  viewer without `users.view-email` receives no `email` key at all.
- **`__Host-` Session Cookie:** `SessionCookieName` applies the browser-enforced `__Host-`
  prefix when the cookie is `Secure`, scoped to `Path=/`, and carries no `Domain`, which stops
  a sibling subdomain planting a session identifier the application would trust. Plain-HTTP
  local development and any deployment pinning `SESSION_DOMAIN` or a non-root path keep the
  unprefixed name, because a browser drops an illegal prefixed cookie silently.
- **Cross-Origin Isolation Headers:** every response carries `Cross-Origin-Opener-Policy:
  same-origin` and `Cross-Origin-Resource-Policy: same-origin`. CORP is consulted for no-cors
  loads only, so a CORS-approved `fetch()` from a browser frontend is unaffected.
- **`testing` SQLite File Is Ignored:** a host-side `artisan test` writes a database named by
  `phpunit.xml` into the working directory; it is now gitignored rather than one `git add -A`
  away from being committed.

### Changed

- **API Reference Requires Authentication (breaking):** `/api/docs` and `/api/openapi.yaml`
  now sit behind `auth:sanctum` plus `throttle:60,1` in every environment and answer the `401`
  envelope to a guest. The specification enumerates every path, field, enum, and error code, so
  publishing it anonymously hands an attacker the reconnaissance work ASVS 13.4.5 and OWASP
  API9:2023 expect the application to withhold. `EnsureCanViewApiDocs`, the `api-docs`
  middleware group, and `API_DOCS_BASIC_AUTH_USER` / `API_DOCS_BASIC_AUTH_PASSWORD` are
  removed. A consumer that relied on public docs must send a bearer token or a signed-in
  session.
- **Environment Template Defaults Are Secure (breaking):** `.env.example` ships
  `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_ENCRYPT=true`, and
  `SESSION_SECURE_COOKIE=true`. A template copied onto a plain-HTTP hostname the browser does
  not treat as trustworthy loses sign-in until `SESSION_SECURE_COOKIE=false` is set in a local
  `.env`; the header note explains why. `SESSION_ENCRYPT=true` changes the stored payload
  format, so existing sessions are invalidated on upgrade.
- **CORS Headers Are Named:** `allowed_headers` lists the documented headers plus
  `X-XSRF-TOKEN` instead of `*`, so a client sending a header the contract never defined is
  visible rather than silently accepted. `exposed_headers` publishes `Retry-After` and the
  `X-RateLimit-*` family so a cross-origin client can back off before it is refused.

## [3.6.0] - 2026-11-15

### Added

- **npm's Release-Age Policy Is Enforced, Not Assumed:** `.npmrc` sets
  `min-release-age=7`, which npm added in 11.10.0; npm 10 ignores the key silently, and the
  Node 22 matrix leg shipped npm 10.9. `package.json` now declares `engines.npm >=11.10.0`,
  and `engine-strict=true` turns an older npm into `EBADENGINE` at `npm ci` instead of a
  policy that was never read. The frontend matrix installs npm 11.19.1 - the version the
  `.nvmrc` Node and the Sail image bundle - before `npm ci`, and verifies the version
- **Production npm Advisories Gate the Security Audit:** the `audit` job now runs
  `npm audit --omit=dev --audit-level=critical` (`npm run audit:prod`) beside
  `composer audit`, so a critical advisory in a dependency that ships fails CI. Dev-only
  advisories stay on Dependabot's surface, where an unfixable transitive range cannot block
  every merge
- **Base Image References Are Resolved, and the Sail Base Is Pinned:**
  `docker/8.5/Dockerfile` pins Ubuntu Noble by tag and index digest, following Docker's
  build best practices and the OSSF Scorecard Pinned-Dependencies check.
  `scripts/lint/check-base-image-refs.py` requires every `FROM` and `COPY --from=` to carry
  a digest and resolves it against its registry with `docker buildx imagetools inspect`,
  retries rate-limited probes as inconclusive, and runs as the new `base-images` CI job.
  Dependabot's `/docker/8.5` entry refreshes the digest within the tag while leaving the
  Noble line a deliberate migration

### Changed

- **The npm Lock Check Covers Both Engine Ranges:** `scripts/check-npm-lock.mjs` compares
  `engines.node` and `engines.npm` between `package.json` and the lock's root metadata, so
  the new npm floor cannot go stale in `package-lock.json` unnoticed

## [3.5.1] - 2026-11-14

### Added

- **Workflow Runner Labels Are Gated:** `scripts/lint/lint-runner-labels.py` fails a workflow
  that names a moving GitHub-hosted alias (`ubuntu-latest`, `macos-latest`) directly, in a
  `runs-on` sequence or mapping, or as the `||` fallback inside an expression - forms
  `actionlint` accepts or cannot statically evaluate. The `workflow-lint` job runs it, so a
  repository that resolves its runner from `${{ vars.GH_RUNNER_NAME || 'ubuntu-26.04' }}`
  cannot quietly ship the moving fallback the variable was meant to remove. README and
  `docs/how-to/testing.md` carry the local command (step 9a)
- **Environment Parity Covers Duplicates and Shadowed Defaults:** `EnvExampleParityTest` now
  fails when `.env.example` or `.env.ci` declares one key on two lines, because dotenv keeps
  the last declaration and turns an edit to the first into a silent no-op, and when an empty
  declaration (`KEY=`, `KEY=""`, or the reserved `empty` / `(empty)`) hides a non-empty
  `env()` default. The reader handles quotes, inline comments, and nested defaults, so a
  closure or array default is compared whole

### Changed

- **Semgrep Pins the Release, Not Only the Digest:** `scripts/semgrep.sh` tags the engine image
  `1.177.0` beside its digest and derives the release from that reference. A host CLI runs only
  when it is that release; a newer `brew` install falls back to the digest-pinned image instead
  of scanning with a different rule set, and a mismatched CLI with no Docker fails with both
  versions named
- **OpenAPI Examples Check Every List Row:** `scripts/openapi-compare-envelope.php` kept only
  the first list item's shape, so a valid first row hid a later row with a missing or mistyped
  field. It now keeps every actual item's shape and compares each against the documented item,
  while leaves still compare exactly - a documented `null` does not match a concrete value
- **Dependencies Refreshed:** `composer update --with-all-dependencies` moved 96 packages
  within the existing constraints - `laravel/framework` 13.38.0 to 13.42.0, Symfony 8.1.9 to
  8.1.11, PHPUnit 13.4.3 to 13.4.7, Larastan 3.13.2 to 3.15.0, and
  `spatie/laravel-permission` 8.3.2 to 8.5.0 among them - and dropped `theseer/tokenizer`,
  which PHPUnit's coverage package no longer requires. No major-version jump or `composer.json`
  constraint change is included
- **Class Member Docblocks Completed:** 91 application, test, factory, and seeder files gained
  193 `@var` tags on constants and properties plus 27 missing `@param` / `@return` descriptions
  the structure convention requires, and 14 malformed nested `/**` blocks that had accumulated
  inside existing docblocks were repaired. Comment-only: the executable token stream of every
  file is unchanged
- **APP_VERSION Placeholders Caught Up:** the commented overrides in `.env.example` and
  `.env.ci` still named 3.4.0 through the v3.5.0 release; both now track 3.5.1

### Fixed

- **Composer Audit Is Clean Again:** the lock carried 10 advisories across 7 packages -
  `laravel/framework`, `phpunit/phpunit`, and five Symfony components - and
  `composer audit --locked` failed the release. The refresh above clears every one; the gate
  now reports no security vulnerability advisories
- **Level 10 Survives the Upgraded Rules:** the newer PHPStan/PHPUnit releases surfaced two
  test-only type findings: a fixture-length guard compared two literals PHPStan could prove
  always true, and `VerifyEmailNotificationTest` read Laravel 13.42's now-nullable
  `MailMessage::$actionUrl` without narrowing it. The guard reads the configured cap and the
  test narrows the URL, so neither finding is suppressed

## [3.5.0] - 2026-10-25

### Added

- **The CI Stack Is the Dev Stack:** `composer verify:service-parity` fails when a workflow's
  `services:` image is not the `compose.yaml` pin for that role - CI ran `mysql:8.4` and
  `redis:alpine` while a developer ran `mysql:8.4.13` and Valkey 9.1.2, so the one job that
  exercises the production queue contract used a different cache engine than every local run -
  and when a job that installs the lock does not offer an extension `composer.json` requires.
  It runs in the `static-analysis` job, so the aggregate gate already requires it
- **The Extensions the Application Needs Are Declared:** `composer.json` now requires
  `ext-redis`, `ext-igbinary` and `ext-pdo_mysql`. The application could never run without
  them - the cache connection defaults to phpredis and Predis is not installed - but an
  install on a host that lacked them failed at runtime instead of at `composer install`. Every
  CI job installs the extension set the Sail image carries for them, and that list is gated

### Changed

- **The Service Images Are Pinned and Current:** `compose.yaml` pins `mysql:8.4.13`, the newest
  8.4 LTS patch, and moves the cache service to `valkey/valkey:9.1.2-alpine`, the BSD-licensed
  Linux Foundation fork that speaks the protocol phpredis uses and that distributions and managed
  clouds have consolidated on. Both carry a digest, so neither the MySQL patch nor the cache
  engine can move under a clone. CI runs those same two images. The service keeps the name
  `redis`, so every `REDIS_*` variable is unchanged, but `sail-redis` has to be recreated when
  that line moves: a Redis 8 RDB is not readable by Valkey 9.

## [3.4.0] - 2026-10-25

### Added

- **The Runtime Is Pinned, Not Inferred:** `.php-version` (8.5.12) and `.nvmrc` (24.22.1, the
  current Node LTS) are the canonical pins; `composer verify:php-version` fails a change that
  lets `composer.json`, `config.platform.php`, the vendored image's `ARG PHP_VERSION`, a
  `setup-php` step or a `setup-node` step disagree with them, and
  `composer verify:php-cve-floor` fails below the patched release for the PHP line. Both run
  as steps inside the existing `static-analysis` job, so the aggregate gate already requires
  them
- **A Vendored Sail Runtime:** `compose.yaml` builds `docker/8.5`, a committed copy of the Sail
  runtime, because the arguments that pin PHP and Node cannot live in `vendor/`. A clone
  without those four files cannot build the image at all
- **Scanner Wrappers and Two New Gates:** `scripts/run-shellcheck.sh`,
  `scripts/run-hadolint.sh`, `scripts/run-actionlint.sh` and `scripts/run-zizmor.sh` own their
  pinned engine images, so the documented local command and the CI gate run one command, and
  `hadolint` and `shellcheck` are new required jobs

### Changed

- **The Language Runtimes Move Up:** the PHP floor is `^8.5.12` with `config.platform.php`
  pinned to match; the image installs PHP 8.5.12 and Node 24.22.1 exactly - the official
  tarball, asserted at build time - and leaves npm as that Node release ships it (11.19.1)
  instead of upgrading it unpinned
- **`node_modules` Is a Volume the Container Owns:** it is no longer part of the bind mount, so
  a host `npm ci` can no longer replace the container's Linux native modules and break every
  JavaScript command until the tree is rebuilt
- **Every Command Runs Through Sail, npm Included:** the cold start installs JavaScript
  dependencies with `./vendor/bin/sail npm ci` and builds with
  `./vendor/bin/sail npm run build`
- **Dependencies Refreshed:** `composer update` and `npm update` through Sail

### Fixed

- **A Dead Assignment the New ShellCheck Gate Surfaced:** `scripts/pen-test-auth.sh` parsed a
  third seeded id into `LIST_C` and never read it; the assignment is gone
- **The Cold Start Could Not Reach a Booting App:** the old steps ran bare `composer install`
  and `php artisan key:generate` on the host, which the `^8.5.12` floor breaks

## [3.3.3] - 2026-10-16

### Changed

- **Semgrep Excludes an Upstream False Positive:** `p/php`'s `exec-use` rule began reporting plain Eloquent and factory calls - `Model::create`, `Factory::new`, `->query()` - with no `exec`, `shell_exec`, `system`, `passthru`, `popen`, or `proc_open` anywhere under `app/`, which failed the gate in CI and left nothing in the code to repair. The rule is excluded in `scripts/semgrep.sh` with that reason beside it, the way the GitHub-Actions tag rule already is; the rest of the pack still runs
- **The Test Entries Outlive Composer's Timeout:** `test` and the composite `test:coverage:check` disable Composer's 300-second `process-timeout`, the way `test:coverage` already did - the composite spawns `composer test:coverage` as a child process, so the flag on `test:coverage` never covered it, and the suite's wall-clock moves either side of that limit with machine load. A run killed at it says nothing about the tests

### Fixed

- **The Seeded Guard Is Derived, Not Literal:** the seeder wrote `guard_name` as the literal `web` while the sync below resolves roles through `Guard::getDefaultName()`, so any other configured default guard seeded rows the same run could not find and the reseed died with `RoleDoesNotExist` instead of converging; the guard is now read once and used for the writes and the lookup. The reseed also takes an atomic lock for its write phase, with the meaning `migrate --isolated` gives a deploy - `syncPermissions` detaches a role's grants before re-attaching them, so overlapping runs can duplicate a pivot key or leave a role holding none - and the lock's duration is bounded, so a holder killed before it could release cannot block later runs
- **The Host Port Comes From Compose:** `docs/how-to/testing.md` derived the host port by parsing `APP_PORT` out of `.env`, which misses every spelling Compose accepts (spaces around the `=`, single or double quotes, an inline comment) and misses an exported override entirely; it now asks Compose which port it published

## [3.3.2] - 2026-10-16

### Fixed

- **Release Runbook Staged a Path List, Not the Tree:** `docs/how-to/releasing.md` step 3 staged the bump with `git add CHANGELOG.md composer.json docs/ .env.example .env.ci`, which omits `composer.lock` - the file the same step's `composer update --lock` has just rewritten, because Composer's `content-hash` covers the `version` field the bump edits. Every local gate reads the working tree, so `composer lint:composer` passed with the lock left unstaged and only CI failed, on the pushed commit (`exit 2`, `# Lock file errors`). The step now stages the tree with `git add -A` and requires `git status --porcelain` to print nothing - the same guarantee Composer's lock guidance, `npm ci`, Cargo's `--locked`, and pnpm's CI-default `--frozen-lockfile` assume of a release commit

## [3.3.1] - 2026-10-15

### Changed

- **Dependency Bumps Land as One Release:** `giggsey/libphonenumber-for-php` to 9.0.41 - the one runtime bump here, which moves phone-number metadata and validation - plus `laravel/telescope` to 5.26.0, `larastan/larastan` to 3.13.0, `phpstan/phpstan-phpunit` to 2.1.1, `concurrently` to 10.0.6, `vite` to 8.3.4, and `shell-quote` to 1.12.0 as a transitive npm bump, while CI moves `shivammathur/setup-php` to 2.40.0 and `github/codeql-action` to 4.38.3 ([#33](https://github.com/Aontaigh/laravel-api-skeleton/pull/33), [#34](https://github.com/Aontaigh/laravel-api-skeleton/pull/34), [#36](https://github.com/Aontaigh/laravel-api-skeleton/pull/36), [#37](https://github.com/Aontaigh/laravel-api-skeleton/pull/37), [#38](https://github.com/Aontaigh/laravel-api-skeleton/pull/38), [#39](https://github.com/Aontaigh/laravel-api-skeleton/pull/39), [#40](https://github.com/Aontaigh/laravel-api-skeleton/pull/40)). Seven Dependabot pull requests landed as one release rather than seven, and each was green only against the `main` it branched from, which is not the same claim as the set being green together - so the combined tree was re-verified before the tag: the full `composer ci` chain, the frontend build, and the adversarial pen test

## [3.3.0] - 2026-10-15

### Changed

- **Roles and Permissions Seeding Writes Atomically:** `RolesAndPermissionsSeeder` ran a `findOrCreate` per permission and per role - a read-then-write whose read loses a race, so two seeders sharing one database both missed, both wrote, and the loser's plain INSERT died on the unique key (`1062 Duplicate entry`). Each table now converges with one `upsert` on `(name, guard_name)`, which turns the losing INSERT into an UPDATE of the winner's row, and the permission cache is flushed after the writes but before `syncPermissions` - a cached collection resolved after the upserts would not contain the rows they had just created. A new feature test primes Spatie's cache to reproduce the losing process's read, and the reseed migration that calls this seeder carries the same reasoning in its docblock
- **Environment File Sections Renamed, Reordered, and De-duplicated:** `Local Port Overrides` is `Sail Ports` in `.env.example` and `.env.ci`, because the section holds Compose host ports and nothing else - and CI publishes none of them. The `Frontend` section moved ahead of `GeoIP`, so build-time client keys sit with the client surface instead of after the vendor boundary, and `.env.ci` no longer carries that section twice
- **Env Parity Test Pins Those Conventions:** `EnvExampleParityTest` matched only `SCREAMING_SNAKE_CASE` keys starting in column one, so `_PRIVATE`, `privateKey`, an indented key, or a space before the `=` slipped past the parity check entirely. The matcher now accepts every dotenv recognition shape, a new test asserts one blank line above every section divider in both env files, and the canonical-order test requires `Sail Ports` first, `Frontend` before `GeoIP`, and `Security Headers` last
- **Dependabot Guards the Two Migration Surfaces:** a `laravel/framework` major is ignored for the Composer ecosystem - a framework major moves the upgrade guide, the toolchain, and every consumer's contract together, so it is taken by hand - and the `mysql` and `redis` images are ignored for Docker because both pin a line (`mysql:8.4`, `redis:alpine`) rather than a version, which makes their bumps migrations rather than updates
- **Testing and Host-Port Docs:** `docs/how-to/testing.md` records that one suite at a time runs against the single `testing` database and that overlapping runs read as flakiness (`1062`, `1213`), that `phpunit.xml` forces that database while `.env.ci` points the app at it too - so step 4 clears the rows step 11 needs unless the app keeps its own - and that step 11 needs a non-`sync` queue, because a webhook ping processed inside the request is no longer pending. `README.md` documents the mirror of the port trap: `APP_URL` naming a port `compose.yaml` no longer publishes points every signed URL and emailed link at a dead port, with a one-line `curl` that proves the pair agrees
- **Link-Gate Exemptions Dropped:** the in-flight compare exemptions added for the `v3.2.2` cut came out once the tag resolved, so a stale pair cannot hide the next release's dead links

### Fixed

- **Release and Setup Commands Run Through Sail:** the version-sync and lock-refresh commands in `docs/how-to/releasing.md` and the key-generation command in `README.md` carried no Sail prefix, so on a host whose PHP is older than the `^8.5` this repo requires they failed inside `platform_check.php` before any code loaded

## [3.2.2] - 2026-10-12

### Changed

- **Development Dependency Bumps:** `phpunit/phpunit` to 13.4.1, `phpstan/phpstan-strict-rules` to 2.1.0, `larastan/larastan` to 3.12.3, `concurrently` to 10.0.5, and the grouped npm minor-and-patch updates. All dev-only: no runtime dependency, route, or response changes, and the full `composer ci` chain plus the frontend build pass on each bump

### Fixed

- **Force-Logout ID Validation No Longer Shadows Its Index:** `ForceLogoutUsersRequest::withValidator()` bound one name as the key of two sibling loops, so PHP's function-level scope had the second overwrite the first. The two passes now bind different names - `$position` while the raw input is walked, `$index` while the built array is re-walked. PHPStan 2.x reports the pattern as `foreach.keyOverwrite`, the code predates the rule, and the `larastan/larastan` bump is what surfaced it, so the fix landed ahead of the bump that found it rather than with it

## [3.2.1] - 2026-10-12

### Changed

- **Composer Metadata, Node Runtime, and npm Lock Gated:** `composer lint:composer` compares `composer.json` with its lock in CI, because a bare `composer validate` reports drift as a warning and exits `0`. `.nvmrc` holds the one Node version local tooling and CI both read, `engines.node` now names only the lines CI runs - `^22.12.0 || ^24.0.0 || ^26.0.0`, even majors only - and `engine-strict` makes that range enforceable. `npm run lint:npm` covers the field `npm ci` never compares, the lock's root `engines` range, which had drifted to record none at all. Dependabot and Renovate now own non-overlapping halves of the dependency surface, an unused Composer plugin allowance is gone, and the README and `docs/how-to/testing.md` carry the new step
- **Dependency Bumps:** `shell-quote` to 1.12.0 and `concurrently` to 9.2.5 ([#26](https://github.com/Aontaigh/laravel-api-skeleton/pull/26))
- **Link-Gate Exemptions Dropped:** the in-flight compare exemptions added for the `v3.2.0` cut came out once the tag resolved, so a stale pair cannot hide the next release's dead links

## [3.2.0] - 2026-10-11

### Added

- **Token Lifetime Ceiling in App Info:** `GET /api/app-info` now reports `auth.token_max_expiration_days` alongside `auth.token_expiration_days`, so a SPA can constrain its expiry picker to the same ceiling issuance enforces without hard-coding a copy of the policy. The OpenAPI `AppInfo` schema and example and the README's telemetry section carry the new field

### Changed

- **A Refused Service-Account Sign-In Is Recorded as Refused:** a service account attempting a password sign-in is a deliberate policy refusal rather than an unknown credential, so the audit trail labels it `refused` instead of `failed` and a triager can tell a machine identity reaching for an interactive flow from a wrong password. The HTTP response is unchanged - the same generic `422 Invalid Credentials` the enumeration hardening requires - so nothing is disclosed to the caller (`ServiceAccountAuthenticationException`)
- **Test Suite Aligned with the Structure Convention:** `RolesAndPermissionsMigrationTest` and `ApiRateLimitSharedStoreTest` gained their `Setup / Teardown` regions, with the shared-store test's teardown restoring the original `CACHE_STORE`; `AuthAuditLogIntegrityTest` is `final`; and the two index suites read a dotted `filter[…]` validation key through a `firstFilterError` helper, because `json('meta.errors.…')` cannot find a key Laravel stores literally
- **Client Deactivation Pinned at the Exchange:** a new case asserts the token endpoint refuses a client-credentials exchange for a client that is no longer active even while its secret still matches, which is the revocation switch an operator actually reaches for
- **Docblocks and Class Regions Completed:** the three system-health checks, `UpdateApiClientAction`, `ApiClientFilterQuery`, `IssueTwoFactorChallengeAction` and `UnitTestCase` gained the parameter and return descriptions and the region dividers the structure conventions require - stating what a `list<string>` holds after de-duplication, what a builder parameter constrains, and what a lifetime is measured in - following the same pass recorded above
- **Docs and Copy:** `StoreTokenRequest` now describes an explicit `null` expiry as the never-expire request the issuing Action refuses with `422`, rather than something that opts a Token into never expiring; the API-only comment in `bootstrap/app.php` reads correctly; and one test docblock uses British "normalised"

### Fixed

- **A Scoped Session Binding Closes a `403`-versus-`404` Oracle:** the `{web_session}` route parameter was bound globally, so a caller without the cross-user session abilities received `403` for another account's session and `404` for a missing one, and the difference mapped ids to rows. The binding is scoped to the caller's own sessions, so both answer `404` and a denial cannot confirm that a row exists

## [3.1.0] - 2026-10-10

### Changed

- **`401` and `403` Envelope Copy:** the two answers carried `Unauthenticated` and `Forbidden`, which restate the status code and name no remedy for the caller who reads them. They now carry `Authentication Required` and `You Do Not Have Permission To Do That`, both read from `messageForStatusCode()` so the table stays the single source of truth, and the OpenAPI examples, `docs/reference/permissions.md`, and the feature tests follow

### Fixed

- **Malformed Ids Resolved the Wrong Row:** every id-bound parameter (`{user}`, `{web_session}`, `{token}`, `{client}`, `{auth_audit_log}`, `{role}`, `{webhook_endpoint}`, `{team}`) accepted a malformed id - `7abc`, `07`, and `7e0` all resolved row 7 through the binder, because MySQL coerces a string with a numeric prefix - so a malformed URL answered for a real row rather than `404`, and the `403`-versus-`404` difference mapped ids to rows for a caller who may not read them. One `\z`-anchored `[1-9][0-9]*` pattern now constrains every numeric model key, pinned by `tests/Feature/Security/RouteBindingShapeTest.php`

## [3.0.2] - 2026-10-09

### Fixed

- **Expired Tokens Survived the Daily Sweep:** `sanctum:prune-expired` was scheduled without `--hours=0`, so the command's 24-hour default left a Personal Access Token that expired earlier the same day in the table through that run - still reading as live in an admin list until the next one. The scheduled command now passes `--hours=0`, and `tests/Feature/Console/ScheduledTokenPruningTest.php` asserts the flag so it cannot be dropped silently. Found while verifying the same pattern in the Integrations Hub release

## [3.0.1] - 2026-10-09

### Changed

- **CI Pin:** CI: bump `github/codeql-action/upload-sarif` from v4.38.1 to v4.38.2, digest-verified against the upstream tag ([#24](https://github.com/Aontaigh/laravel-api-skeleton/pull/24))
- **source-map-js Bump:** Bump `source-map-js` from 1.2.1 to 1.2.2 (transitive npm dependency); the lockfile also records the nested `@tailwindcss/oxide-wasm32-wasi` entries npm had omitted, and now reproduces from `npm install --package-lock-only` without a diff ([#25](https://github.com/Aontaigh/laravel-api-skeleton/pull/25))
- **Release Documentation:** `docs/how-to/testing.md` records the gitignored-local-file link trap, `docs/how-to/releasing.md` carries the link gate's in-flight compare exemptions as a release step, and `scripts/lint-links.sh` drops the resolved v3.0.0 pair so a stale exemption cannot hide the next release's dead links

### Fixed

- **Environment Docs Prose:** [`.env.example`](.env.example) carried an em dash in its `APP_DEBUG` comment while the rest of the file uses a plain hyphen - the comment now uses a hyphen too
- **Dead Link to a Gitignored Local File:** [docs/reference/rate-limiting.md](docs/reference/rate-limiting.md) linked `.env.testing.local`, which `.gitignore` excludes, so it resolved on a developer machine and answered `400` on a runner - the **Link Check** job failed on the v3.0.0 release commit while every other gate passed. The file is named in backticks now, [docs/how-to/testing.md](docs/how-to/testing.md) records the trap, and [docs/how-to/releasing.md](docs/how-to/releasing.md) carries the link gate's in-flight compare exemptions as a release step

## [3.0.0] - 2026-10-09

### Breaking Changes

- **Non-Expiring Tokens Are Refused:** `POST /api/tokens` answers `422 Tokens Must Expire` for an explicit `expires_at: null`, and `422 Token Expiry Exceeds The Maximum Lifetime` for a caller-chosen expiry beyond `API_TOKEN_MAX_EXPIRATION_DAYS` (default **366**). Both requests succeeded before this release - a `null` minted a token that never expired - so a client that relies on either now has to send an expiry inside the ceiling

### Added

- **Date-Range Filters on Every Index:** `filter[from]` and `filter[to]` bound `created_at` inclusively on all ten list endpoints, compared in UTC. A bare `Y-m-d` date expands to the whole day; a date-time resolves to the instant it names (offset-bearing values normalised to UTC before the comparison); an inverted, unparseable, or blank bound answers `422`. Shared plumbing: [`DateBoundaryParser`](app/Support/DateBoundaryParser.php) (shape detection, UTC resolution) and the [`AppliesDateRangeFilters`](app/Http/Requests/Concerns/AppliesDateRangeFilters.php) concern (rules with resolved-boundary comparison, Title Case messages, typed accessors). Unit tests cover the parser (bare and non-padded dates, colon-free date-times, offsets, unparseable input); every index carries from-only, to-only, both-bounds, whole-day, inversion, unparseable, and blank feature tests

- **Rate-Limit Contract Hardened:** every address-derived limiter key now runs the caller address through [`IpAddress`](app/Support/IpAddress.php) - IPv4 unchanged, IPv6 collapsed to its `/64` network so one subscriber cannot mint a bucket per address; login adds an address-independent per-account bucket keyed on the lowercased e-mail alone (`API_AUTH_LOGIN_ACCOUNT_RATE_LIMIT_PER_MINUTE`, default **10**), joined only when the request carries one so the remember-me restore does not fall into a shared empty bucket; and trusted proxies resolve through per-environment defaults (`TRUSTED_PROXIES_{ENVIRONMENT}`, e.g. `TRUSTED_PROXIES_PRODUCTION`) with `TRUSTED_PROXIES` still the override and a wildcard never accepted. [`ApiRateLimitSharedStoreTest`](tests/Feature/Http/ApiRateLimitSharedStoreTest.php) boots with `CACHE_STORE=database` and asserts the limiter's counter row lands in the `cache` table, which the `array` store the rest of the suite uses cannot prove

- **Credential Pen-Test Probes:** [scripts/pen-test-auth.sh](scripts/pen-test-auth.sh) now proves the token endpoint is enumeration-neutral - a wrong secret and an unknown client answer the same generic `Client Authentication Failed` with an RFC 6749 section 5.2 body rather than the house envelope - that a suspended or soft-deleted service user cannot exchange client credentials, and that a rotated secret is rejected

### Changed

- **Token Lifetime Ceiling:** every issued token now carries an expiry bounded by `API_TOKEN_MAX_EXPIRATION_DAYS` (default **366**). A configured lifetime at or above the ceiling is capped to it, and a configured `0` falls back to the ceiling rather than disabling expiry. [`CreatePersonalAccessTokenAction`](app/Actions/Tokens/CreatePersonalAccessTokenAction.php) resolves the expiry through [`TokenLifetime`](app/Support/TokenLifetime.php) and the refusal is mapped in [`ApiExceptionRenderer`](app/Support/ApiExceptionRenderer.php). Expired rows are pruned daily by the newly scheduled `sanctum:prune-expired` ([routes/console.php](routes/console.php)). The reference's fine-grained token narrowing and the consuming apps' fixed full-grant model are recorded, with the fixed-grant cost, in [README.md](README.md#tokens)
- **Documentation Aligned to the `write-readme` Standard:** every page was audited against the toolkit skill. [README.md](README.md) gains a persona router, a Getting Help ladder, and explicit anchors - the emoji headings had broken the `#quick-start` and `#api` slugs other documents link to - plus corrections to the limiter routes, the API client revocation behaviour, and the webhook event list. [docs/reference/rate-limiting.md](docs/reference/rate-limiting.md) is new, and [docs/how-to/testing.md](docs/how-to/testing.md), [docs/how-to/releasing.md](docs/how-to/releasing.md), [docs/reference/permissions.md](docs/reference/permissions.md), [docs/explanation/performance.md](docs/explanation/performance.md), and [docs/how-to/api-docs.md](docs/how-to/api-docs.md) were recounted against the code

### Fixed

- **Throttled Responses Now Carry the Advisory Headers:** `renderThrottle()` builds a fresh envelope, so the framework's `Retry-After` and `X-RateLimit-*` headers rode the exception it replaced and were dropped - a throttled client had no interval to wait and retried immediately, spending the next window as well. [`ApiExceptionRenderer`](app/Support/ApiExceptionRenderer.php) now copies them onto the envelope, and a feature test asserts `Retry-After` and `X-RateLimit-Limit`/`X-RateLimit-Remaining` on the `429`

## [2.1.0] - 2026-10-07

### Added

- **Multi-Value Comma-Separated List Filters:** list-capable filters on the User, Session, Auth Audit Log, and Webhook Delivery indexes accept several values on the same singular key - `filter[user_id]=1,2,3`, `filter[status]=active,suspended`, `filter[role]=Admin,Manager`, `filter[event]=...` - the form GitHub, Stripe, and Shopify document, rather than a pluralised sibling key (`filter[user_ids]`) or a nested operator object, both of which are rejected with `422`. Shared plumbing: [`CommaListParser`](app/Support/CommaListParser.php) (trim, dedupe, count cap), [`CommaListRule`](app/Support/CommaListRule.php) (per-part rule plus cap enforcement in one path), and the [`ParsesCommaListQueryParam`](app/Http/Requests/Concerns/ParsesCommaListQueryParam.php) concern (rules, literal dotted-key messages, allow-list hints, typed accessors). Every filter caps its list (3 to 50 depending on the filter's vocabulary), and a list past the cap answers `422` rather than being truncated, because a truncated list returns a partial answer that looks complete. There is deliberately no `max` on the raw string - the count cap is the only size bound, matching industry practice
- **Testing Guide Seed-State Section:** [docs/how-to/testing.md](docs/how-to/testing.md) documents what `migrate:fresh --seed` provides (4 Users, 1 API Client, 4 Roles, empty audit/session/webhook tables), that `filter[status]` is derived from `suspended_at`/`deleted_at` rather than a column, and why filter probes must assert their own fixture preconditions before reading a response
- **List Filter Pen-Test Probes:** section 51 of [scripts/pen-test-auth.sh](scripts/pen-test-auth.sh) probes the comma-separated filters on audit logs, users, and deliveries against a live Sail stack

### Changed

- **404 Message Split by Cause:** an unmatched URI (typo'd path) now answers `Route Not Found`, while a matched route whose record is missing (or that aborts with 404) keeps `Resource Not Found`, split on route nullability in [`ApiExceptionRenderer`](app/Support/ApiExceptionRenderer.php) rather than on the exception class, which is stable across framework exception-preparation ordering. `status_code` is unchanged - only the `message` copy moves for route misses - and the OpenAPI spec documents both cases with a new `RouteNotFoundError` example
- **README Sail Port and Copy Sweep:** remapping `APP_PORT` is documented (the host port merely forwards to nginx's container port 80, so commands run in the wrong place still fail), and resource names read in Title Case

### Fixed

- **Stale OpenAPI Ability Catalog Example:** the `InvalidAbilitiesError.allowed.abilities` example had drifted eleven permissions behind the live catalog (sessions, teams create/delete/update, `users.assign-role`, `users.restore`, webhooks); regenerated to all 35 entries from `PermissionAbilityCatalog`, so the documented ability list matches what a `422` actually returns

## [2.0.1] - 2026-10-04

### Changed

- **Runner Label Pinned to the OS Major:** every job in [`.github/workflows/ci.yml`](.github/workflows/ci.yml) moved off `ubuntu-latest` to `ubuntu-26.04`. GitHub moves `ubuntu-latest` from 24.04 to 26.04 in a rollout beginning 19 October 2026 ([actions/runner-images#14748](https://github.com/actions/runner-images/issues/14748)), which annotates all ten jobs on the run page and changes the image under the pipeline with no commit to review. Pinning the major takes the choice off the moving alias
- **Runner Label Centralised Behind a Variable:** jobs resolve `${{ vars.GH_RUNNER_NAME || 'ubuntu-26.04' }}`, so moving to the next OS major is a one-variable change in repository settings instead of a ten-line edit. Ten hardcoded labels risk leaving the repository split across two images, which lets the **All Quality Gates** summary green-light a pipeline that never ran as a set. The fallback keeps forks and fresh clones on a known-good label when the variable is absent, and both paths are proven green in CI
- **Runner Label Documentation:** a **Runner Label** section in [README.md](README.md#runner-label) records the variable, the `actionlint` declaration as a temporary shim, and why the label is not the reproducibility control

### Added

- **Link Gate In-Flight Compare Exemption:** the Keep a Changelog footer for an untagged release is exempted in [`scripts/lint-links.sh`](scripts/lint-links.sh), because GitHub compare URLs 404 until `vX.Y.Z` exists on the remote. The entry was left pointing at `v1.16.1...v2.0.0` when `v2.0.0` shipped, so it was dead config; both in-flight compares for `v2.0.1` are now covered
- **[`.github/actionlint.yaml`](.github/actionlint.yaml):** declares `ubuntu-26.04` under `self-hosted-runner.labels`. The pinned `actionlint` 1.7.12 only knows labels up to `ubuntu-24.04`, so without this the **Lint Workflows** job fails with `[runner-label] unknown`. Remove the declaration once actionlint ships the label

## [2.0.0] - 2026-10-04

### Breaking Changes

- **Global Logout URL:** `POST /api/logout` removed; global logout is
  **`POST /api/auth/logout`** (Bearer token required). Update clients, SPAs, and
  automation still calling the old path before upgrading

### Added

- **Auth Audit Outcome Column:** `outcome` column on `auth_audit_logs` (nullable
  string, after `event`) with the [`AuditOutcome`](app/Enums/AuditOutcome.php) enum
  (`succeeded`, `failed`, `refused`) - the Microsoft Entra `result` / `resultReason`
  model. The outcome is recorded at every dispatch site: `Succeeded` on successful
  lifecycle events; `Failed` on every `*Failed` event (bad credentials, two-factor
  mismatch, reset-link delivery failure); `Refused` on deliberate policy blocks
  (suspended password login, service-account password login, service-account password
  reset request or completion, and skipped service-account forgot-password delivery).
  Rows written before the column exist stay `null`
- **Auth Audit Outcome API:** `outcome` on
  [`AuthAuditLogResource`](app/Http/Resources/AuthAuditLogResource.php) and the
  audit-logs sparse fieldset and sort allow-lists in
  [`AuthAuditLogQueryConstraints`](app/Queries/AuthAuditLogs/AuthAuditLogQueryConstraints.php),
  with the OpenAPI `AuthAuditLog` schema, index/show examples, and field documentation
  updated
- **Password Reset Token Revocation:**
  [`RevokePasswordResetTokensAction`](app/Actions/Auth/RevokePasswordResetTokensAction.php)
  deletes outstanding password-reset broker rows when a User is suspended,
  soft-deleted, or receives a real role change (no-op role round-trips are ignored),
  so a pending reset link cannot outlive the account state
- **Current Web Session Query:**
  [`CurrentWebSessionQuery`](app/Queries/Sessions/CurrentWebSessionQuery.php) resolves
  the caller's non-revoked web session row for `DELETE /api/sessions/current`
- **Service Account Login Refusal:**
  [`ServiceAccountAuthenticationException`](app/Exceptions/Auth/ServiceAccountAuthenticationException.php)
  for password login attempts against machine identities (HTTP stays generic 422;
  audit records `refused`)
- **Client Ineligibility Reason Column:** `client_ineligibility_reason` column on
  `auth_audit_logs` (nullable string, after `outcome`) with
  [`ClientIneligibilityReason`](app/Enums/ClientIneligibilityReason.php)
  (`human_owned`, `suspended_owner`, `missing_owner`) when an OAuth client-credentials
  secret verifies but policy declines the grant;
  [`ClientCredentialRefusedException`](app/Exceptions/Auth/ClientCredentialRefusedException.php)
  and [`ClientTokenExchangeController`](app/Http/Controllers/Auth/ClientTokenExchangeController.php)
  persist the reason on `ClientTokenExchangeFailed` rows with outcome `refused`. The
  column is forensic storage only - not on
  [`AuthAuditLogResource`](app/Http/Resources/AuthAuditLogResource.php) or OpenAPI yet
- **CI Link Check Job:** `composer lint:links` CI job for Markdown relative links and
  heading anchors; [`scripts/lint-links.sh`](scripts/lint-links.sh)
- **Auth Audit Log Integrity Tests:**
  [`AuthAuditLogIntegrityTest`](tests/Feature/Security/AuthAuditLogIntegrityTest.php)
  adversarial coverage for audit-row cardinality, single listener registration, GeoIP
  enrichment isolation, and event-time semantics on the authentication evidence trail

### Changed

- **Logout Audit Presenting Token:** logout audit rows record the presenting personal
  access token id when the caller used a bearer credential
  ([`LogoutController`](app/Http/Controllers/Auth/LogoutController.php))
- **Suspended Password Login:** suspended password login answers **`403 Account
  Suspended`** once the password verifies (same signal as `active.account`
  mid-session) instead of generic `Invalid Credentials`; the attempt audits as
  `LoginFailed` with outcome `refused`, and a suspended MFA-enrolled account is
  refused before a two-factor challenge opens. OAuth client-credentials exchange still
  answers generic `Invalid Credentials` on the wire while auditing refusals
  (including a suspended owner) with outcome `refused` and a populated
  `client_ineligibility_reason` when the secret verified
- **Service Account Boundaries:** service accounts cannot password-login, request or
  complete a password reset, or exchange client credentials when the linked User is
  not flagged `is_service_account`; [`UserPolicy`](app/Policies/UserPolicy.php)
  refuses `GET/PATCH /me` for machine identities;
  [`AppServiceProvider`](app/Providers/AppServiceProvider.php) route binding for
  `{user}` excludes machine rows so `/api/users/{id}` answers **`404`** (not
  **`403`**) for a service-account id, matching the Users index exclusion
- **API Client Token Abilities:** API client create/update use
  [`normalizeApiClientTokenAbilities`](app/Services/Permissions/PermissionAbilityCatalog.php)
  (wildcard `['*']` refused); changing a client's ability set revokes its live
  service-user tokens so integrations must re-exchange under the new scope
- **Users Index Scope:** [`UserFilterQuery`](app/Queries/Users/UserFilterQuery.php)
  excludes service accounts from the Users index (managed via `/api/clients`)
- **Forgot Password Audit Outcomes:**
  [`ForgotPasswordController`](app/Http/Controllers/Auth/ForgotPasswordController.php)
  derives the `Password Reset Requested` audit outcome from the delivery path -
  `succeeded`, `failed`, or `refused` for service accounts
- **Login Password Byte Length:** [`LoginRequest`](app/Http/Requests/Auth/LoginRequest.php)
  applies [`PasswordByteLength`](app/Rules/PasswordByteLength.php) on verify (72-byte
  hasher boundary) without a creation-time max-length cap that would lock out existing
  passwords
- **Documentation:** README onboarding table, API group summary, known limitations, and
  doc cross-links; [`docs/reference/permissions.md`](docs/reference/permissions.md) suspended-login vs OAuth
  wording; OpenAPI login/logout paths and audit `outcome` documentation
- **Auth Verification Scripts:**
  [`scripts/verify-openapi-examples.sh`](scripts/verify-openapi-examples.sh) and
  [`scripts/pen-test-auth.sh`](scripts/pen-test-auth.sh) aligned with auth logout path,
  suspended-login behaviour, privilege-drift probes (roles, scoped PATs, machine tokens),
  and lifecycle edges (reset broker vs role change, client deactivation, ability reorder
  idempotence)
- **Shared Link Gate:** `scripts/lint-links.sh` is now the canonical copy shared across
  consuming repositories, with repository-specific paths and exemptions isolated in one
  `Configuration` block. Per-repository differences are no longer edits to the gate's
  logic, so a fix here reaches them on the next sync instead of leaving three divergent
  copies
- **Link Gate Entry Point:** Markdown link checking runs through `composer lint:links`
  only; the **Link Check** CI job invokes that composer script (with
  `markdown-link-check` as an npm devDependency), so the gate has one owner instead of
  ad hoc npm scripts that can drift
- **Composer CI Chain:** `composer ci` runs `@lint:links`, `@semgrep`, and
  `@verify:openapi` after static analysis so a local chain cannot green-light a push
  while skipping link, SAST, or OpenAPI-example gates (the Semgrep CI job and
  [`scripts/semgrep.sh`](scripts/semgrep.sh) pre-date this release; what changed is
  enforcement in the composer entry point)
- **Environment Example Contract:** [`.env.example`](.env.example) and
  [`.env.ci`](.env.ci) document Compose host-port overrides (`APP_PORT`, `VITE_PORT`,
  `FORWARD_DB_PORT`, `FORWARD_REDIS_PORT`), optional `MYSQL_ATTR_SSL_CA`, a Sanctum
  section (`SANCTUM_STATEFUL_DOMAINS`, `SANCTUM_TOKEN_PREFIX`), and drop unused
  `VITE_APP_NAME` (SPA runtime config lives at `/api/app-info`)

### Fixed

- **Role Round-Trip Leaves Stale Roles:** `PATCH /api/users/{user}` guarded
  `syncRoles` behind `hasRole`, so submitting a role the user already held skipped
  the assignment entirely. A user holding two roles kept the one the response
  denied, and multi-role users are reachable because `CreateUserAction` and
  `CreateApiClientAction` both use `assignRole`, which adds without removing. The
  revocation of an outstanding password-reset token stays scoped to a real change;
  only the assignment moved outside the guard, because revocation asks "did a
  privilege change?" while assignment asks "what is the role set now?"
  ([`UpdateUserAction`](app/Actions/Users/UpdateUserAction.php))
- **Link Gate Verdicts:** the gate now separates a dead link from an unreachable
  host. A `404` or `410` fails immediately; anything else is retried three times with
  backoff and then reported as unreachable rather than dead. Both verdicts exit
  non-zero, so nothing is waved through, but a rate-limited host no longer produces a
  "broken link" claim about a tree that has not changed
- **Link Gate Reporting:** a single dead link is now reported as one rather than two,
  and a broken-pipe warning no longer masks a checker crash as a pass
- **OAuth Token Exchange TTL:** the OAuth token-exchange response derives `expires_in`
  from the minted token's own `expires_at` ([`TokenTtl`](app/Support/TokenTtl.php))
  rather than recomputing the configured window, so the reported lifetime can never
  drift from what the caller holds
- **API Client Ability Deduplication:**
  [`UpdateApiClientAction`](app/Actions/ApiClients/UpdateApiClientAction.php) compares
  ability sets with deduplication before revoking service-user tokens, so duplicate
  strings in stored JSON cannot trigger a false revoke
- **Auth Audit GeoIP Fail-Open:** [`RecordAuthAuditLog`](app/Listeners/RecordAuthAuditLog.php)
  catches GeoIP lookup failures and persists the audit row without location enrichment,
  so an enrichment outage cannot discard authentication evidence

## [1.16.1] - 2026-09-29

### Changed

- **Framework Dependency Bumps:** Bump `laravel/framework` to 13.34.0, `larastan/larastan` to 3.12.2, `laravel/telescope` to 5.25.0,
  `laravel/sail` to 1.68.0, `laravel/pint` to 1.32.1, `phpunit/phpunit` to 13.3.6, and
  `giggsey/libphonenumber-for-php` to 9.0.40
- **CI Pin:** CI: pin `github/codeql-action/upload-sarif` to v4.38.1

## [1.16.0] - 2026-09-29

### Added

- **User Restore Endpoint:** `POST /api/users/{user}/restore` - [`RestoreUserController`](app/Http/Controllers/Users/RestoreUserController.php),
  [`RestoreUserAction`](app/Actions/Users/RestoreUserAction.php), and
  [`RestoreUserRequest`](app/Http/Requests/Users/RestoreUserRequest.php) restore a soft-deleted User;
  `users.restore` is seeded on the **Admin** role only (Managers retain `users.delete` but not restore)
- **User Index Filters:** User index filters `filter[status]=` (`active`, `suspended`, `deleted`) and `filter[role]=` (Spatie
  role name), wired through [`AppliesUserFilters`](app/Http/Requests/Concerns/Users/AppliesUserFilters.php)
  and [`UserFilterQuery`](app/Queries/Users/UserFilterQuery.php); `deleted` selects the trashed-only
  scope used to locate records eligible for restore
- **User Lifecycle Audit Events:** Auth audit events **User Deleted** and **User Restored** on [`DestroyUserController`](app/Http/Controllers/Users/DestroyUserController.php)
  and restore; privileged user lifecycle actions record `actor_user_id` on delete, suspend, and
  unsuspend; admin `POST /api/users/{user}/tokens` records the acting Admin when the target differs
- **User Restored Webhook:** Webhook event `user.restored` ([`WebhookEvent::UserRestored`](app/Enums/WebhookEvent.php))
- **Tokens API:** `POST /api/tokens` accepts optional `expires_at`: omitted keeps `API_TOKEN_EXPIRATION_DAYS`, an
  explicit future timestamp sets expiry, and explicit `null` opts the Token into never expiring
  (admin-issued tokens keep the configured default only)
- **App Info Endpoint:** `GET /api/app-info` exposes `data.auth.token_expiration_days` so clients can mirror the configured
  default lifetime (`0` means never expire by default)
- **Authenticated User Resource:** [`AuthenticatedUserResource`](app/Http/Resources/AuthenticatedUserResource.php) includes `roles` and
  `permissions` on auth success payloads (login, registration, remember-me, and two-factor verify)
  so the SPA can hide controls the server would still deny
- **Auth Rate Limit Key Safety Tests:** [`AuthRateLimitKeySafetyTest`](tests/Feature/Http/AuthRateLimitKeySafetyTest.php) - malformed
  credential shapes on auth endpoints answer validation instead of tripping the throttle key builder
- **Test Coverage Attributes:** [`EnvExampleParityTest`](tests/Unit/Config/EnvExampleParityTest.php),
  [`SessionRotationTest`](tests/Feature/Support/SessionRotationTest.php), and
  [`ApiCorsTest`](tests/Feature/Http/ApiCorsTest.php) declare `#[CoversNothing]` so the suite adheres
  to the PHPUnit test coverage convention without coupling to arbitrary classes

### Changed

- **Finalise Authenticated Session Action:** [`FinaliseAuthenticatedSessionAction`](app/Actions/Auth/FinaliseAuthenticatedSessionAction.php) logs
  the User into the web guard whenever the session is regenerated (stateful SPA sign-in), not only
  when `remember` is true; `remember` controls the remember-me cookie only
- **Token Index Default Sort:** default sort is `-created_at` (newest first) via
  [`TokenQueryConstraints`](app/Queries/Tokens/TokenQueryConstraints.php)
- **Sanctum:** [`config/sanctum.php`](config/sanctum.php) sets global `expiration` to `null` so Sanctum no longer
  caps or overrides the per-token `expires_at` written at issuance (unchanged
  [`CreatePersonalAccessTokenAction`](app/Actions/Tokens/CreatePersonalAccessTokenAction.php) behaviour,
  now authoritative end-to-end)
- **Scoped PAT Escalation Guard:** moves from [`StoreTokenRequest`](app/Http/Requests/Tokens/StoreTokenRequest.php)
  into [`PersonalAccessTokenPolicy::create`](app/Policies/PersonalAccessTokenPolicy.php) and
  `createForUser`, including admin issuance for another User
- **User Policy:** [`UserPolicy`](app/Policies/UserPolicy.php) - `restore` ability with team and service-account
  rules; suspend, unsuspend, and delete refuse service accounts; team-less viewers may view, update,
  or delete only their own row when they lack `users.list-all`
- **Forgot Password Controller:** [`ForgotPasswordController`](app/Http/Controllers/Auth/ForgotPasswordController.php) catches mail
  delivery failures, reports them, and still returns the generic success envelope so outages cannot
  reveal which addresses have accounts
- **Record Auth Audit Data Serialisation:** [`RecordAuthAuditData::withLocation`](app/DataTransferObjects/Auth/RecordAuthAuditData.php) reads
  `actorUserId` with `?? null` so jobs serialised before that property existed restore safely
- **Index Controller Docblocks:** controllers and FormRequest traits import `Builder` for `@var` phpdoc; rename empty trait
  pipe sections (**Abstract** to **Public** / **Protected**); reorder FormRequest regions to match
  project convention without behaviour changes
- **Documentation Sync:** OpenAPI, [README](README.md), and [permissions.md](docs/reference/permissions.md) document restore, user index
  filters, token expiry semantics, default token sort, app-info `auth.token_expiration_days`, auth
  payload `roles` / `permissions`, webhook `user.restored`, and the full auth-audit `filter[event]` allow-list
- **Test Section Dividers:** standardised all controller test group comment blocks across 27 test
  files to British English (**Authorisation Tests** instead of American **Authorization Tests**)

### Fixed

- **Auth Rate-Limit Key Safety:** composite rate-limit keys no longer call `$request->string()` on credentials before validation;
  non-string `email` / `client_id` values degrade to the per-IP bucket instead of returning **500**
  from throttle middleware ([`AppServiceProvider::authCompositeKey`](app/Providers/AppServiceProvider.php))
- **Team-Less User Policy Scope:** Users without a team no longer implicitly pass `view`, `update`, or `delete` checks against every other
  team-less account when the viewer lacks `users.list-all`

## [1.15.4] - 2026-09-22

### Added

- **Show API Docs Request:** [`ShowApiDocsRequest`](app/Http/Requests/Api/ShowApiDocsRequest.php) and
  [`ShowOpenApiSpecRequest`](app/Http/Requests/Api/ShowOpenApiSpecRequest.php) - empty
  FormRequests for `GET /api/docs` and the served OpenAPI YAML so those controllers follow
  the FormRequest convention

### Changed

- **ShowApiDocsController:** `ShowApiDocsController` and `ShowOpenApiSpecController` type-hint the new request classes
- **Public FormRequest Sections:** Unauthenticated public FormRequests (`ShowHealth`, `ShowAppInfo`, CSP reports, security.txt,
  system status, e-mail verification) use the **Authorisation** pipe section instead of
  **Public**
- **Enum Divider Cleanup:** `MfaMethod` and `SystemHealthStatus` drop redundant **Public** dividers before `label()`
- **Test Setup Region Names:** rename **Setup** regions to **Setup / Teardown** where `tearDown()` is present
  (`UnitTestCase` and matching feature/unit tests)
- **API Clients Seeder:** [`ApiClientsSeeder`](database/seeders/ApiClientsSeeder.php) documents production no-op behaviour;
  `VerifyEmailController` documents the injected verification action

## [1.15.3] - 2026-09-16

### Changed

- **Larastan Level 10:** Raise Larastan/PHPStan to **level 10**; narrow the raw aggregate rows and the query-builder WHERE clauses in tests so the strictest level stays green

## [1.15.2] - 2026-09-16

### Changed

- **Development Dependency Bumps:** Bump development dependencies: `laravel/pint` to 1.31.0, `larastan/larastan` to 3.11.0, and `laravel/pao` to 1.1.5

## [1.15.1] - 2026-09-16

### Fixed

- **Query Constraints Docblocks:** Malformed and duplicated docblocks in the `app/Queries/*/*QueryConstraints.php` allow-list constants

## [1.15.0] - 2026-09-16

### Added

- **PasswordByteLength:** `PasswordByteLength` validation rule rejects passwords longer than bcrypt's 72-byte limit on registration, password reset, user creation, and password change
- **Actor User Id:** `actor_user_id` on `auth_audit_logs` records the authenticated actor behind a privileged action (admin force-logout, session revocation), so the actor is answerable from the table alone
- **AuthTimingHash:** `AuthTimingHash` resolves the login timing-normalisation hash lazily and memoises it, so an unset value is no longer hashed at boot
- **PresentingToken:** `PresentingToken` distinguishes a persisted Personal Access Token from a cookie-session credential
- **RequestId::current():** `RequestId::current()` memoises the correlation ID per request so the response header, logs, and audit rows all join on one value

### Changed

- **Force-Logout Audit Ordering:** revokes credentials before recording the audit row and attributes the acting admin
- **Soft-Delete Credential Revocation:** revokes tokens and web sessions inside the deletion transaction
- **Store Token Audit Resilience:** audit dispatch is wrapped so a queued-listener failure cannot abort the one-time token response
- **AuthenticateUserAction:** `AuthenticateUserAction` and `AuthenticateClientCredentialsAction` read the timing hash through `AuthTimingHash`
- **Scripts/pen-test-auth.sh:** `scripts/pen-test-auth.sh`, `scripts/semgrep.sh`, and `scripts/verify-openapi-examples.sh` follow the bash scripting standards; Semgrep scans the Laravel ruleset plus the shared custom rules

### Fixed

- **Session Versioning With Bearer Header:** Session versioning is enforced on a cookie session that also presents an `Authorization` header; a superseded session could previously skip the stamp check
- **Session Cookie Defaults:** Session cookies default to `Secure` and `SESSION_DOMAIN` to null
- **Fail-Closed Session Rotation:** Fail-closed session rotation skips a keyless `withDefault()` owner instead of issuing an unscoped `UPDATE` across every User row
- **Scoped Token Escalation Guard:** A scoped Personal Access Token can no longer mint a broader token through `POST /tokens`
- **Force-Logout ID Validation:** `ids` are validated as strict integers and rejected with a per-index message

## [1.14.3] - 2026-09-14

### Changed

- **Eloquent Model Casts:** Eloquent models: standardise `Casts` pipe sections, drop redundant `created_at` / `updated_at`
  casts (Laravel already treats timestamps as datetimes), and remove the empty `Team::casts()`
  method
- **BelongsTo WithDefault Placeholders:** BelongsTo relations on `ApiClient`, `User`, `WebSession`, `WebhookEndpoint`, and
  `WebhookDelivery` use `withDefault()` so missing parents resolve to placeholders instead of
  null
- **FormRequest Authorisation Spelling:** FormRequest section headers use **Authorisation** (British spelling) across the API request
  layer; `ApiFormRequest` gains a **Validation Response** region
- **Enum Cases Regions:** Domain enums: add **Cases** pipe sections (`AuthAuditEvent`, `MfaMethod`, `RoleName`,
  `WebhookEvent`, and related enums)
- **Credential Mutation Transactions:** `RevokeApiClientAction` and `LogoutUserAction` wrap token and credential mutations in
  database transactions
- **Pen-Test Script Standards:** `scripts/pen-test-auth.sh` aligns with bash scripting standards (`set -euo pipefail`,
  repo-root resolution, Setup/Helpers/Work/Summary dividers, ShellCheck-clean); fixes the
  section 35 headline that executed `session_version` via backticks

### Fixed

- **Orphan Client Credentials Guard:** `AuthenticateClientCredentialsAction` rejects client-credentials exchange when the linked
  service User is missing (including soft-deleted accounts behind `withDefault()` placeholders)
  with the generic invalid-credentials response instead of attempting token issuance

### Added

- **Client Credentials Unit Coverage:** Unit coverage for missing, soft-deleted, and suspended service Users in
  `AuthenticateClientCredentialsActionTest`; pen-test section 26 probes soft-deleted
  service accounts on `POST /api/oauth/token`

## [1.14.2] - 2026-09-11

### Changed

- **Telescope Bump:** Bump `laravel/telescope` from 5.22.1 to 5.23.0 (dev dependency) ([#10](https://github.com/Aontaigh/laravel-api-skeleton/pull/10))
- **Releasing.md:** [`docs/how-to/releasing.md`](docs/how-to/releasing.md) - document GitHub release note format (emoji section
  headings, unwrapped bullets, **Full Changelog** footer)

## [1.14.1] - 2026-09-11

### Changed

- **Renovate.json:** [`.github/renovate.json`](.github/renovate.json) - `minimumReleaseAge` at root scope
  (Semgrep-compliant without per-rule exceptions)
- **CI Workflow:** CI workflow-lint job validates Renovate config with `renovate-config-validator`

## [1.14.0] - 2026-09-11

### Added

- **Zizmor CI Job:** Zizmor supply-chain audit for GitHub Actions: CI job audits workflows against
  [`.github/zizmor.yml`](.github/zizmor.yml), which accepts ref-pins for first-party
  `actions/*` and requires full-commit SHA pins (tag kept as a trailing comment
  for Dependabot) for everything else - run locally with
  `zizmor --config .github/zizmor.yml .github/workflows/`
- **Workflow Lint CI Job:** Workflow lint CI job (`actionlint`) for `.github/workflows/`
- **Renovate.json:** [`.github/renovate.json`](.github/renovate.json) - scopes Renovate to Docker image
  pins in workflows (Dependabot continues to own `uses:` actions and Composer)

### Changed

- **CI Action Hash Pins:** All third-party `uses:` references in CI are hash-pinned (`shivammathur/setup-php`,
  `ramsey/composer-install`, `github/codeql-action`, `zizmorcore/zizmor-action`);
  every `actions/checkout` sets `persist-credentials: false`
- **CI Workflow:** CI workflow section headers use Title Case; Semgrep and Zizmor job comments clarify
  merge-gate behaviour

### Removed

- **Security Audit Doc Removal:** `docs/security-audit.md` - historical audit record removed; ongoing regression
  coverage lives in the pen-test suite and quality gates

## [1.13.0] - 2026-09-10

### Added

- **Outbound Webhooks:** Outbound webhooks: Admin-only `GET|POST /api/webhook-endpoints`, show, `PATCH`, `DELETE`,
  per-endpoint delivery history (`GET .../deliveries` with `filter[event]` / `filter[status]`),
  synthetic test pings (`POST .../test`, `202`), and one-time secret rotation (`POST .../rotate-secret`).
  Domain writes fan out through a queued listener into pending delivery rows, each sent by
  `DeliverWebhookJob` with exponential backoff (8 attempts, 1-hour cap), Svix-style HMAC signatures
  (`Webhook-Id`, `Webhook-Timestamp`, `Webhook-Signature: v1,…`), per-endpoint auto-disable after
  10 consecutive failures, and SSRF-screened target URLs (HTTPS-only, no private ranges, DNS-checked).
  Secrets are returned once and stored encrypted; receiving is at-least-once (`Webhook-Id` is the
  idempotency key). Subscribed events: `user.created`, `user.deleted`, `user.suspended`,
  `user.unsuspended`, `team.created`, `team.updated`, `team.deleted`. Covered by new unit,
  feature, job, and listener tests, pen-test section 47, and live OpenAPI example
  verification for every new endpoint
- **Client Secret Rotation:** `POST /api/clients/{client}/rotate-secret` - Admin-only client secret rotation
  (`api-clients.update`); the new plaintext secret is returned once, the old secret is rejected
  on the next `POST /api/oauth/token`, and live bearer tokens stay valid until natural expiry
  (deactivate the client to kill them immediately). The active flag is left alone so rotation
  never silently resumes a deactivated client. Audited as `Client Secret Rotated`, covered by
  pen-test section 48 and a live OpenAPI example verification
- **Webhook Permissions:** Four new permissions in the seeder and Admin role (`webhooks.list`, `webhooks.create`,
  `webhooks.update`, `webhooks.delete`), wired into the new `WebhookEndpointPolicy` and
  documented in the permissions matrix
- **Webhook Delivery Configuration:** Webhook delivery knobs are env-configurable: retry budget
  (`API_WEBHOOK_DELIVERY_MAX_ATTEMPTS`, default 8), per-attempt HTTP timeout
  (`API_WEBHOOK_DELIVERY_TIMEOUT_SECONDS`, default 10), auto-disable streak
  (`API_WEBHOOK_AUTO_DISABLE_AFTER_FAILURES`, default 10), and the outbound-write throttle -
  all documented in the new Webhooks sections of `.env.example` / `.env.ci` and the
  `config/api.php` delivery block, with the `WebhookDnsResolver` contract bound to the system
  resolver in `AppServiceProvider` for swap-in tests
- **OpenAPI Verify Client Reset:** `verify:openapi` now resets `last_used_at` on client 1 before replaying examples, so the
  `ClientShowSuccess` shape no longer depends on which gates ran before it
- **Webhook Delivery Hardening:** Webhook hardening from adversarial review: deliveries never follow redirects (a hostile
  receiver answering `302` to a private address would have turned the signed delivery into an
  internal-network probe); `failure_streak` uses an atomic increment so parallel delivery jobs
  cannot lose each other's failures; outbound-emitting routes (create, test ping, rotate secret)
  carry a dedicated per-Admin `api-webhooks` throttle (`API_WEBHOOK_RATE_LIMIT_PER_MINUTE`,
  default 10); endpoint create, update, delete, and secret rotation are audited
  (`Webhook Endpoint Created/Updated/Deleted`, `Webhook Secret Rotated`)

### Changed

- **User Update Authorisation Status:** Team reassignment and role-change denials now answer `403 Forbidden` instead of `422`: a caller
  without `users.reassign-team` or `users.assign-role` attempting the field is refused at the
  authorisation gate (`UpdateUserRequest::authorize()` delegating to the `reassignTeam` /
  `assignRole` Policy abilities) rather than as a field-level validation error - permission
  problems now carry the status clients' retry logic expects. Self-role changes and role changes
  on service accounts answer `403` on the same grounds.
- **Lazy Loading Prevention:** Lazy loading now fails loudly outside production (`Model::preventLazyLoading()` in
  `AppServiceProvider::boot()`): a missing eager load surfaces as an exception in local
  development and the test suite instead of a slow N+1 query discovered in production. All
  endpoints and Resources were audited against the gate - no uncaught lazy loads remain.
- **Request Concern Compile-Time Hosts:** Request-concern traits that read FormRequest input now declare their host dependencies as
  abstract methods (composed through `ReadsRequestInput`), so pulling a concern into a class
  that cannot satisfy it fails at compile time instead of on the first request
  (`ResolvesTwoFactorPending`, `NormalisesAuthEmail`, `NormalisesE164PhoneAttributes`,
  `SanitisesPlainTextAttributes`).
- **Query Constraints Docblocks:** Every `*QueryConstraints` allow-list constant and every bounded class constant now carries a
  docblock in the conventions shape - what the list or bound gates, and what breaks or is
  rejected when it changes - so allow-lists read as documented API surface rather than bare
  literals (`@var`-only docblocks removed).
- **Test Class Region Order:** classes restructured to the single-`Setup` region order (`Traits` → `Setup` → `Tests`):
  shared helpers moved out of stray regions into the one `Setup` block, `Traits` declared
  first, and duplicated divider blocks removed (`SecurityHeaders`, four session/auth/System
  Health test classes, `InvalidateStoredSessionActionTest`, `TouchWebSessionActivityTest`).
- **Docblock Compliance Sweep:** full `@return` docblocks on every production method, test hook, helper, migration, and seeder; redundant `@var` tags on
  constructor-typed assignments removed; inline `TestResponse` generics replaced with imported
  short names; `TelescopeServiceProvider` finalised with section dividers; contracts
  (`GeoIpLocator`, `SystemHealthCheck`) gained `Public` regions; bash scripts standardised on
  `#!/bin/bash` with `set -euo pipefail` everywhere.
- **Documentation Sync:** README gains the Webhooks resource, subscribed-events list, controller
  layout, and completed rate-limit row; the Authentication endpoint table's comments are
  re-aligned to one column and its rate-limit / demo-client / two-factor flow notes are
  grouped under Title Case subheadings instead of one paragraph; `docs/reference/permissions.md` adds `WebhookEndpointPolicy` to
  the policy list; `docs/security-audit.md` refreshed to the current suite state (1120 tests,
  93.07% coverage, pen-test sections 47-48); `docs/how-to/testing.md` / `docs/how-to/releasing.md` broken
  relative links repaired; `docs/how-to/api-docs.md` org URL and verify-command alignment.

### Fixed

- **SecurityHeaders Divider Cleanup:** adjacent `| Public` divider blocks in `SecurityHeaders` middleware removed.

## [1.12.0] - 2026-09-08

### Added

- **Request Correlation IDs: Every Response Carries `X-Request-ID`:** Request correlation IDs: every response carries `X-Request-ID` (caller-supplied value honoured
  when well-formed, W3C `traceparent` trace ID as fallback, fresh UUID otherwise - never
  authentication); the ID rides the log context and is persisted on `auth_audit_logs.request_id`
  so one value joins responses, logs, and audit rows

### Fixed

- **Service Account Email Verification:** Service accounts blocked by e-mail verification: the `email.verified` gate turned away every
  machine-to-machine bearer token with `E-Mail Not Verified`, silently disabling the OAuth
  client-credentials flow. Service accounts authenticate via client credentials and have no mailbox
  to verify, so they now pass the gate; only interactive Users are held until confirmed

## [1.11.0] - 2026-09-08

### Added

- **App Info Endpoint:** `GET /api/app-info` - public deploy-verification metadata (application, runtime, driver names, never
  secrets) sharing the status page throttle, with an OpenAPI schema and example
- **Focused Mutation Audit: the Log Now Records:** Focused mutation audit: the log now records password changes, role changes, suspensions,
  session revokes, token issuance and revocation, and API client lifecycle - credential, session,
  and access-control events only. Plain resource administration (user create/rename/delete, team
  CRUD) stays out by design so incident response is never buried under admin noise. Covered by a
  cross-cutting `AuthAuditCoverageTest` plus pen-test section 46 and OpenAPI verify checks
- **Split Auth Rate Limits: Login and Registration:** Split auth rate limits: login and registration keep the shared email+IP rate but carry separate
  per-IP ceilings (`API_AUTH_LOGIN_IP_CEILING_PER_MINUTE`, default 20, and
  `API_AUTH_REGISTER_IP_CEILING_PER_MINUTE`, default 10); new User ID + IP buckets for password
  change (`auth-password-change`) and session revokes (`auth-sessions-revoke`); two-factor status
  polling gains a per-IP ceiling; the email-verify ceiling tightens to 15
- **Centralised Input Bounds: `EmailMaxLength` and `PasswordResetTokenMaxLength` Helpers:** Centralised input bounds: `EmailMaxLength` and `PasswordResetTokenMaxLength` helpers beside the
  existing `PasswordMaxLength` (config-driven `max` rules with Title Case copy on login, register,
  recovery, and admin creation; reset tokens bound to the broker's 64 characters); `Password::defaults()`
  now caps length so overlong input never reaches Argon2id, and the breach verifier runs with a
  3-second timeout so a slow HIBP endpoint cannot stall workers

### Changed

- **Phone E164 Normalisation:** `phone` fields now compact display forms to canonical E.164 in `prepareForValidation()` before the
  strict `E164PhoneNumber` rule runs (previously rejected outright); `composer.lock` now materialises
  the `giggsey/libphonenumber-for-php` dependency
- **CSP Reporting Headers:** CSP reporting hardened: `report-to` directive and `Reporting-Endpoints` / legacy `Report-To`
  headers so modern and older Chromium both report (no nonce minted: no served page runs inline scripts)
- **Breach Lookup Test Fakes:** Test hermetics: breach assertions fake HIBP via a shared `FakesBreachLookup` concern instead of
  touching the live endpoint
- **Documentation Accuracy Pass:** Documentation accuracy pass: new Web Sessions and Security Telemetry API sections, corrected
  `/health` throttling, role matrix, audit coverage, and suite counts across README, permissions,
  testing, and security-audit docs
- **Release Note Correction:** Corrected the v1.10.0 note: self and service-account role changes answer `422` (prohibited
  field), not `403`; behaviour never changed

## [1.10.0] - 2026-09-08

### Added

- **E-Mail Verification Flow:** **E-Mail verification flow** (ported and improved from the internal reference build): registration
  queues a temporary signed verification link (`AUTH_VERIFICATION_EXPIRE`, default 60 minutes) via a
  config-driven SPA destination (`API_EMAIL_VERIFICATION_URL`); `GET /api/auth/email/verify/{id}/{hash}`
  validates the signature and expiry, binds the link to its mailbox with a constant-time hash compare,
  and redirects the browser to the SPA result page with `verified=1|0`; `POST /api/auth/email/resend`
  re-sends for the authenticated account only (no enumeration or spam surface) and is rate limited on
  a User ID + IP composite key. Business routes answer **403** to unverified accounts while logout,
  `GET /me`, resending, and ending the current session stay reachable. New audit events:
  `Email Verification Sent`, `Email Verified`, `Email Verification Failed` (recorded on tampered or
  foreign-mailbox link attempts with the attempted address).
- **Teams API:** `POST /api/teams`, `PATCH /api/teams/{team}`, and `DELETE /api/teams/{team}` - Admin-only Team
  management (`teams.create`, `teams.update`, `teams.delete`); deletion is refused with `422` while the
  Team still has assigned Users so members are never silently un-scoped to `team_id` null
- **Role:** `role` on `PATCH /api/users/{user}` - Admin-only role assignment (`users.assign-role`, `Admin` /
  Manager / `User`) following the `team_id` field-gating pattern; self role changes and service-account
  role changes answer `403`, demoting the last Admin answers `422`
- **Web Sessions API:** `GET /api/sessions/{web_session}` and `DELETE /api/sessions/others` - single-session show with the
  standard `fields` / `include` contract (out-of-scope rows answer `404` via the scoped binding) and
  "sign out other devices" (`sessions.revoke-own`, bearer tokens untouched, current browser stays signed in)
- **CSP Reports Endpoint:** `POST /api/csp-reports` - public browser CSP violation receiver (legacy `report-uri` and modern
  Reporting API shapes, always `204`, `413` past 16 KiB, dedicated `csp-reports` log channel and per-IP
  throttle); both CSP policies now carry `report-uri` pointing at it
- **/.well-known/security.txt:** `/.well-known/security.txt` (RFC 9116) served by route with a `security_txt` config path, plus a root
  `SECURITY.md` disclosure policy; the suite fails the build when `Expires` goes stale
- **App Info Endpoint:** `GET /api/app-info` - public deploy-verification metadata (application, runtime, driver names, never
  secrets) sharing the status page throttle, with an OpenAPI schema and example
- **Focused Mutation Audit: the Log Now Records:** Focused mutation audit: the log now records password changes, role changes, suspensions,
  session revokes, token issuance and revocation, and API client lifecycle - credential, session,
  and access-control events only. Plain resource administration (user create/rename/delete, team
  CRUD) stays out by design so incident response is never buried under admin noise
- **Optional E.164 `phone` on Users (`POST` / `PATCH /api/users`):** Optional E.164 `phone` on users (`POST` / `PATCH /api/users`, canonical form enforced by the new
  `E164PhoneNumber` rule backed by libphonenumber, exposed through `fields[users]`); the `E164Phone`
  support helper also ships `normalize()` for a future SMS two-factor channel
- **Split Auth Rate Limits: Login and Registration:** Split auth rate limits: login and registration keep the shared email+IP rate but carry separate
  per-IP ceilings (`API_AUTH_LOGIN_IP_CEILING_PER_MINUTE`, default 20, and
  `API_AUTH_REGISTER_IP_CEILING_PER_MINUTE`, default 10); new User ID + IP buckets for password
  change (`auth-password-change`) and session revokes (`auth-sessions-revoke`); two-factor status
  polling gains a per-IP ceiling; the email-verify ceiling tightens to 15
- **Centralised Input Bounds: `EmailMaxLength` and `PasswordResetTokenMaxLength` Helpers:** Centralised input bounds: `EmailMaxLength` and `PasswordResetTokenMaxLength` helpers beside the
  existing `PasswordMaxLength` (config-driven `max` rules with Title Case copy on login, register,
  recovery, and admin creation; reset tokens bound to the broker's 64 characters); `Password::defaults()`
  now caps length so overlong input never reaches Argon2id, and the breach verifier runs with a
  3-second timeout so a slow HIBP endpoint cannot stall workers
- **EnvExampleParityTest:** `EnvExampleParityTest` - asserts application config keys are documented in `.env.example` and that
  `.env.ci` mirrors the same section banners and key contract

### Changed

- **Environment File Structure:** `.env.example` and `.env.ci` restructured to the `create-env-file` skill: purpose headers, canonical
  section order (GeoIP and product features before Frontend; security edge last), `(required)` /
  `(optional)` markers, unset-fallback comments on every commented key, and a full-mirror CI contract
- **Local Environment Gitignore:** `.gitignore` - `.env.local` and `.env.*.local` patterns so personal overlay files cannot be committed

## [1.9.0] - 2026-09-06

### Added

- **System Status Endpoint:** `GET /api/status` - public System Status page: current state and daily uptime history per monitored component (`database`, `cache`, `queue`), with worst-reading `overall_status` rollup and a `days` window query param (1-90, default 90); rate limited per IP via a dedicated `api-status` limiter (`API_STATUS_RATE_LIMIT_PER_MINUTE`, default 30)
- **System Health Checks:** `system_health_checks` table, `SystemHealthCheck` model and factory, and the `health:record` console command (scheduled every five minutes except in `local` and `testing`, `withoutOverlapping()`) - runs every tagged check and persists one row per component per run with a shared `checked_at` instant
- **System Health Subsystem: `SystemHealthCheck` Contract and `SystemHealthStatus` Enum:** System Health subsystem: `SystemHealthCheck` contract, `SystemHealthStatus` enum, `SystemHealthCheckResult` DTO, `SystemHealthCheckRegistry` (container-tagged checks), `SystemHealthServiceProvider`, `DatabaseHealthCheck` (`select 1` with a 500 ms degraded threshold), `CacheHealthCheck` (throwaway-key round trip), `QueueHealthCheck` (sync reports Up; otherwise resolves the connection without dispatching a job), `SystemHealthHistoryQuery` (all aggregation in SQL), `ShowSystemStatusRequest`, and `SystemStatusController` - plus unit and feature tests and the `/status` OpenAPI path, schemas, and example
- **Password Recovery Endpoints:** `POST /api/auth/forgot-password` and `POST /api/auth/reset-password` - broker-based account recovery with enumeration-neutral responses and a shared `api-auth-password` rate limiter (composite email+IP plus per-IP ceiling)
- **ResetUserPasswordAction:** `ResetUserPasswordAction` - full credential rotation on reset: Personal Access Tokens revoked, web sessions stamped revoked with post-commit payload destruction, remember token rotated, `session_version` bumped
- **ResetPasswordNotification:** `ResetPasswordNotification` (queued, config-driven SPA destination via `API_PASSWORD_RESET_URL`) and `PasswordChangedNotification` (queued security alert with parsed request details), plus the `PasswordChangeSource` enum
- **Password Reset Requested:** `Password Reset Requested` and `Password Reset` audit events, a `sendPasswordResetNotification()` override on the User model, and new forgot/reset feature and notification unit tests
- **Self-service Password Hardening (`PATCH /api/me/password`):** Self-service password hardening (`PATCH /api/me/password`): new password now enforces the shared `Password::defaults()` policy with `PasswordMaxLength` and the new `api.password_max_length` config, rejects a password identical to the current one, and dispatches the `PasswordChangedNotification` security alert (`PasswordChangeSource::SelfService`) after a successful change
- **Pluggable User-agent Parser (`config/useragent.php`, `basic` and `null` Drivers):** Pluggable user-agent parser (`config/useragent.php`, `basic` and `null` drivers) - web sessions registered without an explicit `device_name` now derive one from the parsed user agent
- **Fail-closed Session Revocation: `InvalidateStoredSessionAction`:** Fail-closed session revocation: `InvalidateStoredSessionAction` returns the store's destroy result, logs a truncated SHA-256 fingerprint instead of the raw session ID, and `failClosed()` bumps `session_version` so a store failure still recalls every cookie; adopted by the password-change, logout, surgical-revoke, and password-reset flows
- **Session Activity Tracking: `TouchWebSessionActivityAction`:** Session activity tracking: `TouchWebSessionActivityAction` and the `session.touch` middleware refresh `last_activity_at` on cookie sessions at most every five minutes; `session.version` exposes a shared `SESSION_KEY` constant
- **Password Recovery Endpoints:** `POST /api/auth/forgot-password` and reset flow added to `scripts/pen-test-auth.sh` (enumeration, rate limit, token binding, replay, credential rotation, audit) plus a session-activity probe, `docs/how-to/testing.md`, and the testing-doc link in `README.md`
- **Config/hashing.php:** `config/hashing.php` - Argon2id as the default password hash driver with env-driven work factors and `HASH_REHASH_ON_LOGIN`
- **Rehash-on-login in Authenticateuseraction:** Rehash-on-login in `AuthenticateUserAction` - transparently upgrades stale Argon2id hashes after work-factor bumps
- **RehashOnLoginTest:** `RehashOnLoginTest` - covers stale-hash upgrade, suspended-user guard (no rehash), and unchanged current hashes
- **GeoIP Subsystem: the `GeoIpLocator` Contract, the `GeoIpLocation` DTO, and the `GeoIpDatabase` Singleton:** GeoIP subsystem: the `GeoIpLocator` contract, the `GeoIpLocation` DTO, the `GeoIpDatabase` singleton (bind in `AppServiceProvider::register()`), and the fail-open `MaxMindGeoIpLocator` (private/reserved-range skip outside `local`, `geoip.local_fallback_ip` lookup in `local`, city capped at 255 characters, uppercased ISO 3166-1 alpha-2 country)
- **Geoip:update:** `geoip:update` command - downloads GeoLite2-City with a 120 second timeout, validates the extracted MMDB by opening it with a `GeoIp2\Database\Reader` before touching the destination, and swaps it in with an atomic `rename()` on the destination filesystem; temp-dir cleanup and credential guards kept, no Octane runtime hint (this starter runs PHP-FPM/Sail)
- **Weekly `geoip:update` Schedule (`routes/console.php`):** Weekly `geoip:update` schedule in `routes/console.php` - Sundays 03:15 UTC for `staging` and `production` only, `withoutOverlapping()`, skipped entirely when MaxMind credentials are not configured
- **Location City:** `location_city` and `location_country` columns on `web_sessions` and `auth_audit_logs` - written once per session registration (never on the activity heartbeat) and by the queued auth audit listener from the event IP, exposed on `WebSessionResource` behind the same `sessions.list-all` telemetry gate as `ip_address`/`user_agent` and as plain fields on `AuthAuditLogResource`, with sparse fieldset allow-lists, OpenAPI schemas, examples, and a `GeoIP` section in `.env.example`
- **Full Data Retention Policy: No Scheduled Pruning:** Full data retention policy: no scheduled pruning; every table (including `system_health_checks` and `auth_audit_logs`) retains its rows indefinitely by deliberate compliance decision, documented in `routes/console.php`
- **Health Probe:** `GET /health` request class (`ShowHealthRequest`) so the probe controller follows the every-controller-takes-a-FormRequest convention


### Fixed

- **Scalar Docs Embed Fix:** `/api/docs` rendered permanent loading skeletons with an empty sidebar: the unpinned `Scalar.createApiReference()` CDN embed never hydrated its Introduction section. Replaced with the attribute-based embed pinned to `@scalar/api-reference@1.64.1`, and the docs CSP now allows Scalar's font origin (`fonts.scalar.com`)

- **Duplicate Event Listener Registration:** Queued event listeners registered twice: event discovery (`app/Listeners`) and the manual `Event::listen()` calls in [AppServiceProvider](app/Providers/AppServiceProvider.php) both registered `RecordAuthAuditLog` and `SendTwoFactorCodeNotification`, so every audit row was written twice and every two-factor e-mail was queued twice. Manual registrations removed; discovery is the single source of registration

### Changed

- **Adversarial Security Hardening:** Security hardening from a full adversarial audit (banking-grade review of auth, recovery, platform, and data layers): Sanctum token abilities are now enforced at request time (`User::can()` composes Spatie permissions with the token's abilities, so a client scoped to `['roles.list']` can no longer reach `users.list-all` data); deactivating an API client revokes its live bearer tokens; the demo API client is only seeded in `local`/`testing` and re-seeding no longer resurrects a revoked client; session-bound two-factor pendings expire with the configured TTL instead of living as long as the session; failed password-reset attempts are recorded in the audit log (`Password Reset Failed`); every response ships `Cache-Control: no-store, private`; `AuthAuditLogPolicy` enforces the `audit-logs.list` permission instead of a bare role check; user email sort/search are gated behind `users.view-email` (enumeration oracle closed); trusted-proxy support via `TRUSTED_PROXIES` (default trusts nothing); `/health` and `/api/status` throttled per IP; boot-time guard rejects reflective CORS with credentials; token ability arrays capped at 50; docs CSP tightened (no `unsafe-inline` scripts) with SRI pinning of the Scalar bundle; `npm audit` advisory (nanoid) resolved
- **Environment File Dividers:** All env files (`.env`, `.env.example`, `.env.ci`, `.env.testing.local`) restructured with pipe-style section dividers and section bodies; removed unused variables (`MEMCACHED_HOST`, the unused `AWS_*` S3 block, and `BROADCAST_CONNECTION` - nothing in the codebase broadcasts)
- **API Route Grouping:** `routes/api.php` regrouped into labelled sections (Public Authentication / Authenticated API); `scripts/pen-test-auth.sh` section headlines now Title Case
- **.env.example:** `.env.example`, `.env.ci`, and `phpunit.xml` - aligned low-cost Argon2id settings for tests and CI
- **Login Timing Hash Documentation:** Login timing-normalisation docs and config comments - dummy hash uses the configured driver, not bcrypt-only wording
- **Documentation Comment Sweep:** Documentation and comment sweep: full PHPDoc on every factory and support method (summary, `@param`, `@return`), block comments replace stacked `//` paragraphs, `ID` title-cased in prose, stale porting references removed, route divider bodies restored to Title Case, and `pint.json` keeps explicit `@return` tags (`no_superfluous_phpdoc_tags: false`)


## [1.8.1] - 2026-08-28

### Added

- **Semgrep SAST CI Job with Laravel Security Rules:** Semgrep SAST CI job with Laravel security rules (`scripts/semgrep.sh`)

### Changed

- **FormRequest Section Dividers:** HTTP request classes use semantic section dividers instead of generic Public/Protected blocks
- **Session Cookie Defaults:** Session cookie defaults: `domain` defaults to `null`, `secure` defaults to `true` (`SESSION_SECURE_COOKIE=false` in `.env.example` and `.env.ci` for local HTTP)
- **Dependabot Cooldown:** Dependabot cooldown (`default-days: 7`) and npm `min-release-age=7` for Semgrep supply-chain checks
- **Development Dependency Bumps:** Dev dependencies: laravel/framework 13.29.0, phpunit 13.3.2, mockery 1.6.15, phpstan 2.2.9, Symfony 8.1.5, and related transitive bumps

## [1.8.0] - 2026-08-19

### Added

- **Web Sessions API:** `GET /api/sessions`, `DELETE /api/sessions/{web_session}`, and `DELETE /api/sessions/current` - cookie-bound web session registry with admin `sessions.list-all` / `sessions.revoke-any` support
- **Web Sessions:** `web_sessions` table, `WebSession` model, and `RegisterWebSessionAction` - sessions registered at the privilege boundary (login, two-factor completion, remember-me restore)
- **Sessions.list-own:** `sessions.list-own`, `sessions.list-all`, `sessions.revoke-own`, and `sessions.revoke-any` permissions (permission catalog count is now 25)
- **Session Telemetry Gating in Websessionresource:** Session telemetry gating in `WebSessionResource` - `user_id` and cross-user `ip_address` / `user_agent` require `sessions.list-all`
- **Adversarial Pen-test Coverage for the Sessions Surface:** Adversarial pen-test coverage for the sessions surface in `scripts/pen-test-auth.sh`

### Changed

- **Auth Route Prefix:** Auth routes moved under `/api/auth/*` (`/login`, `/register`, `/two-factor/*`, `/login/remember`); global logout remains `POST /api/logout`
- **Logout Web Session Revocation:** Global logout revokes every `web_sessions` registry row via `RevokeAllWebSessionsForUserAction`
- **CLI Diagnostic Copy:** CLI and CI diagnostic copy uses Title Case headlines per project conventions
- **Development Dependency Bumps:** Dev dependencies: phpunit 13.3.1, laravel/pao 1.1.4, mockery 1.6.13, laravel/pint 1.30.5, laravel/sail 1.67.0

### Fixed

- **Scripts/verify-openapi-examples.sh:** `scripts/verify-openapi-examples.sh` restores `${BASE}` on auth path curls so the OpenAPI examples job does not abort on malformed URLs
- **Scripts/pen-test-auth.sh:** `scripts/pen-test-auth.sh` falls back to seeded registry rows when cookie login cannot complete for MFA-enrolled accounts

## [1.7.0] - 2026-08-17

### Added

- **System Status Endpoint:** `GET /api/auth/two-factor/status` - poll pending two-factor challenge expiry for session-bound and stateless clients (`GetTwoFactorStatusAction`)
- **Separate Rate Limiters for Two-factor Send, Verify:** Separate rate limiters for two-factor send, verify, and status polling (`API_TWO_FACTOR_SEND_*`, `API_TWO_FACTOR_VERIFY_*`, `API_TWO_FACTOR_STATUS_RATE_LIMIT_PER_MINUTE`)
- **Per-route Content Security Policy:** Per-route Content Security Policy - strict default for API responses, relaxed Scalar/jsDelivr policy for `GET /api/docs`; CSP omitted in `local` while Vite hot-reload is active

### Changed

- **Suspend Credential Revocation:** Suspending a User now revokes every Sanctum token, bumps `session_version`, and clears sessions inside the same database transaction
- **Stale Session Version Logout:** Stale `session_version` on cookie sessions logs the User out, invalidates the session, and regenerates the CSRF token
- **Session Version Stamping:** `session_version` is stamped when authentication completes rather than auto-stamped by middleware on first request
- **Bearer Session Version Skip:** Bearer-authenticated requests skip the session-version gate even when an `Origin` header binds a session cookie
- **PHPUnit CSP Enforcement:** PHPUnit enforces CSP in the testing environment (`SECURITY_CSP_ENFORCE=true`)

### Fixed

- **Auth Audit User-Agent Cap:** User-Agent values in auth audit logs are capped at 1024 characters in `RecordAuthAuditAction` (single normalisation path for direct and queued writes)
- **Action Test Namespace:** DB-touching Action and listener tests moved from `tests/Unit/` to `tests/Feature/` to match the no-database unit-test contract

## [1.6.0] - 2026-08-17

### Added

- **Email Two-factor Authentication:** Email two-factor authentication - `POST /api/auth/two-factor/send` and `POST /api/auth/two-factor/verify` complete sign-in after valid credentials when `mfa_method` is set; opaque `two_factor_token` supports stateless clients
- **Users API:** `POST /api/users` - admin user creation with role and optional `team_id` (`users.create`); new accounts auto-enrol in email MFA
- **Clients API:** `PATCH /api/clients/{client}` - update API client name, abilities, and active status (`api-clients.update`)
- **Users.create:** `users.create` and `api-clients.update` permissions; permission catalog count is now 21
- **MFA Method:** `mfa_method` column on users (migration); `MfaMethod` enum; audit events for two-factor issued, verified, and failed
- **FinaliseAuthenticatedSessionAction:** `FinaliseAuthenticatedSessionAction` - shared remember-me, token issuance, and login audit for password and two-factor completion flows
- **Queued `TwoFactorChallengeIssued` Event and `SendTwoFactorCodeNotification` Listener:** Queued `TwoFactorChallengeIssued` event and `SendTwoFactorCodeNotification` listener for off-request email delivery
- **Configurable Two-factor TTLs and Attempt Limits (`API_TWO_FACTOR_CODE_TTL_SECONDS`, `API_TWO_FACTOR_PENDING_TTL_SECONDS`, `API_TWO_FACTOR_MAX_ATTEMPTS`):** Configurable two-factor TTLs and attempt limits (`API_TWO_FACTOR_CODE_TTL_SECONDS`, `API_TWO_FACTOR_PENDING_TTL_SECONDS`, `API_TWO_FACTOR_MAX_ATTEMPTS`)

### Changed

- **Register and Login Two-Factor Gate:** `POST /api/auth/register` and MFA-enrolled `POST /api/auth/login` return `two_factor_required` and `two_factor_token` instead of an immediate bearer token - complete send/verify before a session is issued
- **Email Lowercase Normalisation:** Email addresses are normalised to lowercase on register, login, admin user creation, and API client service-user emails
- **Two-Factor Documentation:** OpenAPI, README, and `docs/reference/permissions.md` updated for two-factor flow, user creation, and client PATCH

## [1.5.0] - 2026-08-16

### Added

- **Profile Self-Service API:** `PATCH /api/me` - self-service profile update (`name` only; `email`, `password`, and `team_id` are prohibited)
- **Profile Self-Service API:** `PATCH /api/me/password` - self-service password change (requires the current password and rotates the User's sessions)
- **Teams API:** `GET /api/teams` and `GET /api/teams/{team}` - read-only Team index and show with the standard sort, `fields[teams]`, and `filter[search]` contract (`teams.list` on Admin and Manager)
- **Users API:** `POST /api/users/{user}/suspend` and `POST /api/users/{user}/unsuspend` - admin account suspension (`users.suspend`); suspended identities are turned away on every authenticated route
- **Health Probe:** `GET /health` - public uptime probe (no auth) reporting database reachability and the application version

### Changed

- **Application Version Source:** Application version now derives from the `version` field in `composer.json` via `config('app.version')` (override with `APP_VERSION`); `/health` reports it
- **CI Version Sync Gate:** CI adds a `composer verify:version` gate - fails when `docs/reference/openapi.yaml` drifts from `composer.json`

### Fixed

- **OAuth Token Expiration:** OAuth client-credentials tokens honour their own expiration instead of falling back to the user Personal Access Token lifetime

## [1.4.0] - 2026-08-16

### Added

- **Public `POST /api/auth/login` and `POST /api/auth/register` Endpoints:** Public `POST /api/auth/login` and `POST /api/auth/register` endpoints - password auth with Sanctum
  bearer tokens, generic invalid-credential responses, and `api-auth` rate limiting
  (10 requests / minute per IP and email)
- **Global Logout Endpoint:** `POST /api/logout` - revokes every Sanctum token, clears remember-me state, deletes all
  server-side session rows for the User, and invalidates the current request session when
  present
- **Auth Audit Logs:** `auth_audit_logs` table and `RecordAuthAuditAction` - audit trail for login, failed
  login, logout, registration, and remember-me session restoration
- **Remember-me on `POST /api/auth/login` (`remember: true`) Cookie:** Remember-me on `POST /api/auth/login` (`remember: true`) - extended PAT lifetime, rotated
  `remember_token`, web-guard remember cookie; `POST /api/auth/login/remember` for SPA re-auth
- **Users API:** `POST /api/users/logout` - admin-only force-logout by User ID; revokes every Sanctum
  token, clears remember-me state, and deletes all server-side session rows for each target
- **OAuth2 Client-credentials Flow:** OAuth2 client-credentials flow - `POST /api/oauth/token` exchanges `client_id` and
  `client_secret` for scoped Sanctum tokens; `api_clients` table, `Service` role, service
  User accounts (`is_service_account`), admin `GET|POST|DELETE /api/clients`, `GET /api/clients/{client}`,
  and demo seeded
  client `demo-integration-client`
- **Auth Audit Logs API:** `GET /api/audit-logs` and `GET /api/audit-logs/{auth_audit_log}` - admin read-only
  auth audit log index and show with search, event, user, and API client filters
  plus `include=user` on list and show
- **Permissions Catalog API:** `GET /api/permissions` - read-only Spatie permission catalog for token and API
  client ability pickers (`permissions.list` on Admin, Manager, and User)
- **Profile Self-Service API:** `GET /api/me` - caller profile without `users.list`
- **AuthenticatedUserResource:** `AuthenticatedUserResource` for login and registration responses (always includes email
  for the session owner)
- **Account Suspension (`suspended_at`) with `active.account` Middleware:** Account suspension (`suspended_at`) with `active.account` middleware and adversarial
  `scripts/pen-test-auth.sh` coverage

### Changed

- **OpenAPI Spec Sync:** OpenAPI spec synced with current routes (`GET /permissions`, audit log show,
  client show), suspension behaviour, and live response examples
- **Suspended Account Login:** Suspended accounts are rejected at login and OAuth client-credentials exchange
  with the same generic `Invalid Credentials` message as wrong passwords - they
  no longer receive a bearer token that only fails on the next API call
- **Registration Enumeration Guard:** Registration duplicate-email validation returns the generic `Invalid Credentials` message
  (same as login) so callers cannot enumerate accounts via `/register`
- **Login Timing Normalisation:** Login credential checks run a dummy password hash when the email is unknown to reduce
  timing side-channels that reveal account existence
- **Remember-Me Recaller Cookie:** Stateful remember-me login refreshes the User before `Auth::login()` so the remember
  recaller cookie is queued on the response

## [1.3.1] - 2026-08-12

### Added

- **Release Runbook:** Release runbook in `docs/how-to/releasing.md` - changelog, quality gates, tag, and GitHub publish steps

### Changed

- **README Visual Polish:** README visual polish - centred header badges, Mermaid pipeline diagram, GitHub callouts, expanded testing and quality-gate notes

## [1.3.0] - 2026-08-12

### Changed

- **Index Helper Rename:** Rename index helpers from `List*` to `Index*`: `IndexSort`, `IndexSortQuery`, `IndexFieldsQuery`, `IndexSortParser`; FormRequest accessor `indexSort()` (was `listSort()`)
- **Search Term Parser Extraction:** Extract `SearchTermParser` for `filter[search]` normalisation; remove trait harness unit tests and `tests/Support/` classes - coverage via Support unit tests and feature/resource tests on real hosts
- **Dependency Bumps:** Bump `spatie/laravel-permission` to ^8.3, `phpunit/phpunit` to ^13.3, and `laravel/telescope` to ^5.22.1

## [1.2.1] - 2026-08-11

### Changed

- **GitHub Actions Bump:** Bump GitHub Actions to v7; add Dependabot for Actions and sync `.env.ci` with API rate-limit and CORS settings
- **CI Workflow Hardening:** Harden CI workflow concurrency and retrigger pipeline after GitHub Actions outage
- **Dependabot Composer Updates:** Add weekly Dependabot version updates for Composer (`open-pull-requests-limit: 10`)

### Fixed

- **Changelog Compare Link:** Fix `v1.2.0` changelog compare link footer

## [1.2.0] - 2026-08-06

### Added

- **IndexSortParser:** `IndexSortParser` and `AllowList` Support helpers for query-param parsing and allow-list comparison
- **Unit Tests for Indexsortparser and Allowlist with:** Unit tests for `IndexSortParser` and `AllowList` with adversarial `#[DataProvider]` coverage
- **CORS Configuration (`config/cors.php`) and `ApiCorsTest` Feature Coverage:** CORS configuration (`config/cors.php`) and `ApiCorsTest` feature coverage for browser clients
- **Personal Access Token Expiration via `API_TOKEN_EXPIRATION_DAYS` Config:** Personal Access Token expiration via `API_TOKEN_EXPIRATION_DAYS` (default 90), synced to Sanctum config
- **Feature Tests for Expired Sanctum Tokens and:** Feature tests for expired Sanctum tokens and token `expires_at` on creation

### Changed

- **FormRequest Parse Traits Delegate Grammar to Support:** FormRequest parse traits delegate grammar to Support classes; traits retain HTTP wiring only
- **Removed Redundant FormRequest Harness Unit Tests:** Removed redundant FormRequest harness unit tests - fields, include, and sort wiring covered by feature tests
- **OpenAPI `TokensIndexSuccess` Example Uses Nullable `last_used_at`:** OpenAPI `TokensIndexSuccess` example uses nullable `last_used_at` for newly issued tokens
- **OpenAPI Verify Script Pre-creates Index Tokens and Requests `sort=-id` for Stable Envelopes:** OpenAPI verify script pre-creates index tokens and requests `sort=-id` for stable envelopes

### Fixed

- **PHPStan Test Types:** PHPStan types in `StoreTokenControllerTest` for token expiration assertions

## [1.1.0] - 2026-08-06

### Added

- **Unit Tests for API Resources (`UserResource`, `RoleResource`, `PermissionResource`, `TeamResource`, `PersonalAccessTokenResource`) and `SerialisesSparseAttributes`:** Unit tests for API Resources (`UserResource`, `RoleResource`, `PermissionResource`, `TeamResource`, `PersonalAccessTokenResource`) and `SerialisesSparseAttributes`
- **Unit Tests for FormRequest Concerns (`ParsesFieldsQueryParam`, `ParsesIncludeQueryParam`, `ParsesSearchQueryParam`, `SanitisesPlainTextAttributes`, `ValidatesTokenPayload`):** Unit tests for FormRequest concerns (`ParsesFieldsQueryParam`, `ParsesIncludeQueryParam`, `ParsesSearchQueryParam`, `SanitisesPlainTextAttributes`, `ValidatesTokenPayload`)
- **Unit Tests for Support Helpers (`CommaSeparatedList`, `ApiExceptionRenderer`, `ApiDateTime`, `AllowListValidation`, `ApiResponse`, `LikePattern`, `PlainText`, `QualifiedColumn`):** Unit tests for Support helpers (`CommaSeparatedList`, `ApiExceptionRenderer`, `ApiDateTime`, `AllowListValidation`, `ApiResponse`, `LikePattern`, `PlainText`, `QualifiedColumn`)
- **Feature Tests for Sanctum Authentication, API Token Rate Limiting, and Security Probes:** Feature tests for Sanctum authentication, API token rate limiting, and security probes (SQL injection, mass assignment, boundary inputs)
- **Feature Tests for Userpolicy Edge Cases and:** Feature tests for `UserPolicy` edge cases and expanded controller coverage
- **CI Job Verifying OpenAPI Component Examples Against Live API Responses:** CI job verifying OpenAPI component examples against live API responses (`composer verify:openapi`)
- **Fields[roles]:** `fields[roles]` sparse-fieldset validation on `UserIndexRequest` and matching invalid-query coverage

### Changed

- **FormRequest Conventions:** FormRequest concerns aligned with `ApiFormRequest` base and ai-rules conventions (`ParsesSearchQueryParam` `@mixin`, dash-underline test groups, PHPDoc on every `#[Test]`)
- **Test Suite Layout:** reorganised with `#[CoversTrait]` removed from feature tests; concern and resource tests use dedicated unit namespaces
- **Scripts/verify-openapi-examples.sh:** `scripts/verify-openapi-examples.sh` supports CI via `ARTISAN_CMD` and `OPENAPI_VERIFY_BASE` environment variables

## [1.0.0] - 2026-08-06

### Added

- **Laravel API Skeleton:** Laravel 13 API skeleton with Sanctum bearer authentication and Spatie roles and permissions
- **Query-Driven Resources:** Users, Roles, and Tokens resources with a consistent query-driven index pattern
- **OpenAPI and Docs:** OpenAPI specification, permissions reference, and performance notes
- **CI Quality Gates:** CI quality gates: Pint, Larastan level 10, PHPUnit with 90% line-coverage gate, and `composer audit`
- **Laravel Sail Setup:** Laravel Sail setup with MySQL and Redis for local development
[Unreleased]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v4.0.5...HEAD
[4.0.5]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v4.0.4...v4.0.5
[4.0.4]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v4.0.3...v4.0.4
[4.0.3]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v4.0.2...v4.0.3
[4.0.2]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v4.0.1...v4.0.2
[4.0.1]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v4.0.0...v4.0.1
[4.0.0]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v3.6.0...v4.0.0
[3.6.0]: https://github.com/Aontaigh/laravel-api-skeleton/compare/v3.5.1...v3.6.0
