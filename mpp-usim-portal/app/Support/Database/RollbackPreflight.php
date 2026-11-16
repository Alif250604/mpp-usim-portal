<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Safety checks for migration rollbacks (down()).
 *
 * A rollback must never lose data silently. Each lossy down() first asks what the reversal
 * would destroy; if anything, it refuses BEFORE changing the schema (MariaDB/MySQL DDL cannot
 * be rolled back, so the check has to come first). Recovery is then a forward migration or
 * restoring the backup taken before migrating: see docs/database-implementation-report.md,
 * "Rollback and recovery".
 */
final class RollbackPreflight
{
    /**
     * @param  array<string, string>  $checks  reason => SQL returning a row count
     * @return list<string> one line per problem found; empty means the rollback is safe
     */
    public static function blockers(array $checks): array
    {
        $problems = [];
        foreach ($checks as $reason => $sql) {
            $count = (int) DB::scalar($sql);
            if ($count > 0) {
                $problems[] = "{$count} row(s) {$reason}";
            }
        }

        return $problems;
    }

    /** @param list<string> $blockers */
    public static function refuse(string $migration, array $blockers): void
    {
        if ($blockers === []) {
            return;
        }

        throw new RuntimeException(
            "Rollback of {$migration} refused; the schema was NOT changed. Reversing it would lose data: "
            .implode('; ', $blockers).'. Recover with a forward migration or by restoring the pre-migration backup '
            .'(docs/database-implementation-report.md, "Rollback and recovery").'
        );
    }

    /** For a create-table migration: dropping a table that holds rows would delete them. */
    public static function refuseIfTablesHaveRows(string $migration, string ...$tables): void
    {
        $checks = [];
        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                $checks["in `{$table}` would be deleted by dropping the table"] = "SELECT COUNT(*) FROM `{$table}`";
            }
        }

        self::refuse($migration, self::blockers($checks));
    }
}
