<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review 17 Nov 2026: someone can register with another student's matric number and email
 * (registration does not prove email ownership). The decided recovery is an explicit, audited
 * "release" of the impostor account's identifiers so the genuine student can register.
 *
 * Since 18 Nov 2026 (decided by the researcher) student accounts are active at once, so the
 * impostor is no longer stopped by approval: the Owner SUSPENDS the account, then releases its
 * identifiers. Rejected accounts (e.g. a refused MPP Administrator request) can still be released.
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
            'first_name' => $first, 'last_name' => 'Binti Test', 'role' => 'student', 'faculty' => 'FST', 'phone_no' => '0123456789',
            'matric_no' => self::MATRIC, 'email' => self::EMAIL,
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    /** The impostor registers (active at once and signed in); the Owner then suspends the account. */
    private function impostorSuspended(): User
    {
        $this->register('Impostor', 'impostor-pass1')->assertRedirect(route('verification.notice'));
        $this->post('/logout');
        $impostor = User::where('matric_no', self::MATRIC)->firstOrFail();
        $this->actingAs($this->owner)->put(route('owner.users.status', $impostor), ['expected_status' => 'active', 'status' => 'suspended']);
        auth()->logout();

        return $impostor->fresh();
    }

    public function test_after_suspension_the_genuine_student_is_still_blocked_without_a_release(): void
    {
        $this->impostorSuspended();

        $this->register('Aisyah', 'genuine-pass1')
            ->assertSessionHasErrors(['matric_no' => 'This matric number is already registered.', 'email' => 'This email address is already registered.']);
        $this->assertSame(0, User::where('first_name', 'Aisyah')->count(), 'the genuine student could not register');
        $this->assertSame('Impostor', User::where('matric_no', self::MATRIC)->value('first_name'));
    }

    public function test_owner_release_lets_the_genuine_student_register_and_sign_in(): void
    {
        $impostor = $this->impostorSuspended();

        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'released'));
        auth()->logout();

        $released = $impostor->fresh();
        $this->assertSame('suspended', $released->status, 'the impostor record is kept');
        $this->assertTrue($released->identifiersReleased());
        $this->assertNotSame(self::MATRIC, $released->matric_no);
        $this->assertNotSame(self::EMAIL, $released->email);
        $this->assertSame([], \App\Services\AccountService::allowedTargets($released), 'can never be reactivated');

        // The genuine student registers with their own details and is active at once.
        $this->register('Aisyah', 'genuine-pass1')->assertRedirect(route('verification.notice'));
        $genuine = User::where('matric_no', self::MATRIC)->firstOrFail();
        $this->assertSame('active', $genuine->status);
        $this->assertNotSame($impostor->user_id, $genuine->user_id);
        $this->post('/logout');

        // The genuine student signs in; the impostor's password opens nothing.
        $this->post('/login', ['login' => self::MATRIC, 'password' => 'impostor-pass1'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => self::EMAIL, 'password' => 'impostor-pass1'])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->post('/login', ['login' => self::MATRIC, 'password' => 'genuine-pass1'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($genuine->fresh());
    }

    public function test_release_is_audited_without_the_identifiers(): void
    {
        $impostor = $this->impostorSuspended();
        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1']);

        $log = AuditLog::where('action_performed', 'account_identifiers_released')->firstOrFail();
        $this->assertSame($this->owner->user_id, $log->user_id);
        $this->assertSame($impostor->user_id, $log->target_id);
        $this->assertStringNotContainsString(self::MATRIC, json_encode($log->details));
        $this->assertStringNotContainsString('aisyah', json_encode($log->details));
        $this->get(route('owner.users.show', $impostor))->assertSee('Matric number and email released')->assertSee('cannot be reactivated');
    }

    public function test_release_needs_the_identity_confirmation_and_a_suspended_or_rejected_account(): void
    {
        $impostor = $this->impostorSuspended();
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
        $impostor = $this->impostorSuspended();
        $this->actingAs($this->owner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1']);

        $this->put(route('owner.users.status', $impostor), ['expected_status' => 'suspended', 'status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertSame('suspended', $impostor->fresh()->status);
    }

    public function test_only_the_owner_can_release(): void
    {
        $impostor = $this->impostorSuspended();

        foreach ([User::factory()->admin()->create(), User::factory()->create()] as $notOwner) {
            $this->actingAs($notOwner)->post(route('owner.users.release', $impostor), ['confirm_identity_checked' => '1'])->assertForbidden();
        }
        $this->assertFalse($impostor->fresh()->identifiersReleased());
    }

    /** A refused MPP Administrator request can still have its identifiers released. */
    public function test_a_rejected_admin_request_can_still_be_released(): void
    {
        $this->post(route('register.store'), [
            'first_name' => 'Impostor', 'role' => 'admin', 'email' => 'hakim.real@usim.edu.my',
            'password' => 'impostor-pass1', 'password_confirmation' => 'impostor-pass1',
        ])->assertRedirect(route('register.submitted'));
        $request = User::where('email', 'hakim.real@usim.edu.my')->firstOrFail();
        $this->actingAs($this->owner)->post(route('owner.verifications.decide', $request), ['decision' => 'reject']);

        $this->post(route('owner.users.release', $request), ['confirm_identity_checked' => '1'])->assertSessionHas('success');
        $this->assertTrue($request->fresh()->identifiersReleased());
        $this->assertSame('rejected', $request->fresh()->status);
    }
}
