<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Review finding 1: the test-database guard must refuse a wrong database BEFORE any
 * migration, deletion or truncation.
 *
 * Verified in isolation: each case runs PHPUnit in a separate process against throwaway
 * "probe" databases created here (never the development database). A probe database holds a
 * canary table; RefreshDatabase in the probe would wipe it if the guard let the run through.
 */
class TestDatabaseGuardTest extends TestCase
{
    /** Not disposable by name: the guard must refuse it. */
    private const UNSAFE = 'mpp_usim_portal_guardprobe';

    /** Disposable by name: the guard must accept it. */
    private const SAFE = 'mpp_usim_portal_guardprobe_test';

    private const CANARY = 'guard_canary';

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([self::UNSAFE, self::SAFE] as $db) {
            $this->recreateProbeDatabase($db);
        }
    }

    protected function tearDown(): void
    {
        foreach ([self::UNSAFE, self::SAFE] as $db) {
            DB::statement("DROP DATABASE IF EXISTS `{$db}`");
        }
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function test_wrong_database_name_is_refused_before_anything_runs(): void
    {
        [$code, $out] = $this->runProbe(self::UNSAFE);

        $this->assertNotSame(0, $code, $out);
        $this->assertStringContainsString('Refusing to run tests against non-test database [mpp_usim_portal_guardprobe]', $out);
        $this->assertCanaryIntact(self::UNSAFE);
    }

    public function test_db_url_override_is_detected_even_when_db_database_looks_safe(): void
    {
        $c = config('database.connections.'.config('database.default'));
        $url = sprintf('mariadb://%s:%s@%s:%s/%s', rawurlencode($c['username']), rawurlencode((string) $c['password']), $c['host'], $c['port'], self::UNSAFE);

        [$code, $out] = $this->runProbe(self::SAFE, ['DB_URL' => $url]);

        $this->assertNotSame(0, $code, $out);
        $this->assertStringContainsString('[mpp_usim_portal_guardprobe]', $out);
        $this->assertCanaryIntact(self::UNSAFE);
        $this->assertCanaryIntact(self::SAFE);
    }

    public function test_cached_configuration_is_refused(): void
    {
        $realCache = base_path('bootstrap/cache/config.php');
        $this->assertFileDoesNotExist($realCache, 'precondition: the project itself has no config cache');

        // A cache that points at the unsafe database, written to a throwaway path only.
        // Laravel resolves APP_CONFIG_CACHE relative to the project (a Windows "C:\" path is not
        // treated as absolute), so use a gitignored relative path under storage/framework.
        $relative = 'storage/framework/guard-probe-config-'.getmypid().'.php';
        $cache = base_path($relative);
        $this->tempFiles[] = $cache;
        $env = $this->childEnv(['APP_CONFIG_CACHE' => $relative, 'APP_ENV' => 'testing', 'DB_DATABASE' => self::UNSAFE]);
        $build = new Process([PHP_BINARY, base_path('artisan'), 'config:cache'], base_path(), $env, null, 120);
        $build->run();
        $this->assertFileExists($cache, $build->getOutput().$build->getErrorOutput());
        $this->assertFileDoesNotExist($realCache, 'the real config cache must not have been written');

        [$code, $out] = $this->runProbe(self::SAFE, ['APP_CONFIG_CACHE' => $relative]);

        $this->assertNotSame(0, $code, $out);
        $this->assertStringContainsString('the configuration is cached', $out);
        $this->assertCanaryIntact(self::UNSAFE);
        $this->assertCanaryIntact(self::SAFE);
    }

    /** Control: a correctly named disposable database still works (the probe migrates it). */
    public function test_correctly_configured_disposable_database_still_works(): void
    {
        [$code, $out] = $this->runProbe(self::SAFE);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('OK (1 test', $out);
        $this->assertTrue($this->tableExists(self::SAFE, 'migrations'), 'the probe really ran against the disposable database');
    }

    // ------------------------------------------------------------------

    private function recreateProbeDatabase(string $db): void
    {
        $exists = DB::selectOne('SELECT SCHEMA_NAME AS s FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$db]);
        if ($exists && ! $this->tableExists($db, self::CANARY)) {
            $this->fail("A database named {$db} already exists and was not created by this test; refusing to touch it.");
        }
        DB::statement("DROP DATABASE IF EXISTS `{$db}`");
        DB::statement("CREATE DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        DB::statement("CREATE TABLE `{$db}`.`".self::CANARY.'` (id INT PRIMARY KEY)');
        DB::statement("INSERT INTO `{$db}`.`".self::CANARY.'` (id) VALUES (1)');
    }

    private function assertCanaryIntact(string $db): void
    {
        $tables = array_column(DB::select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$db]), 't');
        $this->assertSame([self::CANARY], $tables, "{$db} must contain only the canary table (nothing migrated, dropped or added)");
        $this->assertSame(1, (int) DB::selectOne("SELECT COUNT(*) AS n FROM `{$db}`.`".self::CANARY.'`')->n, "{$db} canary row must survive");
    }

    private function tableExists(string $db, string $table): bool
    {
        return (bool) DB::selectOne('SELECT 1 AS x FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$db, $table]);
    }

    /** @return array{0:int,1:string} exit code and combined output */
    private function runProbe(string $database, array $extraEnv = []): array
    {
        $base = base_path();
        $xml = $this->tempFile('phpunit-probe-').'.xml';
        file_put_contents($xml, <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="{$base}/vendor/autoload.php" colors="false" cacheResult="false">
    <testsuites>
        <testsuite name="guard-probe"><directory>{$base}/tests/Guard/Probe</directory></testsuite>
    </testsuites>
    <php>
        <env name="APP_ENV" value="testing" force="true"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
        <env name="CACHE_STORE" value="array"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="MAIL_MAILER" value="array"/>
        <env name="DB_CONNECTION" value="mariadb" force="true"/>
        <env name="DB_DATABASE" value="{$database}" force="true"/>
    </php>
</phpunit>
XML);

        $process = new Process([PHP_BINARY, base_path('vendor/phpunit/phpunit/phpunit'), '-c', $xml], $base, $this->childEnv($extraEnv), null, 300);
        $process->run();

        return [$process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    /** The parent environment minus anything that could steer the child's database, plus $extra. */
    private function childEnv(array $extra): array
    {
        $env = getenv();
        foreach (['DB_URL', 'DB_DATABASE', 'DB_CONNECTION', 'APP_CONFIG_CACHE'] as $key) {
            $env[$key] = false; // Symfony Process: false removes the variable
        }

        return array_merge($env, $extra);
    }

    private function tempFile(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        $this->tempFiles[] = $path;
        $this->tempFiles[] = $path.'.php';
        $this->tempFiles[] = $path.'.xml';

        return $path;
    }
}
