# Installation

Install `laranail/db-tools` and let Laravel auto-discover it.

## Requirements

- PHP `^8.4.1 || ^8.5`
- Laravel `^13.0` (`laravel/framework`)
- `laranail/package-tools ^0.1`, which builds the service provider
- `ramsey/uuid ^4.7` and `symfony/uid ^7.0 || ^8.0`, for the UUID, ULID and NanoID traits. Neither
  adds anything to an install: `laravel/framework` requires both already (`ramsey/uuid ^4.7` and
  `symfony/uid ^7.4 || ^8.0`, read in the installed framework), which is what `Str::uuid()` and
  `Str::ulid()` return. They are declared because this package calls them directly -- `Uuid::uuid1()`,
  `uuid3()` and `uuid5()` have no helper on `Str`.

### Optional, for two features

Suggested rather than required, so an application that uses neither installs neither:

| Package | Needed by | Without it |
|---|---|---|
| `brick/money ^0.13 \|\| ^0.14 \|\| ^0.15` | `Casts\CastMoney` | the cast throws `MissingOptionalDependencyException` naming the `composer require` to run |
| `spatie/laravel-sluggable ^4.0` | `Concerns\HasSlug` | a model using the trait fails to load, because a trait is resolved when the class is compiled |

```bash
composer require brick/money              # only if you cast money
composer require spatie/laravel-sluggable # only if you use HasSlug
```

`brick/money` is not replaced by hand: money in a float, or in an integer whose scale lives
somewhere else, is the defect `CastMoney` exists to prevent, so the dependency *is* the feature.
`spatie/laravel-sluggable` is not replaced by `Str::slug()` either -- `Str::slug()` makes a slug from
a string, while the trait generates one on save and appends a numeric suffix until it is unique.

## Install

`laranail/db-tools` is not on Packagist; it resolves through VCS repositories. Composer reads
`repositories` only from the root package, so your application lists both db-tools and
`laranail/package-tools`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/laranail/db-tools" },
    { "type": "vcs", "url": "https://github.com/laranail/package-tools" },
    { "type": "composer", "url": "https://repo.packagist.org", "exclude": ["laranail/*"] },
    { "packagist.org": false }
]
```

```bash
composer require laranail/db-tools:^0.1
```

The `exclude` line stops a copy of a `laranail/*` package on Packagist from winning over the VCS
one.

## Auto-discovery

`Simtabi\Laranail\DbTools\Providers\DbToolsServiceProvider` is
registered automatically through Laravel's package discovery (declared under
`extra.laravel.providers` in `composer.json`). It does two things:

- **`register()`** — binds the service contracts as singletons in the container:

  | Contract | Implementation |
  |----------|----------------|
  | `Schema\Contracts\DatabaseConnectionTesterInterface` | `Schema\DatabaseConnectionTester` |
  | `Schema\Contracts\DatabaseSchemaInspectorInterface` | `Schema\DatabaseSchemaInspector` |
  | `Schema\Contracts\DatabaseTableVerifierInterface` | `Schema\DatabaseTableVerifier` |
  | `Backup\Contracts\BackupManagerInterface` | `Backup\BackupManager` |
  | `Files\Contracts\DatabaseFileServiceInterface` | `Files\DatabaseFileService` |
  | `Services\Contracts\DatabaseServiceInterface` | `Services\DatabaseService` |
  | `Services\Contracts\MaintenanceServiceInterface` | `Services\MaintenanceService` |

- **`boot()`** — registers the schema blueprint macros (`auditColumns()`,
  `softDeletesWithUndo()`, `configuredMorphs()` / `configuredNullableMorphs()`,
  `softDeleteHistory()`) and exposes the publishable config + migration.

Because the services are bound to their interfaces, you can either type-hint a
contract and let the container inject it, or reach for the `DbTools`
facade.

## Publishing config and migrations

The package works with sensible defaults, but you can publish its config to
tune the key type, audit columns, money currency, and backup behavior:

```bash
php artisan vendor:publish --tag=laranail::db-tools-config
```

The [soft-delete restore history](tools/soft-deletes.md) feature also ships a
publishable migration:

```bash
php artisan vendor:publish --tag=laranail::db-tools-migrations
php artisan migrate
```

See [Configuration](configuration.md) for every key.

## The `DbTools` facade alias

The package registers a `DbTools` alias (declared under
`extra.laravel.aliases`) pointing at
`Simtabi\Laranail\DbTools\Facades\DbToolsFacade`, whose accessor
resolves the `Simtabi\Laranail\DbTools\DbTools` class.

```php
use Simtabi\Laranail\DbTools\DbTools;

DbTools::testConnection();
DbTools::hasTable('users');
```

See [facade.md](tools/facade.md) for the full surface.

## Verify

```bash
php artisan tinker
>>> Simtabi\Laranail\DbTools\DbTools::testConnection();
=> true
```

---
[← Docs index](../README.md#documentation)
