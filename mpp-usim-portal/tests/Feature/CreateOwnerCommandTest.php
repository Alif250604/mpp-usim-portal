<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One-time owner setup command (Journey 7 checkpoint: no public owner registration). */
class CreateOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_first_owner_with_portal_id(): void
    {
        $this->artisan('portal:create-owner', ['--first-name' => 'Siti', '--last-name' => 'Owner', '--email' => 'owner@raudah.usim.edu.my'])
            ->expectsQuestion('Password (at least 8 characters, letters and numbers)', 'Owner1234')
            ->expectsQuestion('Confirm password', 'Owner1234')
            ->expectsOutputToContain('OWN0001')
            ->assertSuccessful();

        $owner = User::where('email', 'owner@raudah.usim.edu.my')->firstOrFail();
        $this->assertSame('owner', $owner->role);
        $this->assertSame('active', $owner->status);
        $this->assertSame('OWN0001', $owner->portal_id);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'owner_created', 'target_id' => $owner->user_id]);

        $this->post('/login', ['login' => 'OWN0001', 'password' => 'Owner1234']);
        $this->assertAuthenticatedAs($owner);
    }

    public function test_refuses_to_run_when_an_owner_exists(): void
    {
        User::factory()->owner('OWN0001')->create();

        $this->artisan('portal:create-owner', ['--first-name' => 'A', '--last-name' => 'B', '--email' => 'x@raudah.usim.edu.my'])
            ->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertSame(1, User::where('role', 'owner')->count());
    }

    public function test_rejects_non_usim_email(): void
    {
        $this->artisan('portal:create-owner', ['--first-name' => 'Siti', '--last-name' => 'Owner', '--email' => 'owner@gmail.com'])
            ->expectsQuestion('Password (at least 8 characters, letters and numbers)', 'Owner1234')
            ->expectsQuestion('Confirm password', 'Owner1234')
            ->expectsOutputToContain('usim.edu.my')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_rejects_weak_password(): void
    {
        $this->artisan('portal:create-owner', ['--first-name' => 'Siti', '--last-name' => 'Owner', '--email' => 'owner@raudah.usim.edu.my'])
            ->expectsQuestion('Password (at least 8 characters, letters and numbers)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
