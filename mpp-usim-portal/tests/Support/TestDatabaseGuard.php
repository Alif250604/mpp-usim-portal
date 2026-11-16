<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

/**
 * Refuses to let any test touch a database that is not explicitly disposable.
 *
 * Called right after the application is created and BEFORE any database-testing trait
 * (RefreshDatabase, DatabaseTruncation, DatabaseMigrations) runs, so a misconfigured run
 * fails before a single migration, deletion or truncation. It checks, in order:
 *
 *  1. cached configuration: a config cache ignores phpunit.xml's environment, so tests
 *     could silently use the cached (development) database. Refused outright;
 *  2. the database the connection will really use, after Laravel's own DB_URL parsing
 *     (a DB_URL overrides DB_DATABASE);
 *  3. the database the live server session reports (SELECT DATABASE()).
 *
 * Only names ending in "_test" (or Laravel's parallel-testing "_test_<n>") are accepted.
 */
final class TestDatabaseGuard
{
    public const PATTERN = '/_test(_\d+)?$/';

    public static function assertDisposable(Application $app): void
    {
        if ($app->configurationIsCached()) {
            throw new RuntimeException(
                'Refusing to run tests: the configuration is cached ('.$app->getCachedConfigPath().'), so phpunit.xml '
                .'cannot select the test database. Run "php artisan config:clear" first.'
            );
        }

        $config = $app['config'];
        $name = (string) $config->get('database.default');
        $connection = (array) $config->get("database.connections.{$name}", []);
        $resolved = (new ConfigurationUrlParser)->parseConfiguration($connection);
        $configured = (string) ($resolved['database'] ?? '');

        if (! preg_match(self::PATTERN, $configured)) {
            throw new RuntimeException("Refusing to run tests against non-test database [{$configured}] (connection [{$name}]).");
        }

        // Connecting and asking is harmless; it catches anything the configuration does not show.
        $actual = (string) ($app['db']->connection($name)->selectOne('SELECT DATABASE() AS db')->db ?? '');
        if ($actual !== $configured || ! preg_match(self::PATTERN, $actual)) {
            throw new RuntimeException("Refusing to run tests: the server session is using [{$actual}], expected [{$configured}].");
        }
    }
}
