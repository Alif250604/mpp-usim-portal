<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** UI and responsiveness pass, phase 3 (System Owner pages), 24 Nov 2026. */
class UiPassOwnerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->owner()->create();
    }

    private function pending(string $first, string $when, bool $confirmed = true): User
    {
        $u = User::factory()->create(['first_name' => $first, 'status' => User::STATUS_PENDING]);
        $u->forceFill(['created_at' => Carbon::parse($when), 'email_verified_at' => $confirmed ? now() : null])->save();

        return $u;
    }

    public function test_dashboard_puts_the_oldest_waiting_registration_first(): void
    {
        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertOk()->assertDontSee('waiting for your decision</h2>', false);

        $older = $this->pending('Aisyah', '2026-11-20 08:00');
        $this->pending('Bilal', '2026-11-22 08:00');

        $this->get(route('owner.dashboard'))
            ->assertSee('2 registrations are waiting for your decision')
            ->assertSee('Review the oldest')->assertSee(route('owner.verifications.show', $older), false)
            ->assertSee('See all 2');
    }

    public function test_review_has_named_actions_and_approve_waits_for_a_confirmed_email(): void
    {
        $ready = $this->pending('Aisyah', '2026-11-20 08:00');
        $this->actingAs($this->owner)->get(route('owner.verifications.show', $ready))->assertOk()
            ->assertSee('name="decision" value="approve"', false)->assertSee('name="decision" value="reject"', false)
            ->assertSee('data-confirm-ok="Approve account"', false)->assertSee('data-confirm-ok="Reject registration"', false)
            ->assertDontSee('Approve becomes available');

        $waiting = $this->pending('Bilal', '2026-11-22 08:00', confirmed: false);
        $this->get(route('owner.verifications.show', $waiting))
            ->assertSee('Approve becomes available once the e-mail address is confirmed.')
            ->assertSee('Back to registrations');

        // The same decision as before: the button supplies it.
        $this->post(route('owner.verifications.decide', $ready), ['decision' => 'approve'])->assertRedirect(route('owner.verifications.index'));
        $this->assertSame(User::STATUS_ACTIVE, $ready->fresh()->status);
    }

    public function test_user_and_audit_pages_return_to_their_filters(): void
    {
        $student = User::factory()->create();

        $this->actingAs($this->owner)->get(route('owner.users.index', ['role' => 'student', 'status' => 'active']))->assertOk()
            ->assertSee('account')->assertSee('Manage account');
        $this->get(route('owner.users.show', $student))->assertOk()
            ->assertSee(e(route('owner.users.index', ['role' => 'student', 'status' => 'active'])), false)->assertSee('Back to users');

        \App\Services\AuditLogger::log($this->owner, 'account_approved', $student);
        $this->get(route('audit.index', ['area' => 'user']))->assertOk()->assertSee('1 entry matches these filters.')->assertSee('View entry');
        $log = \App\Models\AuditLog::query()->latest('log_id')->firstOrFail();
        $this->get(route('audit.show', $log))->assertSee(e(route('audit.index', ['area' => 'user'])), false);
    }
}
