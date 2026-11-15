<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Adds/drops named CHECK constraints from schema.mysql.sql.
 *
 * The blueprint forbids silently discarding a rule when the engine differs,
 * so an unsupported driver is an error, not a skip. Supported: MySQL 8.0.16+
 * and MariaDB 10.2.1+ (the project runs MariaDB 10.4.32, verified to enforce).
 */
final class CheckConstraints
{
    public static function add(string $table, string $name, string $expression): void
    {
        self::assertSupported();
        DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
    }

    public static function drop(string $table, string $name): void
    {
        self::assertSupported();
        DB::statement("ALTER TABLE `{$table}` DROP CONSTRAINT `{$name}`");
    }

    /** @param array<string, string> $checks name => expression */
    public static function addAll(string $table, array $checks): void
    {
        foreach ($checks as $name => $expression) {
            self::add($table, $name, $expression);
        }
    }

    /** @param array<string, string> $checks name => expression */
    public static function dropAll(string $table, array $checks): void
    {
        foreach (array_reverse(array_keys($checks)) as $name) {
            self::drop($table, $name);
        }
    }

    private static function assertSupported(): void
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException(
                "CHECK constraints from the database blueprint require MySQL 8.0.16+ or MariaDB; driver [{$driver}] is not supported. "
                .'Run migrations and tests against MariaDB/MySQL.'
            );
        }
    }
}
