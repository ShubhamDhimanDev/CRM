<?php

namespace Tests\Feature\Modules\Platform\Fixtures;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Lets a test on MariaDB or MySQL commit what it stores. There, a full-text
 * search and other connections see nothing of the transaction a test runs
 * in. On SQLite, which has neither limit, it does nothing.
 *
 * Call `begin()` before the test stores anything and `end()` in `afterEach`:
 * it empties the tables again.
 */
final class CommittedData
{
    public static function isNeeded(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    public static function begin(): void
    {
        if (! self::isNeeded()) {
            return;
        }

        if (self::filledTables() !== []) {
            throw new RuntimeException('Begin before the test stores anything.');
        }

        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
    }

    public static function end(): void
    {
        if (! self::isNeeded()) {
            return;
        }

        Schema::withoutForeignKeyConstraints(function (): void {
            foreach (self::filledTables() as $table) {
                DB::table($table)->truncate();
            }
        });
    }

    /**
     * @return list<string>
     */
    private static function filledTables(): array
    {
        return array_values(array_filter(
            Schema::getTableListing(DB::connection()->getDatabaseName(), schemaQualified: false),
            fn (string $table): bool => $table !== 'migrations' && DB::table($table)->exists(),
        ));
    }
}
