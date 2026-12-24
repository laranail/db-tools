# Changelog

All notable changes to `laranail/db-tools` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.1] - 2027-01-05

### Changed

- The package's author address is now the community inbox, `opensource@simtabi.com`.
- The issue form's security link now goes to `security@simtabi.com`, the disclosure address.

## [0.2.0] - 2026-12-15

### Changed -- `laravel/framework` floor raised to 13.46

- `laravel/framework` now requires `^13.46`. Releases from 13.0.0 to 13.45.x are named by security
  advisories published on 2026-11-17, 2026-11-24, 2026-12-02 and 2026-12-09, and Composer's security
  blocking refuses them, so no installation could resolve to them anyway; the constraint now says so.

### Changed -- `CastMoney` takes its `Money` instances from an injectable factory

- New `Casts\Contracts\MoneyFactoryInterface` (`ofMinorUnits`, `ofMajorUnits`,
  `roundToMinorUnits`) with `Casts\BrickMoneyFactory` as the shipped implementation: brick/money
  with half-up rounding, which is exactly what the cast did before. The provider binds it
  `singletonIf`, so an application that binds its own factory first keeps it.
- The cast calls no static `Money::ofMinor()` or `BigDecimal::of()` any more. It takes the factory
  from its second constructor argument, else the container binding, else a plain
  `BrickMoneyFactory` -- so a model's casts keep working in a container where this package's
  provider was never registered. The container is consulted lazily and memoised per cast instance,
  because Eloquent builds a cast from its string arguments before the application is necessarily
  booted.
- **Why**: the money `Context` (two decimals, or four for a crypto balance) and the rounding mode
  are the application's decisions, and a static call is not a decision anyone else can take part
  in. Decorate with `app()->extend(MoneyFactoryInterface::class, ...)` to keep the shipped behaviour
  and change one part of it; `docs/tools/casts.md` has a worked example.
- **No behaviour changes and no signature changes.** `get()` still returns `?Money`, `set()` still
  returns `?int`, every exception type and code is unchanged, and the cast still refuses with
  `MissingOptionalDependencyException` -- before the factory is resolved, so an absent brick/money
  is still reported with the `composer require` to run rather than as a binding failure.
  `moneyIsAvailable()` stays as it was.
- The contract names `Brick\Money\Money` in its signatures on purpose: this is the brick/money
  cast, and typing it as `object` would widen `get()`'s return type and advertise a
  library-agnostic cast that does not exist. `brick/money` is now named in three `src/` files, all
  three of them the money feature, and `OptionalDependencyTest` fails on a fourth.
- `tests/Unit/Casts/MoneyFactoryTest.php` covers all three routes, an Eloquent-constructed cast
  reaching the container binding, decoration changing the stored integer, a container with no
  binding at all, and the ordering of the availability check. Nine breaks proven red.

### Changed -- `brick/money` and `spatie/laravel-sluggable` are suggested, not required

- Both moved out of `require` into `require-dev` plus `suggest`. Each is used by exactly one file --
  `Casts\CastMoney` and `Concerns\HasSlug` -- so requiring them installed money handling and a
  slug package in an application that wanted a schema helper. Nothing is removed: with the package
  installed, both features behave exactly as before.
- `Casts\CastMoney` refuses with `MissingOptionalDependencyException`, which names the
  `composer require` to run, instead of failing with "class not found". The check sits behind an
  overridable `moneyIsAvailable()`, which is how the refusal is tested with the library installed.
- `Concerns\HasSlug` cannot refuse that way: it `use`s spatie's trait, and a trait is resolved when
  the class is compiled, so a model using it without the package fails to load. The trait's docblock
  and `docs/installation.md` say so. Only a model that opts in is affected.
- Neither is replaced by hand. Money in a float, or in an integer whose scale lives somewhere else,
  is the defect `CastMoney` exists to prevent, so the dependency is the feature. And `Str::slug()`
  makes a slug from a string, while the trait generates one on save and appends a numeric suffix
  until it is unique -- not the same job.
- **`ramsey/uuid` and `symfony/uid` stay in `require`, and cost an install nothing**: measured
  2026-12-11 in the installed `laravel/framework`, it requires `ramsey/uuid ^4.7` and
  `symfony/uid ^7.4 || ^8.0` itself -- they are what `Str::uuid()` and `Str::ulid()` return. They are
  declared because this package calls them directly, and `Uuid::uuid1()`, `uuid3()` and `uuid5()`
  have no helper on `Str`. A test asserts the framework still requires both, so if a release drops
  either, the decision gets made again rather than inherited.
- `tests/Unit/Architecture/OptionalDependencyTest.php` holds all of it: neither package in `require`,
  both in `suggest` and `require-dev`, each library confined to its one file (with a positive control
  that the file does use it, so deleting the feature cannot pass), and the cast's refusal naming the
  install command. Four breaks proven red.

### Added

- **`HasSchemaOperations::addMissingColumns()`** adds every column of a set that
  the table does not already have, in one `Schema::table()` call. Four calls to
  `addColumnIfNotExists()` issue four `ALTER TABLE` statements, and on MySQL and
  MariaDB an `ALTER` can copy the whole table, so a four-column addition to a
  large `users` table made four copies of it. The saving is driver-dependent —
  SQLite emits one `ALTER` per added column however they are declared — so the
  test measures the helper against an equivalent single blueprint rather than
  asserting a statement count of one.
- **`HasSchemaOperations::createTableIfMissing()`**, the counterpart of
  `dropTablesIfExist()`: it creates the table when absent and leaves an existing
  one exactly as it is. A package migration that may meet a table the
  application already owns needs this rather than `Schema::create()`.

  Both take the same trailing `?string $connection` as the rest of the trait and
  resolve the schema builder once, so the existence check and the write cannot
  disagree about which connection they mean.

## [0.1.9] - 2026-10-20

### Fixed

- **The README sent vulnerability reports to the community inbox.** It now names
  `security@simtabi.com`, as `SECURITY.md` does, and links the organisation's Code of Conduct
  instead of a file this repository no longer has.
- **The install instructions could not work.** The package is not on Packagist; the README and
  `docs/installation.md` now give the VCS repositories a consumer adds. The requirements list
  matched none of `composer.json`'s constraints, and the README claimed no dependency on other
  Laranail packages while requiring `laranail/package-tools`.
- **A release with no CHANGELOG section was published with a "See CHANGELOG" stub.** The release
  workflow now fails instead.
- The `configuredMorphs()` link in `docs/configuration.md` pointed at an anchor that does not exist.

### Changed

- **Test credentials are generated at run time.** Passwords, secrets and connection-URL passwords
  in the tests come from `TestCredentials` instead of literals, which secret scanning reported as
  leaks. A guard test fails on any literal left behind; deliberate fixed values carry a
  `@credential-literal-exempt` marker and a reason. The `laranail/package-tools` floor is now
  `^0.1.10`, which adds a second check: every purpose passed to `TestCredentials` must be a single
  plain lowercase word, because secret scanning reads a compound purpose as the password itself.
- `docs/configuration.md` documents the `readiness` and `seeding` blocks, and the README indexes
  every guide and reference page.
- CI: `tests.yml` runs with a read-only token; the `security` cache key no longer reads a matrix
  the job does not have.
- The untagged 0.2.0–0.9.0 sections are filed under "Internal history (not published)", after
  `0.1.0`, and the released versions have compare links.

## [0.1.8] - 2026-10-18

### Added

- **`BackupManager::preflight()`** says whether a backup of a connection could run now, without
  dumping: a `BackupPreflight` with `PreflightStatus` `Ready`, `Missing` (the client will not run) or
  `Outdated` (pg_dump older than the server), the binary it would run, both major versions and the
  fix. Drivers opt in through `BackupDriverPreflightInterface`, the manager through
  `BackupManagerPreflightInterface`, so existing implementations of `BackupDriverInterface` and
  `BackupManagerInterface` are unaffected. A missing or old client was otherwise only found when a
  backup ran, which for laranail/db-console is when a drop is refused.

### Changed

- The PostgreSQL driver's check that refuses a pg_dump older than the server now goes through the
  same preflight. Its behaviour and message are unchanged.

- CI: a `backups-tls` job runs the real MySQL and PostgreSQL round trips against servers that refuse
  plaintext (MySQL `require_secure_transport=ON`, PostgreSQL hostssl-only), as restricted users, with
  `verify-full`/`VERIFY_IDENTITY` settings in the connection. It also dumps with a CA that signed
  nothing, which only a dump that verifies the server refuses: mysql's client and libpq default to
  opportunistic TLS, so a passing round trip alone could not show the drivers apply the TLS settings.

## [0.1.7] - 2026-10-17

### Fixed

- **A Postgres server behind an SSH tunnel can be dumped with `sslmode=verify-full`.** A `hostaddr`,
  given as its own key or after the name in `host` (`db.example.com;hostaddr=127.0.0.1`, the form
  PDO accepts and laranail/db-console writes for a tunnelled server), reaches libpq as
  `PGHOSTADDR`. `pg_dump`, `pg_restore` and `psql` dial the forward and still verify the
  certificate against the real name. Before, `--host` got the whole string and the dump failed.
- **MySQL backups and restores use Laravel's `unix_socket`.** The drivers read only `socket`, and
  even then passed it beside `--host`, so the client connected over TCP. A socket now means
  `--protocol=SOCKET --socket=…`, ignoring host and port as PDO does.
- **A MySQL connection described by its socket alone can be backed up.** The config check still
  required `host`, so a socket-only connection was refused before the socket was used. A socket now
  stands in for `host`; `username`, `password` and `database` are still required.

### Changed

- Tests: the suite left 47 empty files in the system temp directory on every run. `tempnam()`
  creates the file it names, and tests appended a suffix to its result and cleaned up only the
  suffixed path. They now take paths from `TestCase::uniqueTempPath()`, the WAL test removes its
  `-wal`/`-shm` sidecars, and `TempFilesAreCleanedTest` rejects the pattern.

## [0.1.6] - 2026-10-17

### Fixed

- **Backups dump the server the application talks to.** `BackupManager` and the MySQL and
  PostgreSQL drivers resolved `host ?? '127.0.0.1'` and ignored `url`, so a connection configured
  through a managed provider's `DB_URL` dumped localhost, or nothing. The config now goes through
  Laravel's `ConfigurationUrlParser` first, so `url` wins and its scheme picks the driver, exactly as
  it does for PDO.
- **TLS reaches the CLI tools.** MySQL: the connection's `Pdo\Mysql::ATTR_SSL_*` options (and an
  explicit `ssl-mode`, as a provider URL carries it) become `--ssl-mode`, `--ssl-ca`, `--ssl-capath`,
  `--ssl-cert`, `--ssl-key` and `--ssl-cipher`; a CA verifies the server identity unless
  `ATTR_SSL_VERIFY_SERVER_CERT` is `false`, and an unrecognised mode throws instead of downgrading.
  MariaDB's client, which has no `--ssl-mode`, gets `--ssl --ssl-verify-server-cert`, or `--ssl
  --skip-ssl-verify-server-cert` for `REQUIRED` (MariaDB 11.4+ verifies by default), and `REQUIRED`
  never hands the MySQL client a CA it would verify against. PostgreSQL:
  `sslmode`, `sslrootcert`, `sslcert` and `sslkey` become `PGSSLMODE`, `PGSSLROOTCERT`, `PGSSLCERT`
  and `PGSSLKEY`.
- **mysqldump takes a dump a managed server accepts back**: `--single-transaction`,
  `--no-tablespaces`, `--triggers`, and `--set-gtid-purged=OFF` when the client supports it.
  Routines and events are opt-in (`backup.mysql.routines`), since a non-SUPER user on a binlogged
  server cannot restore a stored function. MySQL restores strip `DEFINER=` clauses (row data is left
  alone), which a non-SUPER user cannot replay (error 1227); `backup.mysql.strip_definers => false`
  keeps them. **Behaviour change:** restored views and triggers belong to the restoring user.
- **A failed `--help` probe no longer guesses the client.** It used to be cached as "supports
  nothing", which sent a MySQL 8 client MariaDB's `--ssl` and dropped `--set-gtid-purged`; the
  backup now fails with the probe's error.
- **MySQL restores stream the dump** through the client line by line instead of reading the whole
  file into memory.
- **pg_restore restores with `--no-owner --no-privileges --single-transaction --exit-on-error`**,
  so a non-superuser can restore and a failure rolls back instead of leaving a half-restored
  database. The archive itself keeps owners and grants.
- **Dumps and restores were killed after 60 seconds**, Laravel's process default, so a
  production-sized database could not be backed up or restored. They now run under
  `backup.timeout` (env `DB_TOOLS_BACKUP_TIMEOUT`, default 3600 seconds; `0` removes the limit).
- **A plain `.sql` PostgreSQL restore reported success after failed statements.** psql carries on
  past an error and exits 0; it now runs with `--set=ON_ERROR_STOP=1`. **Behaviour change:** a
  restore that used to half-apply and report success now stops at the first error and throws.
- **A pg_dump older than the server is refused before it runs**, naming both versions and
  `backup.binaries.pg_dump`; the server-version probe is bounded (30 seconds,
  `PGCONNECT_TIMEOUT=10`). pg_restore is held to the archive, not the server: an archive from a newer
  pg_dump fails with a message saying so.

### Changed

- The MySQL drivers pass the password through a `0600` `--defaults-extra-file` that is deleted when
  the client exits, instead of `MYSQL_PWD`, which MySQL deprecated and which is readable from the
  process environment.
- CI: the real MySQL and PostgreSQL backup round trips (`tests/Integration/Backup`, group `backups`)
  now run in the `drivers` job with `--fail-on-skipped`, against a connection described by `url`
  alone. Until now their env vars were never set, so they always skipped.

## [0.1.5] - 2026-10-07

### Added

- `Events\DatabaseAvailable` and `Events\SchemaReady`, the counterparts of `DatabaseUnavailable` and
  `SchemaNotReady`. The guard fires `DatabaseAvailable` the first time in a process it finds a
  connection reachable and on every transition back; `SchemaReadiness` fires `SchemaReady` for a
  `ready` report. Both respect `guard.emit_events`.
- `laranail.db-tools.guard.log_reminder_interval` (default `300` seconds, `0` logs every check),
  `guard.log_cache_store` (default `file`; `null` means the application's default store) and `guard.log_unreachable_schema`
  (default `true`).

### Fixed

- **`Console\Concerns\SupportsNamespacedNames` and `Console\Concerns\ReadsOptions` are back, as
  deprecated forwarders** to `Simtabi\Laranail\Package\Tools\Commands\Concerns\SupportsNamespacedNames`
  and `…\ReadsOptions`. 0.1.1 removed them, saying nothing outside this package could be using them.
  That was wrong: consuming applications `use` the db-tools trait in their own commands to register
  `vendor::pkg.command` names, and every such command fatals on load against 0.1.1 to 0.1.4.

### Deprecated

- `Console\Concerns\SupportsNamespacedNames` and `Console\Concerns\ReadsOptions`. Import the
  `laranail/package-tools` traits instead. Removable no earlier than 0.2.0.

### Changed

- **`Listeners\LogDatabaseIssues` logs a change of state, not every check.** It writes one warning
  when a connection becomes unavailable or its schema not ready, one reminder per
  `log_reminder_interval` while that lasts, and one `info` line on recovery. A health check probing
  a dead database every 15 seconds used to write two warnings per probe, about 11,500 lines a day.
  The throttle is held in the cache (`Cache::add` with a TTL, keyed by connection and state) and
  falls back to an in-process guard when the cache store throws, which it does when it is the
  database that is down. The first-line messages are unchanged; reminders read `still unavailable`
  / `still not ready` and carry `since` and `duration_seconds`. The listener no longer throws,
  including when the log sink fails. Set `log_reminder_interval` to `0` for the previous output.
- An unreachable database still logs both the "unavailable" and the "Schema not ready" line at
  onset, as before. Setting `guard.log_unreachable_schema` to `false` drops the schema line, which
  only repeats the first. The default keeps the old behaviour so the log does not change shape on
  upgrade.

## [0.1.4] - 2026-10-05

### Changed

- `laravel/framework ^13.0` is now declared in `require`. `src/` uses `AliasLoader`, `Dispatchable` from `Illuminate\Foundation`, which no `illuminate/*` component ships, so the dependency only arrived through the host application.

## [0.1.3] - 2026-10-05

### Changed

- **`MaintenanceService` dispatches vendor-scoped string events**: `laranail-db-tools.cache.clearing`,
  `laranail-db-tools.cache.cleared`, `laranail-db-tools.logs.clearing` and
  `laranail-db-tools.logs.cleared`, named by constants on the new `Events\MaintenanceEventNames`.
  Event names share one flat registry with the host, so a bare `logs:cleared` can be someone else's.
- `composer.json` no longer declares a `vcs` repository for `laranail/console`. db-tools does not
  require console, and `laranail/package-tools` only suggests it, so nothing resolved through that
  entry (`composer why laranail/console` finds nothing after a fresh update). This matches the
  documented invariant that db-tools needs no `laranail/console`.

### Deprecated

- The bare `cache:clearing`, `cache:cleared`, `logs:clearing` and `logs:cleared` events. Each is still
  dispatched right after its scoped event, until the next minor after 0.1. A listener on a bare
  `logs:*` name gets one `E_USER_DEPRECATED` notice per process; the `cache:*` names never warn,
  because Laravel's own `cache:clear` command dispatches them too.
- The global `DbTools` class alias that package discovery registers for `Facades\DbToolsFacade`.
  It is still registered and still works; import `Simtabi\Laranail\DbTools\DbTools` (or the facade
  class) instead. A bare global alias can be claimed by the application or another package.

## [0.1.2] - 2026-09-26

### Added

- **`laranail.db-tools.foreign_keys.postgres_mode`** (`defer` | `replica`, env
  `DB_TOOLS_POSTGRES_FOREIGN_KEYS`).
  - `withoutForeignKeyChecks()` on PostgreSQL was Laravel's `SET CONSTRAINTS ALL DEFERRED`, which
    relaxes only DEFERRABLE constraints. An ordinary foreign key stayed enforced inside the block,
    unlike on every other driver, and nothing said so.
  - `defer` remains the default and is now documented as exactly that.
  - `replica` really switches foreign keys off, using `session_replication_role`. It also suspends
    ordinary triggers, and needs a superuser or a PostgreSQL 15+ grant; without one it throws rather
    than degrading to `defer`.
  - `Schema\ForeignKeySwitch` is the one implementation behind both
    `DbTools::withoutForeignKeyChecks()` and `ManagesForeignKeyChecks`.

## [0.1.1] - 2026-09-26

### Added

- **`Query\PortableQuery`** registers the query-builder macros `whereLiteralLike()` and
  `whereJsonArrayLiteralLike()`, with `or` variants. User input matches literally through a `!`
  escape character that works on every driver. On PostgreSQL, JSON array elements are matched with
  `json_array_elements_text(col::json)`, because `json` columns cannot reach `jsonb` functions.
- **`Query\ChunkedWriter`** runs `insertOrIgnore()` and `upsert()` in chunks, so a bulk write stays
  under each driver's bind-parameter cap.
- **`DbTools::tableSizes()` and `DbTools::analyzeTables()`** (in `Schema\TableStatistics`) report
  per-table storage and refresh planner statistics on PostgreSQL, MySQL, MariaDB and SQLite.
  `tableSizes()` returns `null` for a missing table and never throws.
- **`DbTools::withoutTriggers()`** (in `Schema\TriggerSuspender`) suspends a table's PostgreSQL row
  triggers around a bulk write. The callback is told whether suspension happened, and the triggers
  are always restored.
- **A `drivers` CI job** runs the `drivers` test group against PostgreSQL 17, MySQL 8.4 and
  MariaDB 11.4, and `tests/TestCase.php` honours `DB_CONNECTION`. Until now the suite ran on SQLite
  only, which cannot prove a dialect right.

### Fixed

- **`tests.yml` no longer skips a markdown-only pull request.** The `pest`
  contexts it produces are required by branch protection, and
  `paths-ignore: ['**.md']` meant a docs-only change never produced them.

  A required check that never reports does not fail a pull request -- it blocks
  it indefinitely while every check that *did* run shows green, which is why
  this presented as "mergeable but blocked" rather than as a failure. The filter
  is gone and the reason it must not come back is now a comment in the workflow.

- **The independence invariant in `docs/architecture.md` and `CONTRIBUTING.md` was
  describing a package that no longer existed.** Both asserted that `require` held
  no `laranail/*` entry; 0.9.0 put `laranail/package-tools` there and made the
  provider extend `PackageServiceProvider`, and neither document was updated. The
  local `SupportsNamespacedNames` cited that invariant as its reason to exist, and
  the shared naming-conformance docblock — copied verbatim into four packages —
  repeated the claim family-wide. Replaced with the dependency posture as it
  actually is, and with the reasoning that is still worth applying.

- `CONTRIBUTING.md` stated a PHP `^8.3` floor; the manifest has required
  `^8.4.1 || ^8.5` since the package-tools dependency landed.

### Changed

- **`Console\Concerns\ReadsOptions` moved to `laranail/package-tools`**, as
  `Commands\Concerns\ReadsOptions`. It was the only copy of it in the family and
  nothing else could reach it; it is not database-specific, so it moved out.

  It went to `package-tools` rather than to `laranail/console`, where command
  concerns otherwise live, because this package already required package-tools
  — so **the manifest is unchanged by this release**. Console would have been a
  second Laranail dependency, and its `require` is not a subset of
  package-tools', so it would have added real weight for every consumer of this
  package in exchange for three accessors.

- **The two Artisan commands extend `laranail/package-tools`' command base**
  rather than Laravel's directly. That base carries both concerns —
  `SupportsNamespacedNames` and `ReadsOptions` — so the commands declare
  neither: the local `Console\Concerns\SupportsNamespacedNames` is gone, and
  the option accessors arrive through the base rather than through a `use`.

### Removed

- **`Simtabi\Laranail\DbTools\Console\Concerns\ReadsOptions`** — moved to
  `Simtabi\Laranail\Package\Tools\Commands\Concerns\ReadsOptions`.
- **`Simtabi\Laranail\DbTools\Console\Concerns\SupportsNamespacedNames`** — use
  `Simtabi\Laranail\Package\Tools\Commands\Concerns\SupportsNamespacedNames`,
  or extend that package's command base, which applies it.

  Both were `protected`/internal concerns on `final` commands, so nothing outside
  this package could have been using them; they are listed for completeness.

## [0.1.0] - 2026-07-11

Initial public release.

## Internal history (not published)

These were tagged during development, before the line was reset to `0.1.x`, and the tags have
since been withdrawn. None of them is installable; the work they describe ships inside the `0.1.x`
releases above. They are kept for provenance.

## v0.9.0 - 2026-08-26

Built on `laranail/package-tools` rather than beside it.

### Changed

- **Breaking.** Publish tags are vendor-scoped:

  | Before | After |
  |---|---|
  | `db-tools-config` | `laranail::db-tools-config` |
  | `db-tools-migrations` | `laranail::db-tools-migrations` |

  `vendor:publish --tag=db-tools-config` becomes
  `vendor:publish --tag=laranail::db-tools-config`. The bare names were a defect: Laravel keeps
  publish tags in a flat global map, so a second package claiming `db-tools-config` would not
  collide loudly — it would silently replace this one, and the damage would surface as the wrong
  file published.

  **Destinations and the config key are unchanged.** `config/db-tools.php` still merges under
  `laranail.db-tools` and still publishes to `config_path('laranail/db-tools.php')`, so an
  application that already published its config needs no migration beyond the tag name.

- `DbToolsServiceProvider` extends `PackageServiceProvider`. Config registration, the config publish
  and command registration are now declared in `configurePackage()` instead of hand-wired; the
  hand-written `__DIR__ . '/../../…'` paths are gone, replaced by `packagePath()`, which resolves by
  reflection and so cannot drift when the file moves. Everything specific to this package — the
  container bindings, the destructive-command guard, the schema-readiness middleware, the Blueprint
  macros — is untouched, moved to the base's `packageRegistered()` and `packageBooted()` hooks.

### Added

- `laranail/package-tools ^0.1` as a dependency, with `vcs` repository entries for it and for
  `laranail/console`, which arrives through it. Composer ignores a dependency's own `repositories`,
  so the root has to declare the whole transitive `laranail/*` closure.

  This adds nothing to any real dependency graph: all six packages that require `laranail/db-tools`
  already require `laranail/package-tools` directly. The PHP floor is unchanged — `^8.4.1 || ^8.5`
  either way.

- `tests/Integration/NamingConventionTest.php`, asserting the config key, publish tags, publish
  destination and command names against the **live registries** on a booted application rather than
  by reading the provider. Grepping proves how a registration was written, not what the framework
  ended up holding.

## v0.8.0 - 2026-08-14

The database scaffolding every consumer was re-inventing, taken into the package
that should have held it. Nothing here is a rewrite: it is a consuming
application's hand-rolled migration and seeder bases, generalised, plus the
coverage gap they all shared.

### Added

- **`Migrations\BaseMigration`** — declare `tables()` in creation order and get
  `down()` for free, dropping in reverse so dependent tables go before their
  parents. Deliberately ships no column helpers: larastan derives model property
  types by parsing migration files for `Schema::create` calls, so a column added
  from a shared helper is invisible to that parse and every model gains an
  "access to an undefined property" error for it.

  The connection is **pinned, not inherited** — `down()` reads
  `Migration::$connection`, the same property the framework uses to decide where
  the migration runs, so a rollback drops from where `up()` created rather than
  from whatever connection happened to be default at the time.

- **`Migrations\ReversalPolicy`** — decides whether this installation may have
  its schema dropped, by environment rather than per migration. The question is
  never "is this migration reversible" (they all are) but "is this a database
  where losing everything is acceptable". `laranail.db-tools.migrations
  .reversible_environments` (default `local`/`development`/`dev`/`testing`) and
  the `DB_TOOLS_ALLOW_ROLLBACK` override, read through `config()` and never
  `env()` — `config:cache` is routine on exactly the servers where this guard
  matters, and `env()` returns null once configuration is cached, which would
  shut the escape hatch for the one operator who needs it.

- **`Migrations\GuardsDestructiveCommands`** — the coverage gap. A `down()`
  guard sees `migrate:rollback` and `migrate:reset`, both of which reach
  `Migrator::runDown()`. It cannot see `migrate:fresh` or `db:wipe`, which go
  straight to the schema builder and drop every table without running any
  migration's `down()` — including the migrations that do not extend a base
  class at all. This listener applies the same policy to those two on
  `CommandStarting`, honouring `--force` because nobody types that by accident.
  Registered automatically; `laranail.db-tools.migrations
  .guard_destructive_commands` turns it off.

- **`Seeding\BaseSeeder`** with `upsert()` / `upsertAll()` / `blockedInProduction()`
  / `refuseInProduction()`. `blockedInProduction()` is not a convenience: demo
  seeders write fixtures that must never reach a production installation —
  published passwords, and in one real case a published TOTP secret enrolled
  against staff accounts able to suspend or delete any customer.

- **`Seeding\UpsertResult`** — `upsertAll()` returns created/updated/unchanged
  counts. The version this generalises documented "number of rows written" and
  returned `count($rows)`: the same number on every run whether it wrote
  anything or not, so a seeder reported "40 roles" on its fortieth idempotent
  re-run. A row missing its identity column now throws rather than being
  inserted afresh each time.

- **`Seeding\Concerns\InteractsWithSeederOutput`** — `console()` and `tell()`.
  `Seeder::$command` is an **uninitialised typed property** outside console
  runs, and `?->` does not guard one, so `$this->command?->info(…)` throws under
  `$this->seed()` in a test. `ReflectionProperty::isInitialized()` asks the
  question that is actually being asked. `tell()`'s method name is checked
  against a whitelist instead of being dispatched dynamically.

- **`Seeding\Concerns\InteractsWithSeedFiles`**, relocated from
  `laranail/package-tools`. It is application seeder tooling that had landed in
  the package-authoring package; it had no external consumers, so the correction
  is free now and expensive later.

### Changed

- `laranail/package-tools` no longer ships `InteractsWithSeedFiles`. Anything
  importing it moves to
  `Simtabi\Laranail\DbTools\Seeding\Concerns\InteractsWithSeedFiles`.

## v0.7.0 - 2026-07-28

A correctness sweep over the whole package, plus a structural fix for the bug
class behind it. Most entries here are cases where the code returned a
plausible wrong answer rather than failing, so an upgrade may surface work that
was silently not happening.

### Fixed

- **`laranail::db-tools.db clean` no longer half-empties a database.** It
  truncated in a bare loop with no foreign-key handling and no transaction, so
  `--tables=users,posts` with a `posts.user_id` constraint failed partway on
  MySQL — and on PostgreSQL without `CASCADE` — after already emptying every
  table before the one that threw. Constraints are now disabled for the whole
  run and the run is wrapped in a transaction, so table order stops mattering,
  including for circular references.
- **`clean` will not truncate the migration ledger.** There was no exclusion
  list at all, so `--tables=migrations` stranded the schema at an unknown
  version, and the confirmation prompt was no guard — `--force` removes it, and
  `--force` is what CI uses. `laranail.db-tools.clean.protected_tables` (default
  `['migrations']`) is refused before the prompt.

- **`Casts\CastMoney` no longer truncates a fractional stored value.** `get()`
  did `(int) $value`, so a `DECIMAL` column — or a driver handing back strings —
  lost the fraction: `'1050.7'` became `1050`. It rounds half-up now, matching
  the rounding on the way in, so a write-then-read round trip is idempotent.
- **`CastMoney`'s two `set()` branches now round identically.** The `Money`
  branch called `getMinorAmount()->toInt()` with no rounding mode, so a Money
  built with a custom context threw `RoundingNecessaryException` while the
  numerically identical string silently rounded half-up. Same input, two
  outcomes.
- **`CastMoney::serialize()` resolves the currency the same way `get()` does.**
  Its defensive raw-value branch fell back to the global default currency,
  which under a per-row currency is the wrong answer.

### Added

- **`CastMoney` per-row currency: `CastMoney::class.':@currency'`.** Points the
  cast at a sibling column instead of a fixed code, for multi-currency tables
  where an amount means nothing without the row that carries it. The column may
  hold a plain code or a backed enum.

  The mode is deliberately strict — an unloaded column, an empty column, or a
  `Money` whose currency contradicts the row's all throw
  `Exceptions\MoneyCurrencyException` rather than substituting a default.
  Falling back to `USD` would read a KES balance back as dollars and write it
  back that way on the next save; silent, and unrecoverable once it spreads.

  One ordering constraint comes with it: assigning a bare number before the
  currency column is set throws (code 2105), because converting major units to
  minor needs the currency's scale — 2 for USD, 0 for JPY, 3 for KWD. Assign
  the currency first, or assign a `Money`, which carries its own. A loaded row
  already has its currency and needs no particular order. See
  [docs/tools/casts.md](docs/tools/casts.md#per-row-currency).

- **`Exceptions\MoneyCurrencyException`** (codes 2101-2105) for the five ways a
  money currency can be unresolvable or contradictory.

- **`Services\CleanDatabaseService`** (+ `CleanDatabaseServiceInterface`,
  `CleanDatabaseResult`, `Exceptions\CleanDatabaseException`) — truncation as a
  service rather than a loop inside a command. `truncate()` for an explicit
  list, `truncateAll(except: [...])` for everything else. The CLI's `clean`
  action delegates to it. See
  [docs/tools/services.md](docs/tools/services.md#cleandatabaseservice).

- **`laranail.db-tools.clean.protected_tables`** config key.

- **`laranail.db-tools.schema.blueprint_macros`** — installs `BlueprintMacros`
  so its `id()` / `foreignId()` / `morphs()` / `nullableMorphs()` overrides
  actually run. Off by default: it changes the column type every `id()` in the
  application produces.

  `BlueprintMacros` was inert. It was documented as "wire it into a custom
  schema builder", which no application did, so nothing installed it — the
  overrides never ran and `registerDriverSetup()` was unreachable outside a docs
  example. The flag binds it over `Illuminate\Database\Schema\Blueprint` in the
  container, which is the seam Laravel's schema builder resolves every blueprint
  through. `Schema::blueprintResolver()` is not used:
  `Connection::getSchemaBuilder()` returns a new builder per call, so a resolver
  set on one instance is lost on the next.

  `registerDriverSetup()` callbacks now run **once per connection** rather than
  once per blueprint — a migration touching forty tables should not issue the
  same `SET SESSION` forty times. `BlueprintMacros::flushDriverSetupState()`
  resets that after a reconnect.

- **Five inheritance traits under `Concerns\`** — `HasMergedFillable`,
  `HasMergedHidden`, `HasMergedCasts`, `HasDefaultAttributes`, and the
  `HasExtendedModel` aggregate over all four. They let a subclass *extend* an
  inherited `$fillable` / `$hidden` / `$casts` / `$attributes` declaration by
  declaring only its additions (`additionalFillable()`, `additionalHidden()`,
  `additionalCasts()`, `additionalAttributes()`), instead of redeclaring the
  property and silently dropping whatever the parent put there. See
  [docs/tools/traits.md](docs/tools/traits.md#inheritance-traits).

  Two details are load-bearing and differ from the obvious implementation:

  - `HasMergedCasts` hooks `getCasts()`, not `casts()`. A trait method loses to
    a method declared in the class body with no error, so a base model
    declaring the idiomatic `protected function casts(): array` would shadow a
    trait-provided `casts()` and every subclass's `additionalCasts()` would
    never be consulted — the columns would just stop being cast.
  - `HasDefaultAttributes` applies defaults in the constructor-time trait
    initializer, not by overriding `getAttributes()`. `getAttributes()` backs
    `syncOriginal()`, `getAttributesForInsert()`, `replicate()` and
    `attributesToArray()`; injecting defaults there makes a stored `NULL` read
    back as the default *and* be written back to the database as the default on
    the next save, and invents values for columns a partial `select()` never
    loaded.

- **`Support\ConnectionContext`** — the single place that answers "which
  connection is this, and how is it configured". It replaces eight duplicated
  null-connection normalisations in four spellings with three different
  sentinels, plus ten redundant resolution ternaries. Both recent
  wrong-connection bugs were instances of that duplication.
- **`Support\SchemaColumnCache`** — one process-wide memo for column lookups,
  deliberately a class rather than a trait static, because a static declared in
  a trait is copied into every using class and a "clear everything" on the
  trait would only clear one copy.
- `Console\Concerns\ReadsOptions` — normalises `--flag=` (empty string) to
  `null`, so a bare `--connection=` no longer forks caches keyed on the
  resolved connection.
- `HasSchemaInspection::schemaColumns()` / `hasSchemaColumn()` instance
  accessors, for when the connection is set per instance (tenancy, a read
  replica, `setConnection()`), and `clearAllSchemaCaches()`.
- `HasArchiver::usesArchiving()`, `HasSoftDeletesWithUndo::getRestoredAtColumn()`.
- `db-tools.files.import_base` config key.
- `?string $connection` on `DbTools::withoutForeignKeyChecks()` and
  `InteractsWithDatabaseFile` (restoring into the wrong database is
  destructive).

### Changed — breaking

- **`Schema\Concerns\HasSchemaOperations`: all five methods gain a trailing
  `?string $connection = null`.** Call sites are unaffected. A class
  **overriding** any of these protected methods fatals with "Declaration must
  be compatible" until it adopts the new signature.
- **`Concerns\HasArchiver::runArchive()` returns `int`** (rows matched) instead
  of `void`.
- **`Services\DatabaseService::setMorphClassNames()` no longer writes
  `config('app.aliases')`.** It registers a morph map. Anything relying on the
  old side effect must set the alias itself.
- **`Schema\Concerns\HasSchemaInspection::clearSchemaCache()` no longer
  cascades to subclasses.** That cascade was the bug. Use the new
  `clearAllSchemaCaches()` where the blanket behaviour is wanted.
- **`HasSlug` no longer declares `$slugSrcInputName` / `$slugDestColumnName`,
  and `HasArchiver` no longer declares `$archives`.** Code reading those
  properties off a model that does not declare them must use the resolvers —
  `getSlugSrcInputName()`, `getSlugDestColumnName()`, `usesArchiving()` — which
  return the documented defaults. See *Fixed* for why.
- **A destructive CLI action skipped for want of a terminal now exits non-zero.**
  An interactive "no" still exits `0`. Add `--force` to keep the previous
  behaviour in a non-interactive run.
- **`Models\BaseModel::reload()` throws `ModelNotFoundException`** when the row
  is gone, instead of silently keeping stale attributes.
- **`hasTable()` / `hasColumn()` / `hasColumns()` on
  `Schema\DatabaseSchemaInspector` rethrow** when the connection cannot be
  opened, instead of answering `false`.

### Fixed — silent data loss or wrong data

- **`HasSlug`'s documented configuration was a fatal error.** All three of
  `$slugSrcInputName`, `$slugDestColumnName` and `$archives` are documented as
  model-level properties, and `docs/tools/traits.md`'s primary example declared
  one. PHP forbids redeclaring a trait property with a different value, so
  copying the documented form produced *"define the same property … the
  definition differs and is considered incompatible"*. The traits no longer
  declare them.
- **`HasSlug::slugExists()` / `bySlug()` ignored the configured slug column**,
  defaulting to a literal `slug`. A model storing its slug elsewhere queried a
  column that does not exist, or — on a table that also carries a `slug` column
  — quietly answered about the wrong one.
- **`$uuidVersion` / `$uuidString` were read by nothing.** Every model got a
  random v4 no matter what it declared, so a model configured for v5 — whose
  point is that the same name yields the same id — got a fresh value each time
  and "idempotent" re-imports inserted duplicates instead of colliding on the
  unique index. Versions 1, 3, 4 and 5 are now honoured, with an overridable
  `uuidNamespace()`. A v3/v5 model with no `$uuidString` throws rather than
  falling back to random.
- **`setMorphClassNames()` had no effect on morph types.** It wrote the
  container's class-alias list, which the facade loader reads and polymorphic
  relations never consult; rows kept storing fully-qualified class names.
- **`$archives` was read by nothing**, so the documented archiving opt-out did
  not work and archived rows were hidden regardless.
- **`AuditObserver` stamped `deleted_by` through a scoped query.** Where the
  model's own global scope hid the row the update matched nothing, and the
  attribute was then marked clean regardless — so `deleted_by` stayed `NULL`
  permanently, with nothing reported.
- **`HasArchiver::archive()` reported success for a row that no longer
  existed**, firing the `archived` event and stamping an attribute for a row it
  never touched. `unArchive()` had none of `archive()`'s `exists` guard and set
  `exists = true` unconditionally, issuing an UPDATE for a row that is not
  there.
- **`HasThreadedParentChildrenRecords` leaked across the thread scope.** The
  scope applied to the root query but not to the eager-loaded descendants, and
  `children()` matched on the parent key alone, so a row belonging to another
  thread was pulled into the tree. Where the scope column stands in for a
  tenant, that is a cross-tenant read.
- **`HasSchemaInspection` answered for the wrong class and the wrong
  connection.** Its cache was a pair of trait statics written through `self::`,
  and a static declared in a trait is shared down the inheritance chain — so
  whichever class was asked first populated it for the whole hierarchy and a
  `Comment extends Post` reported `posts`' columns. The connection was never
  part of the key either.
- **`HasSchemaOperations` and the `dropColumnIfExists` / `dropForeignIfExists`
  macros read the default connection**, so a migration against a second
  database made its keep-or-drop decision from a different database than the
  one it modified. `dropForeignIfExists()` also guarded with
  `hasColumn($table, $index)`, so a conventional constraint name such as
  `posts_user_id_foreign` matched nothing and the macro silently dropped no key
  while reporting success.
- **`morphs()` / `nullableMorphs()` dropped `$after` on the UUID and ULID
  paths** — the id types this package exists to support — so morph columns
  configured for a position were appended instead.
- **`HasJsonColumnAccessors` decoded only in `getAttribute()`.** `toArray()`
  does not go through it, so anything serialising the model — API resources,
  queued payloads, `toJson()` — shipped a double-encoded field.
- **`HasSoftDeletesWithUndo`'s restore stamp flushed the whole model.** It is
  documented as writing one column but called `saveQuietly()`, so an unrelated
  in-memory edit was persisted on restore with no event firing. It also ran
  unguarded after the restore had committed, so a table without the column
  restored the row and then threw.
- **`DatabaseService::modifyTimestamps()` left `$model->timestamps` off**, so
  the instance stopped maintaining `updated_at` for the rest of the request —
  including when the save threw.
- **`generateRelationshipSyncData()` dropped every falsy value.** Pivot columns
  set to `0`, `false` or `''` vanished and fell back to the column default.
  Only `null` is dropped now.
- **`LoadsAggregatesIfMissing` raised a `TypeError`** on the constrained
  `['relation' => closure]` form that `loadCount()` / `loadAggregate()` accept
  and that these methods pass straight through.
- **`Models\DatabaseSession::user()` fatalled.** It fell back to
  `Model::class`, which is abstract, so the relation raised "Cannot instantiate
  abstract class" instead of naming what was missing. `usingUserModel()` also
  set a plain property that `newFromBuilder()` discarded, so the setting never
  reached hydrated rows.
- **`Files\DatabaseFileService::handleImport()` had no traversal protection**
  despite the docblock claiming it. `realpath()` canonicalises a path rather
  than rejecting it, so any readable file was importable. Imports are now
  confined to `db-tools.files.import_base` (default `storage_path('app')`;
  `null` restores the old behaviour).
- **`makeTempFile()` discarded `rename()`'s result**, so a failure returned a
  path that had never been exclusively created.

### Fixed — misleading diagnostics

- **A verification run against an unreachable database reported
  `connected: true` with every table missing**, sending the operator to run
  migrations when the connection was the problem. `hasTable()` / `hasColumn()`
  now distinguish an absent table from an unreachable database.
- **`--dry-run` printed nothing in CI.** It was checked *after* the destructive
  confirmation, so a non-interactive dry run hit the "re-run with `--force`"
  skip and exited `0` without saying what it would have done. A dry run
  destroys nothing and no longer asks.
- **A non-interactive skip exited `0`**, so
  `db-tools restore --path=dump.sql && ./deploy.sh` deployed against a database
  that was never restored.
- **`getTableCount()` counted views as tables** on MySQL/MariaDB and
  PostgreSQL, disagreeing with `getTables()`, and read a hardcoded
  `database.connections.pgsql.schema` — so counting a connection named anything
  else read the wrong schema, or silently fell back to `public` when no
  connection was literally named `pgsql`.
- **`BaseModel::reload()` read through global scopes**, so a row that had
  stopped matching one was not found and the method kept the stale in-memory
  values while reporting success. It also never called `syncOriginal()`, so
  `isModified()` reported unsaved changes on a model just read from the
  database.

### Performance

- **`HasUuid` ran a schema introspection query on every insert**, so a bulk
  import of 10,000 rows issued 10,000 of them. The lookup is memoised per
  connection, table and column; call `HasUuid::flushColumnCache()` after
  changing the schema in-process.

### Internal

- `tests/Unit/Architecture/FacadeSeamTest` fails on any `DB::`/`Schema::`
  facade call or `database.default` / `database.connections` literal outside
  the seam. Both baselines are **empty**, so a reintroduction fails
  immediately.
- `tests/Unit/Architecture/DocumentedExamplesTest` loads every documented model
  example in a subprocess and fails if it does not compose. This is what found
  the `HasSlug` fatal above.
- Test suite 254 → 381.

### Not done

- `$devEnvironments` and `$enableUuidTesting` on `HasUuidOptions` have
  resolvers and a documented table row, but neither the code nor the docs ever
  stated what they should do. Implementing them would mean inventing a
  contract, so they remain unread and are now documented as such. Use the
  `generateUuidUsing()` hook for test-time UUIDs.
- The audit claim that `makeTempFile()` leaves a world-readable dump in `/tmp`
  **did not reproduce** — `rename()` preserves the `0600` mode. An explicit
  `chmod` was kept as defence in depth and the test is labelled a regression
  guard rather than a fix, since it passes against the old code too.

## v0.6.0 - 2026-07-28

### Added
- **`EnsureSchemaIsReady` HTTP middleware.** On an instance whose database is not fully migrated
  (a restored-but-unmigrated dump, a half-run migration), it lets the request through but stamps
  advisory `X-Schema-Status`/`X-Schema-Message` headers so a bare 500 doesn't hide the cause; when
  the schema is ready it is a single cheap, cached check. It delegates to `DbTools::schemaReport()`,
  so it honours `laranail.db-tools.readiness.required_tables`.
- **Auto-registration.** When `laranail.db-tools.readiness.middleware.enabled` (default `true`), the
  service provider pushes the middleware onto the HTTP kernel's **global** stack (not the web/api
  route groups) so it survives on both the slim and the traditional kernel — a traditional kernel
  rebuilds its route groups per request and would otherwise drop a boot-time group append. A
  `db-tools.schema-ready` route-middleware alias is always registered for manual use.
- New config block `laranail.db-tools.readiness.middleware` (`enabled`, `cache_store` [default `file`,
  deliberately DB-independent], `cache_key`, `cache_ttl`, `header_status`, `header_message`).

### Note for consumers
- On upgrade, the readiness middleware is added to every HTTP request by default. It never blocks a
  request and is cheap; disable with `laranail.db-tools.readiness.middleware.enabled = false` if you
  do not want it. Apps that registered their own copy should drop it and rely on the package's.

## v0.5.2 - 2026-07-28

### Fixed
- **`extra.branch-alias` was stale, and `^0.4` consumers may have received 0.5.x code.** The
  alias still read `dev-main => 0.4.x-dev` after 0.5.0 and 0.5.1 shipped, so `main`
  advertised itself to Composer as `0.4.x-dev`. Because `0.4.x-dev` sorts above the `v0.4.2`
  tag, any consumer whose constraint allows `^0.4` and whose root project permits dev
  stability could resolve `main` — and receive 0.5.0's breaking
  `SchemaReadinessInterface::flush()` addition with no major-version signal. The alias now
  reads `0.5.x-dev`.

  **If you require this package as `^0.4`, check your lock file for a `dev-main` entry.** If
  there is one you are already running 0.5.x: move the constraint to `^0.5` and re-resolve,
  or pin to `0.4.2` if you implement `SchemaReadinessInterface` yourself.
- **SQL restore is now atomic on a non-default connection.** `transactionOrFail()` opened
  its transaction on the default connection via the `DB` facade while `SqlFileRestorer`
  executed the statements on `DB::connection($connection)`. For any non-default connection
  the statements therefore ran outside a transaction entirely: a failing restore left the
  already-applied statements committed, and the rollback undid an empty transaction on a
  different connection. `ManagesTransactions` methods now take an optional `$connection`
  and resolve it, and the restorer passes its own through.
- **SQL restore no longer corrupts values containing comment markers.**
  `SqlFileRestorer` stripped comments with a regex pre-pass before its string-aware scan,
  so `--` or `/* */` *inside a string literal* was treated as a comment. A value containing
  `--` lost the rest of the line including its closing quote and delimiter, merging the row
  with the next one; a value containing `/* */` had that span silently removed while
  leaving valid SQL, so the restore succeeded and wrote the wrong data with no error.
  Comment handling now happens inside the scan, where string and dollar-quote state is
  known. An unterminated block comment is also no longer emitted as a bogus statement.
- `Pagination::paginateQuery()` clamps `perPage` and `page` to at least 1, matching its
  sibling `paginate()`. Both values routinely come from request input, and unclamped a
  `perPage` of 0 reached `LengthAwarePaginator`'s `ceil($total / $perPage)` as a raw
  `DivisionByZeroError`, while a `page` of 0 produced a negative SQL offset.
- CI: floor `rector/rector` at `^2.5.8`. Rector 2.5.2–2.5.7 read
  `PHPStan\Parser\RichParser::$container` via `PrivatesAccessor` while declaring
  `phpstan/phpstan: ^2.2.2`. PHPStan 2.2.6 removed that property (it became `nodeVisitors`),
  so any resolution inside Rector's own declared range picked an incompatible pair and
  fatalled with `MissingPrivatePropertyException` instead of reporting findings. Rector
  2.5.8 both fixed the access and tightened its constraint to `^2.2.6`.

  Reproduced and bounded before pinning:

  | rector | phpstan | result |
  |---|---|---|
  | 2.5.7 | 2.2.5 | pass |
  | 2.5.7 | 2.2.6 | **fatal** |
  | 2.5.8 | 2.2.6 | pass |

  Since the package ships no `composer.lock`, CI resolved this pair on 2026-07-27 and the
  static-analysis job died; the same commit was green days later once 2.5.8 shipped. The
  floor makes the known-bad window unreachable — `--prefer-lowest` now resolves 2.5.8 +
  2.2.6. It cannot prevent a *future* upstream regression of the same shape; the resolved
  version logging added alongside is what makes the next one diagnosable.

### Added
- `.scripts/check-branch-alias.sh` plus two CI gates that make the alias defect above
  unrepeatable. The release workflow asserts the alias minor equals the tag being released,
  before anything is built or published; static analysis asserts on `main` that the alias has
  not fallen behind the newest tag. The drift check deliberately permits the alias to run
  *ahead* of the last tag — that is the normal state while a new minor is in development.

### Changed
- CI: Rector runs as its own job, independent of Pint/PHPStan, so a toolchain fatal in one
  analyser no longer buries the others' verdicts. Resolved analyser versions are logged
  before each run.
- `php` constraint `^8.4 || ^8.5` → `^8.4.1 || ^8.5`, matching the other laranail packages
  and the floor `symfony/uid` already imposes transitively. No code change — the declared
  range now states what was already true.

## v0.5.1 - 2026-07-28

### Changed
- `brick/money` now allows `^0.13 || ^0.14` (was `^0.13`). The cast uses only
  `Money::of()`, `Money::ofMinor()`, `getAmount()` and `getCurrency()`, which are unchanged
  across the two lines. Widening rather than moving the constraint means the package does
  not force a `brick/money` upgrade on applications that pin `^0.13` for other reasons —
  and because the CI matrix runs both `--prefer-lowest` and `--prefer-stable`, both ends of
  the range stay continuously tested rather than assumed.

### Fixed
- CI: `actions/checkout` 7.0.0 → 7.0.1 and `softprops/action-gh-release` 3.0.1 → 3.0.2,
  both SHA-pinned.

## v0.5.0 - 2026-07-28

### Fixed
- **The availability probe no longer leaks its connect timeout into application config.**
  `DatabaseConnectionTester::probe()` overlaid a short connect timeout onto
  `database.connections.{name}` and never restored it, so any later rebuild of that
  connection (`DB::purge()`, a reconnect, a recycled worker) silently re-applied the
  probe's timeout as if it had been configured. The overlay is now restored in a
  `finally`; the connection opened by the probe still gets the bounded timeout.
- **`sqlsrv` connect timeouts use `login_timeout`, not `PDO::ATTR_TIMEOUT`.** On SQL Server
  `ATTR_TIMEOUT` is the *query* timeout, so the probe was capping every subsequent query on
  the connection it opened — and that connection is reused — at the probe timeout
  (2s by default). `pgsql` likewise now sets only the `connect_timeout` DSN parameter.
- **`DatabaseGuard` no longer probes the default connection twice.** `isAvailable(null)` and
  `isAvailable('mysql')` address the same connection but were memoized under separate keys,
  so the default connection was probed once per form and `flush('mysql')` left the
  `null`-keyed entry stale. Both now resolve to the configured default name.
- **`DatabaseUnavailable` fires on the transition into unavailability, not on every check.**
  With `guard.memoize` disabled a sustained outage emitted one event per call — an event
  storm exactly when the system is already unhealthy. A `flush()` re-arms the announcement.
- **`DatabaseGuard::resolve()` honours `guard.memoize` / `guard.emit_events`.** The
  self-bootstrapped guard hardcoded the constructor defaults, so it behaved differently from
  the one the service provider builds.
- **A `suspend()` applied before the provider registers is no longer discarded.** The
  provider now binds the guard with `singletonIf`, so it keeps an instance already created
  by a static entry point instead of replacing it (and its state) mid-boot.
- **The `DbTools` alias registration guard was inverted.** `if (class_exists('DbTools'))`
  registered the alias only when it was already resolvable — a no-op — and skipped it
  otherwise. It now registers when the name is free, and targets `DbToolsFacade` to match
  `composer.json`'s `extra.laravel.aliases`.

### Added
- `SchemaReadinessInterface::flush(?string $connection = null)` — drop memoized readiness
  reports and the underlying availability memo. Reports were memoized for the lifetime of
  the instance, which assumes a short-lived process; in Octane, a queue worker, or after
  running migrations in-process, a stale "not migrated" report was returned indefinitely.

### Changed
- **Breaking (interface):** `SchemaReadinessInterface` gains `flush()`. Implementors outside
  this package must add it. No change for callers of the shipped `SchemaReadiness`.

## v0.4.2 - 2026-07-24

### Fixed
- The availability probe opens exactly one connection and reuses it: no `DB::purge()` (which
  would close a live PDO and wipe a `:memory:` SQLite database) and no cloned connection.
  A healthy check now costs a single connection rather than two.

## v0.4.1 - 2026-07-24

### Fixed
- The availability probe reuses the real connection instead of registering a throwaway
  `__db_tools_probe__` connection in config.

## v0.4.0 - 2026-07-23

### Changed
- **Breaking:** package configuration is namespaced under `laranail.db-tools`. Read every
  value as `config('laranail.db-tools.*')` (was `config('db-tools.*')`), and the published
  file now lands at `config/laranail/db-tools.php`. Laravel loads nested config directories,
  so the published file resolves under the same key the provider merges to.

  **Upgrading from ≤ 0.3:** update your `config('db-tools.*')` calls to
  `config('laranail.db-tools.*')`, and move any published `config/db-tools.php` to
  `config/laranail/db-tools.php`. See [docs/configuration.md](docs/configuration.md).

## v0.3.0 - 2026-07-23

### Added
- **Boot-safety layer.** `suspend()` / `resume()` / `isSuspended()` on the availability
  guard for the window before a database exists (installers, first boot), a fast-fail
  connection probe bounded by `guard.probe_timeout` so an unreachable or blackholed host
  fails in seconds rather than the driver default (~30s), and `whenTable()`.
- **Schema readiness.** `SchemaReadiness` + `SchemaReadinessInterface`,
  `SchemaReadinessReport` and the `SchemaStatus` enum (`down` | `empty` | `pending` |
  `ready`), reporting whether a connection is reachable, migrated, and has the tables an app
  requires — without throwing when it is not.
- **`BootWithoutDatabase::degradeToFilesystem()`** — swap database-backed session/cache/queue
  drivers to filesystem/sync equivalents for the current process so an app can boot before
  its schema exists. Config-driven and non-destructive: nothing is written to `.env`, and
  each entry only fires when the live value matches.
- **Events + listener.** `DatabaseUnavailable` and `SchemaNotReady`, dispatched through
  `SafeEvent` (best-effort: no dispatcher, or a throwing listener, can break a probe), with
  an opt-out `LogDatabaseIssues` listener wired by `guard.log_events`.
- **`laranail::db-tools.health` command** — prints the readiness report for a connection,
  with `--connection`, `--tables` and `--strict` (non-zero exit unless fully ready).
- Config: `guard.probe_timeout`, `guard.emit_events`, `guard.log_events`,
  `readiness.required_tables`, `boot_without_database.drivers`.

## v0.2.0 - 2026-07-22

### Added
- **Availability guard** (`src/Guard/`): a boot-safe `DatabaseGuard` implementing
  `DatabaseAvailabilityInterface` — `isAvailable()`, connectivity-guarded `hasTable()` (never
  throws), `whenAvailable()`, `flush()`, runtime-swappable `probeUsing()`, `Macroable`, and static
  self-bootstrapping `resolve()`/`reachable()`/`tableExists()`. Layered on the existing
  `DatabaseConnectionTester` + `DatabaseSchemaInspector`.
- `DbTools::guard()/isAvailable()/tableExists()/whenAvailable()` accessors and `DbToolsFacade`
  `@method` hints; `db-tools.guard.memoize` config.

[Unreleased]: https://github.com/laranail/db-tools/compare/v0.2.1...HEAD
[0.2.1]: https://github.com/laranail/db-tools/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/laranail/db-tools/compare/v0.1.9...v0.2.0
[0.1.9]: https://github.com/laranail/db-tools/compare/v0.1.8...v0.1.9
[0.1.8]: https://github.com/laranail/db-tools/compare/v0.1.7...v0.1.8
[0.1.7]: https://github.com/laranail/db-tools/compare/v0.1.6...v0.1.7
[0.1.6]: https://github.com/laranail/db-tools/compare/v0.1.5...v0.1.6
[0.1.5]: https://github.com/laranail/db-tools/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/laranail/db-tools/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/laranail/db-tools/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/laranail/db-tools/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/laranail/db-tools/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/laranail/db-tools/releases/tag/v0.1.0
