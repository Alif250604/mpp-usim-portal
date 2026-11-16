<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review 17 Nov 2026: someone can register with another student's matric number and email
 * (registration does not prove email ownership). Owner approval stays the gate; after the Owner
 * rejects the impostor, the decided recovery is an explicit, audited "release" of the rejected
 * account's identifiers so the genuine student can register.
 */
class ImpersonatedRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const MATRIC = '1239876';

    private const EMAIL = 'aisyah.real@raudah.usim.edu.my';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->owner()->create();
    }

    private function register(string $first, string $password)
    {
        return $this->post(route('register.store'), [
            'first_name' => $first, 'last_name' => 'Binti Test', 'role' => 'student',
            'matric_no' => self::MATRIC, 'email' => self::EMAIL,
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    private function impostorRejected(): User
    {
        $this->register('Impostor', 'impostor-pass1')->assertRedirect(route('register.submitted'));
        $impostor = User::where('matric_no', self::MATRIC)->firstOrFail();
        $this->actingAs($this->owner)->post(route('owner.verifications.decide', $impostor), ['decision' => 'reject']);
        auth()->logout();

        return $impostor->fresh();
    }

    public function test_after_rejection_the_genuine_student_is_still_blocked_without_a_release(): void
    {
        $this->impostorRejected();

        $this->register('Aisyah', 'genuine-pass1')
            ->assertSessionHasErrors(['matric_no' => 'This matric number is already registered.', 'email' => 'This email address is already registered.']);
        $this->assertSame(0, User::where('first_name', 'Aisyah')->count(), 'the genuine student could not register');
        $this->assertSame('Impostor', User::where('matric_no', self::MATRIC)->value('first_name'));
    }

    public function test_owner_release_lets_the_genuine_student_register_and_be_approved(): void
    {
        $impostor = $this->impostorRejected();

        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'released'));
        auth()->logout();

        $released = $impostor->fresh();
        $this->assertSame('rejected', $released->status, 'the rejected record is kept');
        $this->assertTrue($released->identifiersReleased());
        $this->assertNotSame(self::MATRIC, $released->matric_no);
        $this->assertNotSame(self::EMAIL, $released->email);
        $this->assertSame([], \App\Services\AccountService::allowedTargets($released), 'can never be reactivated');

        // The genuine student registers with their own details; Owner approval is still required.
        $this->register('Aisyah', 'genuine-pass1')->assertRedirect(route('register.submitted'));
        $genuine = User::where('matric_no', self::MATRIC)->firstOrFail();
        $this->assertSame('pending', $genuine->status);
        $this->assertNotSame($impostor->user_id, $genuine->user_id);

        $this->post('/login', ['login' => self::MATRIC, 'password' => 'genuine-pass1'])->assertSessionHas('account_status', 'pending');
        $this->actingAs($this->owner)->post(route('owner.verifications.decide', $genuine), ['decision' => 'approve']);
        auth()->logout();

        // The genuine student signs in; the impostor's password opens nothing.
        $this->post('/login', ['login' => self::MATRIC, 'password' => 'impostor-pass1'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => self::EMAIL, 'password' => 'impostor-pass1'])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->post('/login', ['login' => self::MATRIC, 'password' => 'genuine-pass1'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($genuine->fresh());
    }

    public function test_release_is_audited_without_the_identifiers(): void
    {
        $impostor = $this->impostorRejected();
        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1']);

        $log = AuditLog::where('action_performed', 'account_identifiers_released')->firstOrFail();
        $this->assertSame($this->owner->user_id, $log->user_id);
        $this->assertSame($impostor->user_id, $log->target_id);
        $this->assertStringNotContainsString(self::MATRIC, json_encode($log->details));
        $this->assertStringNotContainsString('aisyah', json_encode($log->details));
        $this->get(route('owner.users.show', $impostor))->assertSee('Matric number and email released')->assertSee('cannot be reactivated');
    }

    public function test_release_needs_the_identity_confirmation_and_a_rejected_account(): void
    {
        $impostor = $this->impostorRejected();
        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), [])
            ->assertSessionHasErrors('confirm_identity_checked');
        $this->assertFalse($impostor->fresh()->identifiersReleased());

        foreach ([User::factory()->pending()->create(), User::factory()->create(), User::factory()->owner()->create()] as $other) {
            $this->post(route('owner.users.release', $other), ['confirm_identity_checked' => '1']);
            $this->assertFalse($other->fresh()->identifiersReleased(), "{$other->status} {$other->role} account must not be released");
        }

        // Only once: a second release is refused and changes nothing.
        $this->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1']);
        $once = $impostor->fresh()->email;
        $this->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1'])->assertSessionHas('warning');
        $this->assertSame($once, $impostor->fresh()->email);
        $this->assertSame(1, AuditLog::where('action_performed', 'account_identifiers_released')->count());
    }

    public function test_released_account_cannot_be_reactivated_even_by_a_crafted_request(): void
    {
        $impostor = $this->impostorRejected();
        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1']);

        $this->put(route('owner.users.status', $impostor), ['expected_status' => 'rejected', 'status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertSame('rejected', $impostor->fresh()->status);
    }

    public function test_only_the_owner_can_release(): void
    {
        $impostor = $this->impostorRejected();

        foreach ([User::factory()->admin()->create(), User::factory()->create()] as $notOwner) {
            $this->actingAs($notOwner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1'])->assertForbidden();
        }
        $this->assertFalse($impostor->fresh()->identifiersReleased());
    }
}
