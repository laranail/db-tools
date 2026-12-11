# Schema traits

Two opt-in traits for working with a table's shape from a model or a migration:
`HasSchemaInspection` (read) and `HasSchemaOperations` (modify). Both live under
`Schema\Concerns`.

## `HasSchemaInspection`

Memoised column lookups for a model's table, so repeated questions do not each
cost an introspection query.

```php
use Simtabi\Laranail\DbTools\Schema\Concerns\HasSchemaInspection;

class Post extends Model
{
    use HasSchemaInspection;
}

Post::getSchemaTableName();          // 'posts'
Post::getSchemaColumnNames();        // ['id', 'title', …]
Post::schemaHasColumn('title');      // true
```

| Member | Effect |
|---|---|
| `getSchemaTableName(): string` | The model's table name. |
| `getSchemaColumnNames(): list<string>` | Column listing, memoised. |
| `schemaHasColumn(string $name): bool` | Whether the column is present. |
| `schemaColumns(): list<string>` | Columns for **this instance's** connection. |
| `hasSchemaColumn(string $name): bool` | Instance-scoped column check. |
| `clearSchemaCache(): void` | Forget this class's memoised answers. |
| `clearAllSchemaCaches(): void` | Forget every class's memoised answers. |

The cache is keyed by model class, connection and table, and is stored in
`Support\SchemaColumnCache` — one process-wide store, so one flush clears it.

Use the instance accessors when the connection is set per instance (tenancy, a
read replica, an explicit `setConnection()`). The static accessors answer for a
fresh instance and cannot see that.

Call `clearSchemaCache()` after altering the table within the same process — for
example in a test that drops and recreates its tables between cases.

> Two things were wrong before 0.6.0, both returning a plausible wrong answer
> rather than failing. The cache was a pair of trait statics written through
> `self::`, and a static declared in a trait is shared down the inheritance
> chain — so whichever class was asked **first** populated the cache for the
> whole hierarchy, and a `Comment extends Post` reported `posts`' columns. The
> connection was never part of the key either, so the same model read on a
> second connection got the first one's answer.
>
> `clearSchemaCache()` also no longer cascades to subclasses. That cascade was
> the bug; use `clearAllSchemaCaches()` where the blanket behaviour is wanted.

## `HasSchemaOperations`

Existence-checked schema modifications, safe to run against an already-migrated
database. Every method is `protected` — use the trait from a migration or a
service, not as a public API.

```php
use Simtabi\Laranail\DbTools\Schema\Concerns\HasSchemaOperations;

return new class extends Migration
{
    use HasSchemaOperations;

    public function up(): void
    {
        $this->createTableIfMissing('post_revisions', function ($table): void {
            $table->id();
            $table->foreignId('post_id')->index();
            $table->timestamps();
        });

        $this->addColumnIfNotExists('posts', 'summary', fn ($table, $column) => $table->text($column)->nullable());

        // Several columns at once: one statement rather than one per column.
        $this->addMissingColumns('posts', [
            'reviewed_at' => fn ($table, $column) => $table->timestamp($column)->nullable(),
            'reviewed_by' => fn ($table, $column) => $table->foreignId($column)->nullable(),
        ]);

        $this->dropColumnsFromTable('posts', ['legacy_body']);
        $this->dropIndexIfExists('posts', 'posts_slug_index');
    }
};
```

```php
protected function dropColumnsFromTable(string $table, array|string $columns, ?string $connection = null): void;
protected function addColumnIfNotExists(string $table, string $column, Closure $definition, ?string $connection = null): void;
protected function addMissingColumns(string $table, array $definitions, ?string $connection = null): void;
protected function createTableIfMissing(string $table, Closure $callback, ?string $connection = null): void;
protected function renameColumnIfExists(string $table, string $from, string $to, ?string $connection = null): void;
protected function dropTablesIfExist(string|array $tables, ?string $connection = null): void;
protected function dropIndexIfExists(string $table, string|array $index, ?string $connection = null): void;
```

Passing `null` for `$connection` uses the default connection.

### Adding several columns at once

`addMissingColumns()` takes a map of column name to definition, keeps the ones
the table does not already have, and adds them in a single `Schema::table()`
call. `addColumnIfNotExists()` called four times issues four `ALTER TABLE`
statements, and on MySQL and MariaDB an `ALTER` can copy the whole table — four
copies of a large `users` table instead of one pass. How many statements one
blueprint becomes is the grammar's business: SQLite emits one `ALTER` per added
column however they are declared, so the saving is real on MySQL, MariaDB and
PostgreSQL and nil on SQLite.

The table itself must exist. A missing table makes every column look absent and
the statement then fails on the table, which is deliberate and matches
`addColumnIfNotExists()`.

### Creating a table only when it is absent

`createTableIfMissing()` is the counterpart of `dropTablesIfExist()`: it creates
the table when it is not there and leaves an existing one untouched, rows
included. It is what a package migration needs when the application may already
have run an earlier copy of it, or may own the table itself.

> **Breaking in 0.6.0.** Every method gained the trailing `?string $connection`
> parameter. Call sites are unaffected, but a class **overriding** any of these
> protected methods will fatal with "Declaration must be compatible" until it
> adopts the new signature.
>
> They previously went through the `Schema` facade, which always answers for the
> default connection, so the trait could not do what a migration against a second
> database needs. Where a table of the same name existed on both connections the
> mismatch was silent: the existence check read one database and the
> modification wrote to the other. `dropColumnsFromTable()` also resolved
> existence *inside* the `Schema::table()` callback, so the check and the drop
> could disagree about which connection they meant.

---
[← Docs index](../../README.md#documentation)
