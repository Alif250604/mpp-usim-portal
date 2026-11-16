<?php

namespace Tests\Guard\Probe;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Probe for TestDatabaseGuardTest, run ONLY in a separate PHPUnit process with a generated
 * configuration (it lives outside the Unit/Feature suites). RefreshDatabase would rebuild the
 * database it is given, so if the guard did not stop a misconfigured run, the probe database's
 * canary table would disappear.
 */
class GuardProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_reached_the_database(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('migrations'));
    }
}
