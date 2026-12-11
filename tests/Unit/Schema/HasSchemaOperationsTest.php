<?php

declare(strict_types=1);

namespace Simtabi\Laranail\DbTools\Tests\Unit\Schema;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\DbTools\Tests\TestCase;
use Simtabi\Laranail\DbTools\Schema\Concerns\HasSchemaOperations;

final class HasSchemaOperationsTest extends TestCase
{
    private object $ops;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ops = new class
        {
            use HasSchemaOperations {
                dropColumnsFromTable as public;
                addColumnIfNotExists as public;
                renameColumnIfExists as public;
                dropTablesIfExist as public;
                dropIndexIfExists as public;
                addMissingColumns as public;
                createTableIfMissing as public;
            }
        };

        Schema::create('ops_table', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('legacy')->nullable();
            $t->index('name', 'ops_name_index');
        });
    }

    public function test_add_column_if_not_exists_is_idempotent(): void
    {
        $this->ops->addColumnIfNotExists('ops_table', 'note', function (Blueprint $bp, string $column): void {
            $bp->string($column)->nullable();
        });

        self::assertTrue(Schema::hasColumn('ops_table', 'note'));

        // Second call must not throw even though the column already exists.
        $this->ops->addColumnIfNotExists('ops_table', 'note', function (Blueprint $bp, string $column): void {
            $bp->string($column)->nullable();
        });

        self::assertTrue(Schema::hasColumn('ops_table', 'note'));
    }

    public function test_drop_columns_from_table_skips_missing_columns(): void
    {
        $this->ops->dropColumnsFromTable('ops_table', ['legacy', 'never_existed']);

        self::assertFalse(Schema::hasColumn('ops_table', 'legacy'));
        self::assertTrue(Schema::hasColumn('ops_table', 'name'));
    }

    public function test_rename_column_if_exists(): void
    {
        $this->ops->renameColumnIfExists('ops_table', 'name', 'title');

        self::assertFalse(Schema::hasColumn('ops_table', 'name'));
        self::assertTrue(Schema::hasColumn('ops_table', 'title'));

        // No-op when the source column is gone.
        $this->ops->renameColumnIfExists('ops_table', 'name', 'whatever');
        self::assertFalse(Schema::hasColumn('ops_table', 'whatever'));
    }

    public function test_drop_index_if_exists_drops_present_index(): void
    {
        self::assertTrue(Schema::hasIndex('ops_table', 'ops_name_index'));

        $this->ops->dropIndexIfExists('ops_table', 'ops_name_index');

        self::assertFalse(Schema::hasIndex('ops_table', 'ops_name_index'));
    }

    public function test_drop_index_if_exists_is_safe_no_op_for_missing_index(): void
    {
        // Regression: dropping a non-existent index (or one on a missing table)
        // must be a silent no-op rather than a driver error.
        $this->ops->dropIndexIfExists('ops_table', 'no_such_index');
        $this->ops->dropIndexIfExists('no_such_table', 'no_such_index');

        self::assertTrue(Schema::hasTable('ops_table'));
    }

    public function test_drop_tables_if_exist(): void
    {
        $this->ops->dropTablesIfExist(['ops_table', 'never_created']);

        self::assertFalse(Schema::hasTable('ops_table'));
    }

    public function test_add_missing_columns_adds_only_the_absent_ones(): void
    {
        $this->ops->addMissingColumns('ops_table', [
            // Present already: its definition would fail if it were run.
            'name' => function (Blueprint $bp, string $column): void {
                $bp->string($column);
            },
            'first' => function (Blueprint $bp, string $column): void {
                $bp->string($column)->nullable();
            },
            'second' => function (Blueprint $bp, string $column): void {
                $bp->timestamp($column)->nullable();
            },
        ]);

        self::assertTrue(Schema::hasColumn('ops_table', 'first'));
        self::assertTrue(Schema::hasColumn('ops_table', 'second'));
    }

    public function test_add_missing_columns_adds_them_in_a_single_blueprint(): void
    {
        // The reason the method exists: the columns are added by one Schema::table() call rather
        // than one per column, because on MySQL and MariaDB an ALTER can copy the whole table.
        // How many statements that becomes is the grammar's business -- SQLite emits one ALTER per
        // added column however they are declared -- so the portable guarantee is measured against
        // an equivalent single blueprint, not against a hardcoded 1.
        $definitions = [
            'first'  => fn (Blueprint $bp, string $column) => $bp->string($column)->nullable(),
            'second' => fn (Blueprint $bp, string $column) => $bp->string($column)->nullable(),
            'third'  => fn (Blueprint $bp, string $column) => $bp->string($column)->nullable(),
        ];

        $byOneBlueprint = $this->countAlterStatements(function () use ($definitions): void {
            Schema::table('ops_table', function (Blueprint $blueprint) use ($definitions): void {
                foreach ($definitions as $column => $definition) {
                    $definition($blueprint, $column);
                }
            });
        });

        Schema::table('ops_table', function (Blueprint $blueprint): void {
            $blueprint->dropColumn(['first', 'second', 'third']);
        });

        $byHelper = $this->countAlterStatements(function () use ($definitions): void {
            $this->ops->addMissingColumns('ops_table', $definitions);
        });

        self::assertSame($byOneBlueprint, $byHelper);
        self::assertTrue(Schema::hasColumn('ops_table', 'third'));

        // Non-vacuous: the comparison means nothing if neither path altered anything.
        self::assertGreaterThan(0, $byHelper);
    }

    public function test_add_missing_columns_alters_nothing_when_every_column_is_present(): void
    {
        $definitions = [
            'note' => fn (Blueprint $bp, string $column) => $bp->string($column)->nullable(),
        ];

        $this->ops->addMissingColumns('ops_table', $definitions);
        self::assertTrue(Schema::hasColumn('ops_table', 'note'));

        // Only schema changes are counted: reading the column list is itself a query, so a
        // listener that counted every statement could never reach zero.
        self::assertSame(0, $this->countAlterStatements(function () use ($definitions): void {
            $this->ops->addMissingColumns('ops_table', $definitions);
        }));
    }

    public function test_create_table_if_missing_creates_once_and_keeps_what_is_there(): void
    {
        $this->ops->createTableIfMissing('made_table', function (Blueprint $t): void {
            $t->id();
            $t->string('label');
        });

        self::assertTrue(Schema::hasTable('made_table'));

        DB::table('made_table')->insert(['label' => 'kept']);

        // A second call must not recreate the table, which would lose the row.
        $this->ops->createTableIfMissing('made_table', function (Blueprint $t): void {
            $t->id();
            $t->string('other');
        });

        self::assertSame(1, DB::table('made_table')->count());
        self::assertFalse(Schema::hasColumn('made_table', 'other'));
    }

    /** Statements that change the table, as the connection reports them while $work runs. */
    private function countAlterStatements(Closure $work): int
    {
        $count = 0;

        DB::listen(function ($query) use (&$count): void {
            if (str_contains(strtolower((string) $query->sql), 'alter table')) {
                $count++;
            }
        });

        $work();

        // Laravel keeps no public way to remove one listener, so the connection is given a fresh
        // event dispatcher instead; otherwise every later call in this test would still be counted.
        DB::connection()->setEventDispatcher(clone app('events'));

        return $count;
    }
}
