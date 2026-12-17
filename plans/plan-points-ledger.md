# Points Ledger Slice

Status: Draft
Date: 2026-12-16
Owner: Ben
Harness: Cursor
Ticket: none

## Goal

Add a points-ledger write to `laravel-api-skeleton`, so a play can be recorded once, a repeated bet is refused, and the sample club export can be imported through that same write. The schedule is an Artisan command. Staff replay the same file through `POST /api/play-event-imports`. Both call `ImportPlayEventsAction`, which calls `CreatePlayEventAction` once per row. The first import credits three Members, the second import leaves those balances unchanged, and posting the repeated bet over HTTP returns 409.

## Context

The write rule is: the API and the import use the same write, the source's bet ID is the key, the bet and the points are saved together, and the same bet sent again is refused.

The sample files are:

- `sample-files/members.csv`: three Members, `VC-100231` Member A, `VC-100452` Member B, `VC-100877` Member C.
- `sample-files/club_export_2026-12-08.csv`: eight data rows. `ARK-M12-004411` appears twice. `VC-999999` is not a Member. One row has an empty card.

The work lands in `/Users/benbelmour/Development/personal/laravel-api-skeleton` (Laravel, Sanctum, Spatie permissions, invokable controllers). House rule text cited below lives in `/Users/benbelmour/Development/ai-rules/.claude/rules/` and `.claude/skills/secure-coding/`, not in the skeleton checkout. A write already looks like `app/Http/Controllers/Teams/StoreTeamController.php`: FormRequest, DTO, Action, API Resource, `ApiResponse`. Routes live in `routes/api.php` inside the `auth:sanctum` group. Permissions are the allow-list in `database/seeders/RolesAndPermissionsSeeder.php`. Adding one also needs a new dated reseed migration, because deploy runs `migrate --force` without `--seed`. The existing example is `database/migrations/2026_10_07_000001_reseed_roles_and_permissions.php`. Its `down()` is a no-op on purpose.

409 and 422 already render through `app/Support/ApiExceptionRenderer.php`. A `HttpException` 409 uses the status text `Conflict`. This slice adds its own exception so the message can name the replay. Unhandled throwables on API routes become `Server Error` / 500.

Laravel raises `Illuminate\Database\UniqueConstraintViolationException` when a unique index rejects an insert. It is a `QueryException` subclass in the framework (`vendor/laravel/framework/src/Illuminate/Database/UniqueConstraintViolationException.php`). Catch that type outside the transaction. Do not match a SQLSTATE, and do not cite the Laravel 10 upgrade guide for it: the `#database` section of that page does not mention the class.

Stripe's idempotency replays return the original response ([Idempotent requests](https://docs.stripe.com/api/idempotent_requests)). This slice does not do that. The same bet is refused, so HTTP answers 409.

## Scope

**In scope**

- `members` and `play_events` tables, models, and factories.
- A seeder for the three sample Members.
- `POST /api/play-events`, `GET /api/play-events`, `GET /api/members`, `POST /api/play-event-imports`, and `GET /api/play-event-imports`.
- `CreatePlayEventAction` for one bet. `ImportPlayEventsAction` for a CSV. The command and the upload endpoint both call the import Action.
- Permissions, policies, the reseed migration, `docs/reference/permissions.md`, `docs/reference/openapi.yaml`, `docs/reference/rate-limiting.md`, and a `CHANGELOG.md` entry.
- Feature tests for the write, both indexes, the command, and the upload, plus a unit test for the points conversion.

**Out of scope**

- Slotbox, the door, payments, voids, reversals, and a nightly scan. A nightly check would compare a source count with the ledger. This slice does not keep the source file, so a scheduled command that only re-reads the ledger cannot see a missing bet. The import row already records a failed file and the skip counts.
- A Play Event show, update, or delete. The ledger is append-only. `php-api-design` requires the query surface on a show that exists. This slice does not add one.
- Registering `play-events:import` with the scheduler. The command is run by hand. A later nightly check is out of scope.
- A Member show or any edit of a Member. Cards do not change in this slice.
- Webhooks on play create.
- A stored file, a queue, or a Member-facing uploader. The upload is synchronous and Admin-only. The CSV bytes are discarded when the request ends. The import row records who ran it and what it did. The Member does not hold the club export.
- A second points table. The points value is a column on the same insert as the bet, so a bet cannot be stored without its points.
- Any change under `vantage-club` other than this plan.
- Uncommitted files already in the skeleton. This slice does not adopt them. Start the branch without those changes.
- A pull request, a push, or a commit, until Ben asks.

## Constraints and Invariants

- Existing skeleton endpoints, roles, and the envelope shape stay as they are. New errors use `{status, status_code, message, data, meta}`.
- Every new PHP class is `final`, starts with `declare(strict_types=1)`, imports classes with `use`, and uses pipe section dividers for the regions it actually has.
- HTTP writes follow Input, Action, Response. HTTP reads follow Params, Query, Response.
- FormRequests authorise through the Policy. The Action does not trust the controller to have checked the card or the stake.
- The unique key `(club, bet_id)` is the replay guard. The check and the insert are one statement, so a FormRequest `unique` rule would race if it were used as well.
- Money is never a float. `stake_eur` is a `decimal` string. After `decimal:0,2` has passed, points are `(int) $stake`. PHP's string-to-int cast truncates toward zero, which for a non-negative stake is the whole-euro floor. `composer.json` does not require `ext-bcmath`, so this slice does not call `bcmul`.
- `played_at` values in the sample have no offset. They are stored as UTC.
- The import command takes a path argument. It does not hard-code the `vantage-club` directory. The upload reads PHP's temporary path. The client filename is stored only as `original_filename`, the basename, capped at 255 characters, and is never opened as a path. The file is not written to the application disk. PHP deletes the temporary upload at the end of the request ([POST method uploads](https://www.php.net/manual/en/features.file-upload.post-method.php)).
- Host PHP on this machine is older than `composer.json`'s `^8.5.12`. Every PHP command in this plan runs through `./vendor/bin/sail`, which is the project's PHP 8.5.12 runtime. Sail mounts only this repository at `/var/www/html`. The sample CSVs live in `database/fixtures`, and the command is given that in-container path.
- Run one PHPUnit process at a time. `composer test` is serial against the single `testing` database. A second run shares that database and fails as a flake. Filtered `artisan test` checks are the same rule.
- Feature tests enable `Model::preventLazyLoading()`. A sparse-fieldset test must not read a column the fieldset left out.
- The upload is capped at 1024 KB by the `max` rule, which is kilobytes ([Validation: max](https://laravel.com/docs/13.x/validation#rule-max)). That bound is the timeout stand-in: this slice makes no outbound call and does not queue.
- No new Composer or npm dependency. Parse the CSV with `fgetcsv`.
- There is no outbound HTTP call in this slice, so there is no external timeout to set. A database error is not retried inside the request or the command.

## Failure and Edge Cases

| Scenario | Trigger | Expected behaviour | User sees | Recovery | Test |
| --- | --- | --- | --- | --- | --- |
| Invalid input | Missing field, stake below `0.01`, more than 2 decimal places, stake above `99999999.99`, `status` other than `ok`, `played_at` not `Y-m-d\TH:i:s`, unknown card, blank card | No row written. HTTP 422 using the existing validation envelope | `Validation Failed`, with the field error | Fix the field and send again | `StorePlayEventControllerTest` invalid and unknown-card cases |
| Missing file | Command path does not exist or cannot be read. Upload field `file` is absent | No Play Event is written. The command calls the Action, which writes a `failed` audit row and exits 1. The upload is a FormRequest failure, so the Action never runs and no audit row is written | Command: `Error: Import file was not found.` Upload: `Validation Failed` on `file` | Point the command at a readable file, or choose a file and submit again | Command test expects one `failed` row. Upload test expects no import row |
| Rejected upload | Extension outside `csv,txt`, or size over 1024 KB | No Play Event and no audit row. 422 from the FormRequest. The Action is not called | `Validation Failed` on `file` | Send a CSV within the cap | Upload test for a `.pdf` and for a 1025 KB file, asserting no import row |
| Corrupt file | Missing required column, unknown column, or a duplicated header title | No Play Event. The Action writes a `failed` audit row, then the command exits 1 and the upload returns 422 | `Required Column {name} Is Missing`, `Unknown Column {name}` plus the expected names, or `Duplicate Column {name}` | Fix the header and retry | Command test and upload test: one `failed` row, zero Play Events |
| Empty file | Header only, or no rows at all | No Play Event. The Action writes a `failed` audit row. Distinct from a missing upload, which never reaches the Action | `The File Contains No Data Rows`. Command exits 1. Upload returns 422 | Import a file that has rows | Command test and upload test: one `failed` row, zero Play Events |
| Bad row inside a valid file | A data row fails validation, including `VC-999999` on data row 6 and the blank card on data row 7. Also a stake such as `7.501`, a time that is not `Y-m-d\TH:i:s`, a status other than `ok`, or a row whose value count differs from the header | That row is skipped. Later rows still run. Valid rows stay committed. Each failing column gets its own message from the catalogue below. A short or long row gets one message and its cells are not also validated. Command exits 0. Upload returns 200. At most 50 row errors are returned. When more exist, `meta.errors_truncated` is true and the counts still include every skip | Command: `Skipped Invalid: row 6, card. Card VC-999999 Is Not a Member`. Upload: `rows.6.card` holds that sentence. A blank card is `Card Is Required` on `rows.7.card` | Fix the named cell and import again. Already written bets skip as duplicates | Sample file on the command and the upload. Separate rows for stake `7.501`, a bad `played_at`, status `void`, and a row with 3 values |
| Missing record on a list | `filter[card]` matches nothing, including `VC-999999` | 200 and an empty `data` array. This is not a 404 | Empty list | Clear the filter | `PlayEventIndexControllerTest` |
| Missing record on a write | Card is not in `members` | 422 from the `exists` rule. No Member is created | `Validation Failed` on `card` | Seed or correct the card | `StorePlayEventControllerTest` |
| No show route | A caller asks for one Play Event by ID | Existing 404 renderer. This slice adds no show route | `Resource Not Found` | Use the index | No new test. Do not add the route |
| Third-party timeout, upstream `5xx`, malformed upstream body, upstream `429` | None. This slice calls no other service | Not applicable | Not applicable | Not applicable | Not applicable |
| Own database unavailable | The connection fails, or a query fails for a reason other than the unique key | The Action does not catch it. HTTP becomes 500 `Server Error` through `ApiExceptionRenderer`. The command exits 1 and stops the file | `Server Error`, or the command's error output. No SQL in the body | Restore the database and rerun. Committed rows skip as duplicates | No new test that takes the database down. `ApiExceptionRenderingTest` already covers an unhandled throwable. The Action must not add a catch-all |
| Unauthenticated | No Sanctum session | Existing 401 | `Authentication Required` | Sign in | `StorePlayEventControllerTest` guest case |
| Forbidden | Manager, who can list and cannot create or import | 403 from the Policy | `You Do Not Have Permission To Do That` | Use an Admin account | Store, index, and upload tests, mirroring `StoreTeamControllerTest` |
| Rate limited | More than 10 imports in a minute from one user, or the shared `throttle:api` ceiling on any other route | 429 from the named limiter on the upload, and from `throttle:api` elsewhere | `Too Many Requests` | Wait and retry. A retry of a file that already applied creates nothing | A feature test that trips `play-event-imports`. Existing `tests/Feature/Http/ApiRateLimitingTest.php` still covers the shared bucket |
| Duplicate submission | Same `club` and `bet_id` posted again, including the second `ARK-M12-004411` on data row 5 | Unique index rejects the insert. Transaction rolls back. A single `POST /api/play-events` returns 409. An import counts a skip and continues, and the HTTP import still returns 200. A duplicate is not an entry in `meta.errors`. The skip still names the row and the bet ID | Single-bet message `Play Event Already Recorded`. Command: `Skipped Duplicate: row 5, ARK-M12-004411` | None needed. The first row stands | Store test posts twice. Command and upload tests assert one row and the row number |
| Concurrent duplicate | Two requests pass validation together | The unique index lets one insert win. The loser takes the same 409 path | The loser sees `Play Event Already Recorded` | Treat 409 as success-already-recorded | Assert the unique index in the migration test. The HTTP test is sequential. Do not add a parallel stress test |
| Audit record failed | The plays were written and the import-row insert then throws | No extra catch. A `QueryException` from that insert is the same database failure as any other: the plays stay, the command exits 1, the upload returns 500 `Server Error` | `Server Error`, or the command's error output. No SQL in the body | Run the same file again. Existing bets skip. The new attempt can write its own audit row | No dedicated test. The Action must not catch `QueryException` around the play inserts or around the audit insert |
| Empty balance | A seeded Member has no plays | Member list returns that Member with `points_balance` 0. Distinct from an empty filter and from a 422 | The Member, balance 0 | Import or post a play | `MemberIndexControllerTest` |

## Decisions

| Decision | Choice | Why |
| --- | --- | --- |
| Where the code lives | `laravel-api-skeleton` only | The brief is to build on the sample API. The CSVs stay in `vantage-club` and are passed by path |
| Replay behaviour | Single bet: HTTP 409 `Play Event Already Recorded`. Import: skip that row and finish the file | A repeated bet is refused. Stripe returns the original response instead ([Idempotent requests](https://docs.stripe.com/api/idempotent_requests)). The refusal wins for one bet. A file is a batch, so the import reports the skip and still returns 200. The command exits 0 |
| Idempotency key | Unique `(club, bet_id)` | The key is the source's bet ID. `club` is the source in the sample. The sample IDs are already unique on their own; the pair still matches the design |
| Where the guard lives | The unique index, caught as `UniqueConstraintViolationException` outside the transaction | A validation `unique` rule races. The framework raises that `QueryException` subclass when the index rejects the insert |
| Points formula | `(int) $stake` after the stake has passed `decimal:0,2` | Whole euros, remainder dropped. `20.00` becomes 20, `7.50` becomes 7. The cast truncates a non-negative numeric string toward zero, which is that floor. `ext-bcmath` is not declared in `composer.json` |
| Ledger shape | One `play_events` row holds the bet and `points` | The failure "bet saved, points not saved" cannot happen on a single insert. A second table would only repeat that fact |
| Card column | Copy `card` onto `play_events` inside the same insert that sets `member_id` | The index filter stays a column filter, which is how this skeleton filters. This slice has no Member update, so the copy cannot drift |
| Unknown and blank cards | A single post returns 422 and creates nothing. An import skips the row, reports it, and keeps the valid rows | The sample uses those rows as bad input. Auto-enrolment is a different product decision |
| Balance | `GET /api/members` returns `points_balance` for every Member, via `withSum` | The balance is a fact about the Member. Putting it on the play list would shape the list for one screen |
| List defaults | Play Events: `sort=-played_at`, whitelist `played_at` and `id`. Members: `sort=card`, whitelist `card`, `name`, and `id` | Newest play first is what the demo reads. Balance is an aggregate, so it is not a sort column |
| Sparse fieldsets | `fields[play_events]`, `fields[members]`, and `fields[play_event_imports]`, via `ParsesFieldsQueryParam` and `IndexFieldsQuery` | `php-api-design` keeps `fields[…]` on every resource. With no `fields[]` query, the resource emits its full list, so the demo responses stay complete. An unknown field is a 422. OpenAPI `required` lists only keys the Resource emits on every path. Keys behind `whenAttributeSelected` or `whenLoaded` are optional, with a description that they are present unless the fieldset or include omits them (`php-api-resources` **The OpenAPI `required` List Names Only Always-Emitted Keys**) |
| Row numbers | 1-based data rows. The header is not row 1 | `php-validation-responses` **CSV and Tabular File Imports**. The second `ARK-M12-004411` is row 5. `VC-999999` is row 6. The blank card is row 7 |
| Header allow-list | Closed. Required columns only, in any order. Unknown or duplicate titles fail the file before any insert | The same section. The sample file uses exactly those titles, so the demo is unchanged. Extra columns are not ignored |
| Partial import | Valid rows commit. The upload returns 200. Invalid rows are listed in `meta.errors`. A duplicate row is `skipped_duplicate`, not an error | The CSV section prefers one 422 that lists every bad row and writes nothing. That would refuse the sample file, so the three Members would never be credited. A 422 after a partial write would also tell the client the file did not apply. `failure-handling` **Handle Partial Success** fits this file: say what was written, and make the retry safe with the unique key. Nothing is silent |
| Cell messages | Every bad cell names the data row, the column, the value, and the change to make. The command prints that sentence. The upload puts it on `rows.{n}.{column}` | `php-validation-responses` **CSV and Tabular File Imports**: the message says what is wrong and what to change. Laravel's default "field must be" copy is not used. `PlayEventRuleSet::messageFor()` is the only wording, shared with the single-bet FormRequest. A value longer than 64 characters is left out of the sentence so one cell cannot fill the response. Every failing column on a row is reported, not only the first |
| Import record | One append-only `play_event_imports` row per attempt, including a file-level failure. No CSV bytes are stored | Staff need to see who imported what, and what the file did. `AuthAuditLog` is the sign-in and account trail (`AuthAuditEvent` is login, password, tokens, webhooks). An import has counts and a source, so it gets its own row. The file is already on the machine that uploaded it. Keeping a copy means a private disk, a retention clock, and a purge, and the cards in it are personal data. That is the later step: keep the bytes 30 days, then delete them. This slice keeps the index row only |
| Import list | `GET /api/play-event-imports`, newest first | The row is the audit a caller can read. The response has no file body and no filesystem path |
| Upload limiter | Named limiter `play-event-imports`, 10 per minute, keyed by user ID with an IP fallback | `secure-coding` **File and Upload Security** asks for a limiter on an upload, not only the shared `throttle:api` bucket. Register it in `app/Providers/AppServiceProvider.php` beside `api-webhooks`, with the ceiling in config the same way as `api.webhook_rate_limit_per_minute`. The route keeps `throttle:api` and adds `throttle:play-event-imports` |
| Includes | `include=member` on Play Events only, via `ParsesIncludeQueryParam` | Allow-list is `member`. The Member name is loaded only when asked. Member index has no include. An unknown include is a 422 |
| Who may call it | `play-events.list`, `members.list`, and `play-event-imports.list` for Admin and Manager. `play-events.create` and `play-events.import` for Admin only | Same split as `teams.list` / `teams.create`. The Member cannot upload a club export. Listing the audit is a read |
| Permissions on an existing database | New migration `2026_12_16_000001_reseed_roles_and_permissions.php` that runs the seeder. `down()` is empty | The October migration documents why a seeder edit alone never reaches a database that only migrates |
| Demo Members | `MemberSeeder`, called from `DatabaseSeeder`, upsert on `card`. Not a schema migration | These three people are demo data. A migration would plant them in every environment that migrates |
| Shared rules | `PlayEventRuleSet::rules()` used by `StorePlayEventRequest` and `ImportPlayEventsAction` | The import must reject the same rows the single-bet endpoint rejects. Copying the rule array would let them drift |
| CSV parser | `fgetcsv` inside `ImportPlayEventsAction` | No new dependency for eight rows. The command and the controller do not parse the file themselves |
| Import callers | `./vendor/bin/sail artisan play-events:import {path}` and `POST /api/play-event-imports` | The command is the scheduled ingest. The upload is how staff replay a file. Both call `ImportPlayEventsAction`, which calls `CreatePlayEventAction` per row. The skeleton's unit of work is an Action, so this slice does not add a Service class |
| Nightly scan | Not in this slice | A nightly check would compare each source's count with the ledger and leave a mismatch for the back office. A duplicate bet, an unknown card, and a bad stake are already refused at the write, and the import row keeps the skip counts. Scanning the ledger alone cannot recover a row that was never stored, because the CSV is not kept. The later command would take the source count, compare it, and write a mismatch. It would not change points by itself |
| Auth on the demo | Keep Sanctum. Sign in as `admin@example.com` with the `UserFactory` fixture password `password` | Switching auth off would hide the part of the skeleton worth showing |

Expected balances after the sample file, once:

| Card | Name | Points |
| --- | --- | --- |
| `VC-100231` | Member A | 30 |
| `VC-100452` | Member B | 25 |
| `VC-100877` | Member C | 57 |

Five rows created. One duplicate skipped. Two invalid rows skipped. `VC-100877` has two Play Events, not three.

Message catalogue for a bad cell. Title Case, no trailing period. The key is `rows.{n}.{column}` and the sentence is the value of that key. `{value}` is the cell, omitted when it is empty or longer than 64 characters.

| Wrong value | Message |
| --- | --- |
| Blank `card`, `club`, `machine`, `bet_id`, `played_at`, `stake_eur`, or `status` | `{Column} Is Required` |
| `card` is not a seeded Member | `Card {value} Is Not a Member` |
| `stake_eur` has more than 2 decimal places, or is not a decimal | `Stake {value} Must Have at Most 2 Decimal Places` |
| `stake_eur` is below `0.01` | `Stake {value} Must Be at Least 0.01` |
| `stake_eur` is above `99999999.99` | `Stake {value} Must Be at Most 99999999.99` |
| `played_at` is not `Y-m-d\TH:i:s` | `Played At {value} Must Use 2026-12-08T19:02:11` |
| `status` is not `ok` | `Status {value} Is Not Allowed. The Only Status Is ok` |
| `club` or `machine` is longer than 16, `bet_id` longer than 64, `card` longer than 32 | `{Column} Is Longer Than {max} Characters` |
| The row has a different number of values from the header | `Row {n} Has {count} Values and the Header Has 7` |

A file `fgetcsv` cannot read as a header row fails before any insert with `The File Could Not Be Read as CSV`.

## Approach

Add a Member and a Play Event. The write path copies `StoreTeamController`: the request authorises and validates, builds `CreatePlayEventData` from `$request->safe()`, and `CreatePlayEventAction` does the write.

The Action opens one transaction, loads the Member by card, and inserts one row with `member_id`, `card`, the source fields, `stake_eur`, and `points`. A missing Member inside that transaction is a validation failure (422), which covers a card deleted between the rule and the insert. A unique violation is caught outside the transaction, after it has rolled back, and becomes `DuplicatePlayEventException`. `ApiExceptionRenderer` renders that as 409 with message `Play Event Already Recorded`. Any other database exception is left alone so it stays a 500.

`points` is computed only in `App\Support\Points::fromStakeEuros(string $stake): int` using the formula in Decisions. The Action calls it. The request has already limited the stake to a non-negative decimal with at most two places, minimum `0.01`, maximum `99999999.99`.

Parsing lives in `ImportPlayEventsAction`. It takes a filesystem path, checks the header against the closed allow-list, and returns `ImportPlayEventsResult` only when the header is usable and the file has at least one data row. Counts cover created, skipped duplicate, and skipped invalid. Each line carries the 1-based data row, bet ID, outcome (`created`, `skipped_duplicate`, `skipped_invalid`), the column, and the catalogue sentence when the row failed. The second `ARK-M12-004411` is row 5. A missing file, a bad header, or a file with no data rows throws `InvalidPlayEventImportException` before any insert. The command prints the result and maps that exception to `Error:` plus the sentence for that reason. The upload passes PHP's temporary path into the same Action. A processed file returns `ApiResponse::success` with `PlayEventImportResource`, message `Play Events Imported Successfully`, status 200, and `meta.errors` keyed `rows.{n}.{column}` for invalid rows only. `ApiResponse::success` already accepts `meta`. File-level failures render as 422 with the Title Case message for that reason. 409 stays on `POST /api/play-events`.

The upload field is `file`. The FormRequest requires a file with extension `csv` or `txt` and `max:1024`. It authorises `import` on `PlayEvent`, which checks `play-events.import`. The controller does not keep the original filename as a path, does not accept a path from the client, and does not call `store()`. It passes the temporary path plus an `ImportPlayEventsContext` (actor ID, source, basename). The Action writes one `play_event_imports` row after the attempt, then returns or throws. The route adds `throttle:play-event-imports` on top of `throttle:api`.

`GET /play-event-imports` lists those rows, newest first. `include=user` is the only include. There is no download.

Indexes follow the Team index for allow-listed `sort`, `filter`, `fields`, and pagination, inside the existing envelope. Play Events filter on `filter[card]` and `filter[club]`. `include=member` is the only include, validated with `ParsesIncludeQueryParam`, and the resource exposes the Member through `whenLoaded`. `fields[play_events]` may ask for `id`, `card`, `club`, `machine`, `bet_id`, `played_at`, `stake_eur`, `points`, `status`, `created_at`. `member_id` is selected when the include needs it and is not in that allow-list, so a fieldset cannot leak the foreign key. Members may ask for `id`, `card`, `name`, `points_balance`, `created_at`. `points_balance` is `withSum`, so it is never passed to `select()`. A null sum becomes 0 when the field is present. Import rows may ask for `id`, `source`, `original_filename`, `outcome`, `created_count`, `skipped_duplicate_count`, `skipped_invalid_count`, `message`, `created_at`. `user_id` is the same kind of hidden key as `member_id`. Every attribute on these resources is wrapped in `whenAttributeSelected`. Missing `fields[]` means the full list.

Schema:

```text
members
  id
  card          string, unique
  name          string
  timestamps

play_events
  id
  member_id     FK to members, restrict on delete
  card          string
  club          string
  machine       string
  bet_id        string
  played_at     datetime
  stake_eur     decimal(10,2)
  points        unsigned integer
  status        string
  timestamps
  unique (club, bet_id)
  index (card, played_at)

play_event_imports
  id
  user_id                 FK to users, null on delete, null for the command
  source                  command or upload
  original_filename       string, nullable, basename only, max 255
  outcome                 imported or failed
  created_count           unsigned integer
  skipped_duplicate_count unsigned integer
  skipped_invalid_count   unsigned integer
  message                 string, nullable, file-level failure only
  timestamps
  index (created_at)
```

None of these models uses soft deletes. Play Events and import rows have no update and no delete endpoint. `original_filename` is a label. It is never opened as a path. Cell messages are not stored. The audit row keeps the counts. The sentences stay on the command output and on that response's `meta`.

## Implementation

Work in `/Users/benbelmour/Development/personal/laravel-api-skeleton` on a new branch. Do not commit unless asked. Tests use the test database. Do not point `migrate:fresh` at a database you care about.

1. [ ] **Schema, models, factory, seeder**
   - Files: `database/migrations/2026_12_16_100000_create_members_table.php`, `database/migrations/2026_12_16_100001_create_play_events_table.php`, `database/migrations/2026_12_16_100002_create_play_event_imports_table.php`, `app/Models/Member.php`, `app/Models/PlayEvent.php`, `app/Models/PlayEventImport.php`, `app/Enums/PlayEventImportSource.php`, `app/Enums/PlayEventImportOutcome.php`, `database/factories/MemberFactory.php`, `database/factories/PlayEventFactory.php`, `database/factories/PlayEventImportFactory.php`, `database/seeders/MemberSeeder.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Models/PlayEventSchemaTest.php`.
   - Change: tables as in Approach. `Member::playEvents()` has many. `PlayEvent::member()` belongs to. Seeder upserts the three cards and names. `DatabaseSeeder` calls it after the roles seeder. Schema test asserts the unique index on `(club, bet_id)` and that a second insert with the same pair throws `UniqueConstraintViolationException`.
   - Verify: `./vendor/bin/sail artisan test --filter=PlayEventSchemaTest` -> pass. Step 7 calls `MemberSeeder` and checks the three cards.

2. [ ] **Points conversion**
   - Files: `app/Support/Points.php`, `tests/Unit/Support/PointsTest.php`.
   - Change: `Points::fromStakeEuros()` returns `(int) $stake`. Tests: `20.00` -> 20, `10` -> 10, `7.50` -> 7, `7.5` -> 7, `0.99` -> 0. The `0.99` case documents the formula. The request still rejects stakes below `0.01` only; `0.99` remains valid and credits 0. Call that out in the test docblock so it is an explicit demo rule.
   - Verify: `./vendor/bin/sail artisan test --filter=PointsTest` -> pass.

3. [ ] **Permissions, policies, docs**
   - Files: `database/seeders/RolesAndPermissionsSeeder.php`, `database/migrations/2026_12_16_000001_reseed_roles_and_permissions.php`, `app/Policies/PlayEventPolicy.php`, `app/Policies/PlayEventImportPolicy.php`, `app/Policies/MemberPolicy.php`, `docs/reference/permissions.md`.
   - Change: add `play-events.list`, `play-events.create`, `play-events.import`, `play-event-imports.list`, `members.list` to `PERMISSIONS`. Grant the three list permissions to Admin and Manager. Grant create and import to Admin only. Reseed migration calls the seeder and has an empty `down()`, with a comment that matches the October migration's reason. Policies: `viewAny` checks the list permission, `create` checks `play-events.create`, `import` checks `play-events.import`. `PlayEventImportPolicy::viewAny` checks `play-event-imports.list`. Member policy has `viewAny` only.
   - Verify: the 403 cases in steps 5, 7, and 11 are the proof. There is no `RolesAndPermissionsSeeder` test. `rg "play-events.create" docs/reference/permissions.md database/seeders/RolesAndPermissionsSeeder.php` -> both files. `docs/permissions.md` is a redirect stub. Do not edit it.

4. [ ] **Action, DTO, exception**
   - Files: `app/DataTransferObjects/PlayEvents/CreatePlayEventData.php`, `app/Actions/PlayEvents/CreatePlayEventAction.php`, `app/Exceptions/DuplicatePlayEventException.php`, `app/Support/ApiExceptionRenderer.php`, `tests/Feature/Actions/PlayEvents/CreatePlayEventActionTest.php`.
   - Change: DTO holds club, machine, bet ID, card, played_at, stake, status, all typed. Action writes one row in a transaction and sets `points` from `Points`. Catch `UniqueConstraintViolationException` outside the closure and throw `DuplicatePlayEventException`. Renderer maps that exception to 409 and `Play Event Already Recorded`. Action test: one row, points 7 for stake `7.50`, second call throws, still one row.
   - Verify: `./vendor/bin/sail artisan test --filter=CreatePlayEventActionTest` -> pass.

5. [ ] **Create endpoint**
   - Files: `app/Http/Requests/PlayEvents/PlayEventRuleSet.php`, `app/Http/Requests/PlayEvents/StorePlayEventRequest.php`, `app/Http/Controllers/PlayEvents/StorePlayEventController.php`, `app/Http/Resources/PlayEventResource.php`, `routes/api.php`, `tests/Feature/Http/Controllers/PlayEvents/StorePlayEventControllerTest.php`.
   - Change: rules are `club` and `machine` required strings max 16, `bet_id` required string max 64, `card` required string max 32 and `exists:members,card`, `played_at` required `date_format:Y-m-d\TH:i:s`, `stake_eur` required `decimal:0,2` min `0.01` max `99999999.99`, `status` required `in:ok`. `decimal:0,2` means zero to two decimal places ([Validation: decimal](https://laravel.com/docs/13.x/validation#rule-decimal)). Authorise with `create` on `PlayEvent`. Controller builds the DTO from `safe()` and returns `ApiResponse::success` with `PlayEventResource`, message `Play Event Created Successfully`, status 201. Resource fields: `id`, `card`, `club`, `machine`, `bet_id`, `played_at`, `stake_eur` as a string, `points` as an integer, `status`. Register `POST /play-events` in the authenticated group, FQCN inline, same style as the Team routes. Tests follow `StoreTeamControllerTest`: guest 401, Manager 403, Admin 201, duplicate 409 and one row, unknown card 422, blank card 422, bad stake 422.
   - Verify: `./vendor/bin/sail artisan test --filter=StorePlayEventControllerTest` -> pass.

6. [ ] **Play Event index**
   - Files: `app/Queries/PlayEvents/PlayEventIndexQuery.php`, `app/Http/Requests/PlayEvents/PlayEventIndexRequest.php` (and the filter concern beside the Team one), `app/Http/Controllers/PlayEvents/PlayEventIndexController.php`, `routes/api.php`, `tests/Feature/Http/Controllers/PlayEvents/PlayEventIndexControllerTest.php`.
   - Change: `GET /play-events`. Default sort `-played_at`. Whitelist `played_at`, `id`. Filters `filter[card]`, `filter[club]`, exact match. `include=member` is the only include key (`PlayEventQueryConstraints::ALLOWED_INCLUDES`). `PlayEventQueryConstraints::ALLOWED_FIELDS` is the list in Approach. `ALLOWED_FIELDS_KEYS` is `play_events` and `members`, so `include=member&fields[members]=card,name` constrains the Member too. Use `ParsesIncludeQueryParam` and `ParsesFieldsQueryParam`. `IndexFieldsQuery` receives only real columns. Eager-load `member` only when it was requested, and expose it with `whenLoaded`. Unknown filter, sort, include, or field keys fail validation the same way the User index does. Empty filter result is 200 with `data: []`. Message `Play Events Retrieved Successfully`. Tests: newest first, card filter returns two rows for `VC-100877` after inserting the duplicate pair once, unknown card filter is an empty 200, `include=member` returns the Member name, `include=other` is 422, `fields[play_events]=card,points` returns only those two keys, `fields[play_events]=member_id` is 422, guest 401, user without `play-events.list` 403.
   - Verify: `./vendor/bin/sail artisan test --filter=PlayEventIndexControllerTest` -> pass.

7. [ ] **Member index and balance**
   - Files: `app/Queries/Members/MemberIndexQuery.php`, `app/Http/Requests/Members/MemberIndexRequest.php`, `app/Http/Controllers/Members/MemberIndexController.php`, `app/Http/Resources/MemberResource.php`, `routes/api.php`, `tests/Feature/Http/Controllers/Members/MemberIndexControllerTest.php`.
   - Change: `GET /members`. Query uses `withSum('playEvents', 'points')`. Resource maps a null sum to `points_balance` 0 and wraps every key in `whenAttributeSelected`. `MemberQueryConstraints::ALLOWED_FIELDS` is the list in Approach. `points_balance` is not passed to `select()`. Default sort `card`. Message `Members Retrieved Successfully`. Tests call `MemberSeeder` and assert the three cards. With the sample plays inserted once, balances are 30, 25, and 57. A Member with no plays yields 0. `fields[members]=card` omits `points_balance`. `fields[members]=points` is 422. Guest receives 401.
   - Verify: `./vendor/bin/sail artisan test --filter=MemberIndexControllerTest` -> pass.

8. [ ] **Shared import Action**
   - Files: `app/Actions/PlayEvents/ImportPlayEventsAction.php`, `app/DataTransferObjects/PlayEvents/ImportPlayEventsResult.php`, `app/DataTransferObjects/PlayEvents/ImportPlayEventsContext.php`, `app/Exceptions/InvalidPlayEventImportException.php`, `tests/Feature/Actions/PlayEvents/ImportPlayEventsActionTest.php`.
   - Change: `execute(string $path, ImportPlayEventsContext $context): ImportPlayEventsResult`. The context carries a nullable user ID, `PlayEventImportSource`, and a basename display name capped at 255 characters. Parse with `fgetcsv`. The header allow-list is exactly `club`, `machine`, `bet_id`, `card`, `played_at`, `stake_eur`, `status`. Order may vary. An unknown title, a duplicate title, a missing required title, a missing file, a file with no data rows, or a file that cannot be read as CSV writes a `failed` import row and then throws `InvalidPlayEventImportException`. No Play Event is inserted in those cases. A data row whose value count differs from the header is one row error and its cells are not validated. Every other data row uses `Validator::make` with `PlayEventRuleSet::rules()` and `PlayEventRuleSet::messageFor()`. Each failing column becomes its own line, using the catalogue. Then `CreatePlayEventAction` runs only for a row with no failing columns. Catch `DuplicatePlayEventException` per row and record `skipped_duplicate` with the row number and bet ID. After a processed file, insert one `imported` row with the three counts. That insert is its own statement and is not wrapped in a catch. If it throws, the plays stay and the exception propagates as a normal database failure. A path the Action cannot use (missing, unreadable, bad header, no data rows, or not a CSV) writes a `failed` row and then throws `InvalidPlayEventImportException`, with no Play Event inserted. A missing upload, a non-csv extension, and a file over 1024 KB are FormRequest failures: the Action is not called and no import row is written. Reported row errors are capped at 50. The counts include every row. Tests build CSVs in Arrange, including the sample rows. Assert counts 5, 1, and 2, one import row with those counts, row 5 is `skipped_duplicate` for `ARK-M12-004411`, row 6's message is `Card VC-999999 Is Not a Member`, row 7's message is `Card Is Required`, balances 30, 25, and 57, a second call creates 0 plays and a second import row, an empty file writes `failed` and throws, an unknown column writes `failed` with zero plays, stake `7.501` names that value, a 3-value row names both counts, and a two-file partial rerun only adds the new bet. The command context stores the basename of the path, not the directory.
   - Verify: `./vendor/bin/sail artisan test --filter=ImportPlayEventsActionTest` -> pass.

9. [ ] **Import command**
   - Files: `app/Console/Commands/ImportPlayEventsCommand.php`, `tests/Feature/Console/ImportPlayEventsCommandTest.php`.
   - Change: signature `play-events:import {path}`. Section style follows `app/Console/Commands/RecordSystemHealthCommand.php`. The command calls `ImportPlayEventsAction` and prints one line per result row: `Created: {bet_id}`, `Skipped Duplicate: row {n}, {bet_id}`, or `Skipped Invalid: row {n}, {column}. {message}`. Then the three counts. Exit 0 when the Action returns a result. Exit 1 on `InvalidPlayEventImportException`, printing `Error:` plus a sentence-case reason, and on any unexpected exception. The command contains no CSV parsing and no call to `CreatePlayEventAction`. Tests cover the sample counts, the row 6 sentence, a second run, a missing path, an empty file, and an unknown column.
   - Verify: `./vendor/bin/sail artisan test --filter=ImportPlayEventsCommandTest` -> pass.

10. [ ] **Import endpoint**
    - Files: `app/Http/Requests/PlayEvents/StorePlayEventImportRequest.php`, `app/Http/Controllers/PlayEvents/StorePlayEventImportController.php`, `app/Http/Resources/PlayEventImportResource.php`, `app/Support/ApiExceptionRenderer.php`, `app/Providers/AppServiceProvider.php`, `config/api.php`, `.env.example`, `docs/reference/rate-limiting.md`, `routes/api.php`, `tests/Feature/Http/Controllers/PlayEvents/StorePlayEventImportControllerTest.php`.
    - Change: `POST /play-event-imports` in the authenticated group, with `throttle:play-event-imports` as well as the group `throttle:api`. Limiter: `Limit::perMinute` from `config()->integer('api.play_event_import_rate_limit_per_minute')`, default 10, keyed like `api-webhooks`. Define the key in `config/api.php` with `env('API_PLAY_EVENT_IMPORT_RATE_LIMIT_PER_MINUTE', 10)`, and add the commented default to `.env.example` beside `API_WEBHOOK_RATE_LIMIT_PER_MINUTE`, because `tests/Unit/Config/EnvExampleParityTest.php` checks that pair. Field `file`: required, `file`, `extensions:csv,txt`, `max:1024`. Authorise `import` on `PlayEvent`. Controller passes `$request->file('file')->getRealPath()` and an `ImportPlayEventsContext` (`user id`, source `upload`, basename of the client filename) to `ImportPlayEventsAction`. It returns `ApiResponse::success` with `PlayEventImportResource` for the saved row, message `Play Events Imported Successfully`, status 200, `meta.errors` for invalid cells, and `meta.lines` for this response only. Renderer maps `InvalidPlayEventImportException` to 422 and the Title Case message for that reason. A failed attempt still has a `failed` row. Tests use `Illuminate\Http\UploadedFile::fake()`: sample body returns 200, counts 5, 1, 2, one import row for that user with basename `club.csv`, `meta.errors` `rows.6.card` is `Card VC-999999 Is Not a Member`, and `rows.7.card` is `Card Is Required`; second upload returns `created` 0 and a second row; guest 401; Manager 403; missing file, a `.pdf`, and a 1025 KB file each return 422 with no import row; unknown column and an empty file return 422, write a `failed` row, and insert no Play Events; the 11th import in a minute returns 429.
    - Verify: `./vendor/bin/sail artisan test --filter=StorePlayEventImportControllerTest` -> pass.

11. [ ] **Import audit index**
    - Files: `app/Queries/PlayEventImports/PlayEventImportIndexQuery.php`, `app/Http/Requests/PlayEventImports/PlayEventImportIndexRequest.php`, `app/Http/Controllers/PlayEventImports/PlayEventImportIndexController.php`, `app/Policies/PlayEventImportPolicy.php`, `routes/api.php`, `tests/Feature/Http/Controllers/PlayEventImports/PlayEventImportIndexControllerTest.php`.
    - Change: `GET /play-event-imports`. Default sort `-created_at`. Whitelist `created_at` and `id`. Filter `filter[source]` is `command` or `upload`. `include=user` is the only include. `fields[play_event_imports]` uses the allow-list in Approach. `user_id` is not in it. No file body and no path. Message `Play Event Imports Retrieved Successfully`. Tests: newest first, the command row has a null user and the upload row has the Admin, `fields[play_event_imports]=outcome,created_count` returns only those keys, guest 401, a user without `play-event-imports.list` receives 403.
    - Verify: `./vendor/bin/sail artisan test --filter=PlayEventImportIndexControllerTest` -> pass.

12. [ ] **OpenAPI and changelog**
    - Files: `docs/reference/openapi.yaml`, `CHANGELOG.md`.
    - Change: add `GET` and `POST /play-events`, `POST` and `GET /play-event-imports`, and `GET /members` to `docs/reference/openapi.yaml`, modelled on the `/teams` path. `docs/openapi.yaml` is a redirect stub. Do not edit it. Document the sort whitelist, filters, `include=member` on Play Events, `include=user` on import rows, `fields[play_events]`, `fields[members]`, and `fields[play_event_imports]`, the multipart `file` field, 201, 200, 401, 403, 422, and 409 for the single-bet write. Schema `required` lists stay empty for these resources, because every attribute is conditional. Each key's description says it is present unless the sparse fieldset omits it, and relation keys add "unless `include` omits it". The import's success code is 200, including when every row was skipped. A `failed` import is 422 and still has a row. Examples have to satisfy `scripts/verify-openapi-examples.sh`, which replays them against a live app. Under `[Unreleased]`, Added, one bullet: Play Events can be recorded once and listed, a CSV import shares that write between a command and an upload and leaves an audit row, and Members expose a points balance.
    - Verify: with Sail up and the database seeded, `./vendor/bin/sail composer verify:openapi` -> `All OpenAPI Examples Verified`.

13. [ ] **Gates for the files this slice touched**
    - Files: none new.
    - Change: none.
    - Verify: `./vendor/bin/sail composer lint` -> exit 0. `./vendor/bin/sail composer analyse` -> `No errors`. `./vendor/bin/sail artisan test --filter=PlayEvent` and `--filter=MemberIndex` and `--filter=ImportPlayEvents` -> pass, and not while another suite is running. Before any pull request, with Sail up and the database seeded, run `./vendor/bin/sail composer ci` and cite it. That chain includes the 90% line-coverage gate and `verify:openapi`. Do not open a pull request in this slice unless asked.

## Test Plan

- Unit: `PointsTest` for the conversion, including `7.50` -> 7 and `0.99` -> 0.
- Feature: schema unique index; Action duplicate; store 201, 409, 422, 401, 403; play index order, card filter, empty filter, `include=member`, unknown include 422, 401, 403; member balances 30, 25, 57 and a 0 balance; import Action counts, second run, unknown column, empty file, 51 invalid rows, partial rerun; command output and exit codes; upload 200 with `meta.errors` on `rows.6.card`, second upload `created` 0, 401, 403, missing file, wrong extension, oversize, empty file, 429 on the import limiter.
- Manual: from the skeleton, `./vendor/bin/sail up -d`, `./vendor/bin/sail artisan migrate`, `./vendor/bin/sail artisan db:seed`. Copy `sample-files/club_export_2026-12-08.csv` into the skeleton tree. From the host, sign in as `admin@example.com` / `password` via `POST http://localhost/api/auth/login` (use `$APP_PORT` when port 80 was remapped), then:

```text
./vendor/bin/sail artisan play-events:import /var/www/html/<copied-file>
```

  `GET /api/members` shows 30, 25, and 57. `GET /api/play-events?filter[card]=VC-100877` shows two rows. Run the command again. Balances stay. `POST /api/play-event-imports` with the same CSV returns `created` 0 and a `skipped_duplicate` line for `ARK-M12-004411`. `POST /api/play-events` with that bet returns 409.

- Failure cases: 401, 403, 422, 409, 429 on the import limiter, empty list versus unknown card on write, missing file, unknown column, empty file, partial rerun. 500 stays covered by the existing throwable renderer. No upstream timeout.
- Adversarial: duplicate row in the sample, unknown card, blank card, stake `7.50`, second command run, second upload, Manager cannot create or import, a non-CSV upload, a file over 1024 KB, 51 invalid rows, filter for a card that does not exist is an empty 200.

## Rollout and Rollback

- Order: Laravel runs migration files by name. `2026_12_16_000001` reseeds permissions first, then `100000` creates members, `100001` creates import rows, and `100002` creates play events. The play events table points at the import table, so the import table has to exist first. Seed Members after migrate.
- No feature flag. The routes are new.
- Rollback: `./vendor/bin/sail artisan migrate:rollback --step=4` drops the three tables and rolls back the reseed migration. The reseed `down()` does nothing, so the permission rows may remain; they gate routes that no longer exist. Dropping the tables removes the demo plays and the audit rows. There is no production data in this slice.
- If a migration fails halfway, fix the cause and rerun migrate. The seeder and the unique key make a repeated import safe. Do not hand-delete permission rows.
- Compatibility: additive routes only. No existing client changes.

## Risks

| Risk | Likelihood | Impact | Mitigation |
| --- | --- | --- | --- |
| OpenAPI examples fail `verify:openapi` | Medium | CI fails if a PR is opened | Copy a working `/teams` example, including a multipart request, and run the verifier in step 12 |
| Permission added only in the seeder | Medium | Admin receives 403 on a database that was migrated earlier | The dated reseed migration is its own step |
| `0.99` credits 0 points | Low | A caller can read a zero balance as a missed bet | The rule is stated on `PointsTest`. Stakes under one euro can be called out in one sentence |
| Denormalised `card` drifts from `members.card` | Low | A filter and a balance disagree | No Member update endpoint exists. Both values are written in one insert |
| Demo run against the wrong database | Low | Wipes local data if someone runs `migrate:fresh` | Tests use the test database. The manual script uses `migrate` and `db:seed`, not `migrate:fresh` |

## Deviations After the Plan

These choices were made after the decisions above, while building and reviewing. The code follows this table where it disagrees with an earlier section.

| Deviation | Earlier Plan | What the Code Does | Why |
| --- | --- | --- | --- |
| Attribution on the bet | The audit row is inserted after every row in the file has been written. `play_events` has no acting user and no import ID | `user_id` and `play_event_import_id` are columns on the same insert as the points. The import row is created before the bets, then its counts are updated | A timeout or a failed audit insert left credited points with nobody attached. A single post had no import row at all, so it now stores the signed-in user and leaves the import empty. The command stores the import and leaves the user empty |
| Migration order | `100001` creates play events and `100002` creates import rows. A later alter adds the actor columns | `100001` creates `play_event_imports`. `100002` creates `play_events` with both foreign keys. The alter migration was removed | The foreign key cannot be declared before the import table exists. `migrate:fresh --seed` made it safe to fold the columns into the create migration instead of keeping a second file |
| Where the shared rules live | `PlayEventRuleSet` sits under `app/Http/Requests/PlayEvents` | The class is `App\Rules\PlayEventRuleSet`. `CreatePlayEventAction` still runs those rules | Both Actions were importing the HTTP layer. `php-architecture` keeps shape rules out of that dependency. The second check stays, because a card can be deleted between the import's validator and the insert |
| Upload namespace | The upload controller and request sit under `PlayEvents`, next to the single-bet write | They sit under `PlayEventImports`, next to the import index | One resource had two namespaces. The upload and the list are the same resource |
| Header titles in errors | The unknown or duplicate title is copied into the 422 body and into `message` | Control characters are removed and the title is cut at 64 characters before the sentence is built | `message` is `varchar(255)`. A 300-character title made that insert throw `QueryException`, so no `failed` row was written and the client saw 500 |
| Bet ID on a line | `meta.lines` and the command echo the cell as it arrived | The echoed bet ID is stripped of control characters and cut at 64 characters, the same cap as the stored column | A quoted cell can contain a newline or be far longer than 64 characters. That newline would split the command output and the JSON line |
| Control characters | Cells are validated for type, length, and the catalogue rules. The filename is only length-capped | Every column rejects `[\x00-\x1F\x7F]`. Those characters are stripped from the stored filename | The same newline problem. The filename is a label that is stored and shown |
| CSV parse call | `fgetcsv` is called with its default arguments | Both calls pass an empty escape: `fgetcsv($handle, null, ',', '"', '')` | PHP 8.5 deprecates `fgetcsv` when `$escape` is omitted. The deprecation showed up in the Sail container |
| Row ceiling | 1024 KB is the only size bound. Each row is its own transaction | More than 1,000 data rows fails the file before the first insert | A 1 MB file of short rows is on the order of 20,000 to 30,000 inserts in one request |
| Line cap | Only cell errors stop at 50. Created and duplicate lines are unbounded | Outcome lines also stop at 50. The command prints `Invalid Row List Was Cut at 50` or `Row List Was Cut at 50` | The counts still include every row. The printed list must not grow with the file |
| Blank filter | An omitted filter returns the full list. A filter for an unknown card is an empty 200 | A present but empty `filter[card]` or `filter[source]` is 422 | `?filter[card]=` was returning the unfiltered list, which reads as every row matching a blank card |
| PHP upload limit | The app rejects a file over 1024 KB. `docker/8.5/php.ini` was left at 100 MB | `upload_max_filesize` and `post_max_size` are 2 MB | The ini allowed a body far above the app cap. 2 MB still leaves room for the multipart wrapper around a 1 MB file. The container must be rebuilt before the ini change applies |
| Verify script cleanup | `scripts/verify-openapi-examples.sh` deletes its temp CSV after the upload | A trap deletes that file on exit, including when a later step fails | A failed step left the temp file behind |
| Test layout | Helpers sat in a trailing `Private` region | Helpers sit under `Setup / Teardown`. There is no `Private` region | That is the test layout for this slice |
| Dead play-time branch | A `played_at` that fails inside the Action repeats the catalogue sentence | That branch throws `LogicException` | The format rule has already accepted the string. A second validation message described a case the request cannot produce |

## Open Questions

None. The choices that would change the code are in Decisions. Later changes, and why they were made, are in Deviations After the Plan.

## Definition of Done

- [ ] First import of the sample file, by command or by upload, yields balances 30, 25, and 57.
- [ ] Second import on either caller creates nothing and leaves those balances.
- [ ] The command and `POST /api/play-event-imports` both call `ImportPlayEventsAction`, and that Action calls `CreatePlayEventAction` per row.
- [ ] `POST` of `ARK-M12-004411` after the import returns 409 `Play Event Already Recorded` and does not add a row.
- [ ] The same bet inside a CSV is `skipped_duplicate` on data row 5, and the import response is 200.
- [ ] `VC-999999` is reported at `meta.errors` key `rows.6.card` with `Card VC-999999 Is Not a Member`, and the command prints that sentence with the row and the column.
- [ ] A bad stake, a bad time, a bad status, and a short row each name the row, the column or the value count, and what to change.
- [ ] `GET /api/play-event-imports` shows the command and the upload, with counts, and no file body.
- [ ] A file the Action rejects (bad header, empty file) leaves a `failed` row and no Play Events. A FormRequest rejection (missing file, wrong extension, oversize) leaves no row.
- [ ] Unknown card and blank card create nothing.
- [ ] `GET /api/play-events?filter[card]=VC-100877` returns two Play Events.
- [ ] Guest and Manager behaviour matches the failure table.
- [ ] `docs/reference/permissions.md`, `docs/reference/openapi.yaml`, `docs/reference/rate-limiting.md`, and `CHANGELOG.md` updated. The stub files `docs/permissions.md` and `docs/openapi.yaml` are left as redirects.
- [ ] `pint`, `phpstan`, and the tests named above pass.
- [ ] Rollback path has been read: four migration steps, reseed `down()` is a no-op.
