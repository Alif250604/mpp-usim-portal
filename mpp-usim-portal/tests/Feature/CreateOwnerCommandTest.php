<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Controlled initial owner setup: no public owner registration. */
class CreateOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_first_owner_who_signs_in_with_email(): void
    {
        $this->artisan('portal:create-owner', ['--first-name' => 'Siti', '--last-name' => 'Owner', '--email' => 'owner@usim.edu.my'])
            ->expectsQuestion('Password (at least 8 characters, letters and numbers)', 'Owner1234x')
            ->expectsQuestion('Confirm password', 'Owner1234x')
            ->expectsOutputToContain('owner@usim.edu.my')
            ->assertSuccessful();

        $owner = User::where('email', 'owner@usim.edu.my')->firstOrFail();
        $this->assertSame('owner', $owner->role);
        $this->assertSame('active', $owner->status);
        // The bootstrap owner is verified by nobody.
        $this->assertNull($owner->verified_by);
        $this->assertNull($owner->verified_at);
        $this->assertDatabaseHas('audit_logs', [
            'action_performed' => 'owner_created', 'target_entity' => 'user', 'target_id' => $owner->user_id, 'user_id' => null,
        ]);

        $this->post('/login', ['login' => 'owner@usim.edu.my', 'password' => 'Owner1234x']);
        $this->assertAuthenticatedAs($owner);
    }

    /** Release prep 17 Nov 2026: the default seeder used the removed `name` column; it now creates nothing. */
    public function test_default_seeder_creates_no_accounts_and_points_to_owner_setup(): void
    {
        $this->artisan('db:seed', ['--force' => true])
            ->expectsOutputToContain('php artisan portal:create-owner')
            ->assertSuccessful();

        $this->assertSame(0, User::count());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_demo_seeder_refuses_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => 'DemoSeeder', '--force' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
    }

    public function test_uat_seeder_refuses_any_database_not_named_uat(): void
    {
        putenv('UAT_SEED_PASSWORD=long-enough-password');
        try {
            $this->artisan('db:seed', ['--class' => 'UatSeeder', '--force' => true])
                ->expectsOutputToContain('only runs on a database named *_uat')
                ->assertSuccessful();
        } finally {
            putenv('UAT_SEED_PASSWORD');
        }

        $this->assertSame(0, User::count());
    }

    public function test_refuses_to_run_when_an_owner_exists(): void
    {
        User::factory()->owner()->create();

        $this->artisan('portal:create-owner', ['--first-name' => 'A', '--last-name' => 'B', '--email' => 'x@usim.edu.my'])
            ->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertSame(1, User::where('role', 'owner')->count());
    }

    public function test_rejects_non_usim_email(): void
    {
        $this->artisan('portal:create-owner', ['--first-name' => 'Siti', '--last-name' => 'Owner', '--email' => 'owner@gmail.com'])
            ->expectsQuestion('Password (at least 8 characters, letters and numbers)', 'Owner1234x')
            ->expectsQuestion('Confirm password', 'Owner1234x')
            ->expectsOutputToContain('usim.edu.my')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_rejects_weak_password(): void
    {
        $this->artisan('portal:create-owner', ['--first-name' => 'Siti', '--last-name' => 'Owner', '--email' => 'owner@usim.edu.my'])
            ->expectsQuestion('Password (at least 8 characters, letters and numbers)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
