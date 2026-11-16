<?php

namespace Tests\Feature\Database;

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

/**
 * Review finding 4: the real server is verified (version and CHECK enforcement) before any
 * schema change. Rows that break the blueprint's CHECK constraints are rejected by the engine
 * itself in SchemaConstraintsTest.
 */
class DatabaseCapabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CheckConstraints::fakeServerVersionForTesting(null);
        parent::tearDown();
    }

    public function test_the_tested_server_passes_and_really_enforces_check_constraints(): void
    {
        $version = CheckConstraints::assertSupported();

        $this->assertSame((string) DB::scalar('SELECT VERSION()'), $version);
        $this->assertStringContainsString('MariaDB', $version, 'the only engine this project has been tested on');
        fwrite(STDERR, "\n[engine verified for this run: {$version}]\n");
    }

    public function test_capability_check_runs_when_a_migration_run_starts(): void
    {
        $this->assertTrue(Event::hasListeners(MigrationsStarted::class));
        Event::dispatch(new MigrationsStarted('up'));   // supported server: no exception
        $this->assertTrue(true);
    }

    public function test_an_unsupported_server_stops_the_run_before_the_first_migration(): void
    {
        CheckConstraints::fakeServerVersionForTesting('10.1.48-MariaDB');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database capability check failed before any schema change: MariaDB 10.1.48 is too old');
        Event::dispatch(new MigrationsStarted('up'));
    }
}
