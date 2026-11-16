<?php

namespace App\Support\Database;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Adds/drops named CHECK constraints from schema.mysql.sql, and verifies that the database
 * server really enforces them.
 *
 * The blueprint forbids silently discarding a rule when the engine differs, so an unsupported
 * server is an error, never a skip. assertSupported() checks, before any schema change:
 *  - the driver is mysql or mariadb, and matches the server actually connected to;
 *  - the server version: MariaDB >= 10.2.1, MySQL >= 8.0.16 (older MySQL parses CHECK but
 *    ignores it);
 *  - enforcement itself: a temporary table with a CHECK must reject an invalid row.
 * It runs once per connection, at the start of every migrate/rollback run (MigrationsStarted
 * listener in AppServiceProvider), so an unsupported server fails before any migration starts.
 *
 * Tested engine: MariaDB 10.4.32 (XAMPP) only. MySQL 8.0.16+ passes this gate but has NOT been
 * tested with this project; see docs/database-implementation-report.md.
 */
final class CheckConstraints
{
    public const MIN_MARIADB = '10.2.1';

    public const MIN_MYSQL = '8.0.16';

    /** @var array<string, string> connection name => verified server version */
    private static array $verified = [];

    /** Test-only: pretend the server reports this version (null = ask the server). */
    private static ?string $fakeVersion = null;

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

    /** Verify the real server once per connection; returns the verified version string. */
    public static function assertSupported(?Connection $connection = null): string
    {
        $connection ??= DB::connection();
        $key = $connection->getName();
        if (self::$fakeVersion === null && isset(self::$verified[$key])) {
            return self::$verified[$key];
        }

        $driver = $connection->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            self::fail("driver [{$driver}] is not supported; the database blueprint needs MariaDB ".self::MIN_MARIADB.'+ or MySQL '.self::MIN_MYSQL.'+.');
        }

        $version = self::$fakeVersion ?? (string) $connection->scalar('SELECT VERSION()');
        if ($problem = self::problemFor($driver, $version)) {
            self::fail($problem);
        }

        if (self::$fakeVersion === null) {
            self::assertEnforced($connection, $version);
            self::$verified[$key] = $version;
        }

        return $version;
    }

    /** Pure rule for a driver/server-version pair; null when supported. */
    public static function problemFor(string $driver, string $serverVersion): ?string
    {
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return "driver [{$driver}] is not supported.";
        }
        if (! preg_match('/^(\d+\.\d+\.\d+)/', $serverVersion, $m)) {
            return "could not read the server version [{$serverVersion}].";
        }
        $version = $m[1];
        $isMariaDb = stripos($serverVersion, 'mariadb') !== false;

        if ($driver === 'mariadb' && ! $isMariaDb) {
            return "DB_CONNECTION is mariadb but the server is MySQL [{$serverVersion}]; set DB_CONNECTION=mysql.";
        }
        if ($driver === 'mysql' && $isMariaDb) {
            return "DB_CONNECTION is mysql but the server is MariaDB [{$serverVersion}]; set DB_CONNECTION=mariadb.";
        }
        if ($isMariaDb && version_compare($version, self::MIN_MARIADB, '<')) {
            return "MariaDB {$version} is too old: CHECK constraints need MariaDB ".self::MIN_MARIADB.'+.';
        }
        if (! $isMariaDb && version_compare($version, self::MIN_MYSQL, '<')) {
            return "MySQL {$version} is too old: before ".self::MIN_MYSQL.' it accepts CHECK constraints but does not enforce them.';
        }

        return null;
    }

    /** @internal for tests only */
    public static function fakeServerVersionForTesting(?string $version): void
    {
        self::$fakeVersion = $version;
    }

    /** Prove enforcement: an invalid row must be rejected by a CHECK on a temporary table. */
    private static function assertEnforced(Connection $connection, string $version): void
    {
        $table = '_ck_probe_'.bin2hex(random_bytes(4));
        $connection->statement("CREATE TEMPORARY TABLE `{$table}` (v INT NOT NULL, CONSTRAINT `ck_probe_positive` CHECK (v > 0))");
        try {
            $connection->insert("INSERT INTO `{$table}` (v) VALUES (0)");
            $enforced = false;
        } catch (QueryException) {
            $enforced = true;
        } finally {
            $connection->statement("DROP TEMPORARY TABLE IF EXISTS `{$table}`");
        }

        if (! $enforced) {
            self::fail("the server [{$version}] accepted a row that violates a CHECK constraint, so it does not enforce them.");
        }
    }

    private static function fail(string $problem): never
    {
        throw new RuntimeException("Database capability check failed before any schema change: {$problem} Run migrations and tests against MariaDB/MySQL that enforce CHECK constraints.");
    }
}
