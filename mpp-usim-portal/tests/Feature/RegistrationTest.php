<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Journey 1: AUTH-02, AUTH-03 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function validStudent(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Aisyah',
            'last_name' => 'Rahman',
            'role' => 'student',
            'faculty' => 'FSU',
            'phone_no' => '012-345 6789',
            'matric_no' => '1234567',
            'email' => 'aisyah@raudah.usim.edu.my',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ], $overrides);
    }

    /** Decided by the researcher, 18 Nov 2026: students are active at once and signed straight in. */
    public function test_student_registration_creates_an_active_account_and_signs_in(): void
    {
        $this->post('/register', $this->validStudent())
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('success');

        $user = User::where('email', 'aisyah@raudah.usim.edu.my')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('student', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertNull($user->verified_by); // nobody verified it
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->user_id, 'action_performed' => 'account_registered']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->user_id, 'action_performed' => 'login']);
        // Signed in, but the portal stays closed until the e-mail address is confirmed.
        $this->assertNull($user->email_verified_at);
        $this->get(route('student.home'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Check your e-mail');
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($user->fresh())->get(route('student.home'))->assertOk();

        // Next time they sign in normally with the matric number.
        $this->post('/logout');
        $this->post('/login', ['login' => '1234567', 'password' => 'Secret123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_registration_stays_pending_and_does_not_sign_in(): void
    {
        $this->post('/register', $this->validStudent(['role' => 'admin', 'matric_no' => '', 'email' => 'hakim@usim.edu.my']))
            ->assertRedirect(route('register.submitted'));

        $this->assertGuest();
        $admin = User::where('email', 'hakim@usim.edu.my')->firstOrFail();
        $this->assertSame('pending', $admin->status);

        $this->post('/login', ['login' => 'hakim@usim.edu.my', 'password' => 'Secret123']);
        $this->assertGuest();
    }

    public function test_awaiting_verification_page_explains_owner_review(): void
    {
        $this->post('/register', $this->validStudent(['role' => 'admin', 'matric_no' => '', 'email' => 'hakim@usim.edu.my']));

        $this->get(route('register.submitted'))
            ->assertOk()
            ->assertSee('Registration received')
            ->assertSee('System Owner review')
            ->assertSee('Access is not active yet');
    }

    public function test_awaiting_page_cannot_be_opened_directly(): void
    {
        $this->get(route('register.submitted'))->assertRedirect(route('login'));
    }

    public function test_students_must_provide_a_matric_number(): void
    {
        $this->from('/register')->post('/register', $this->validStudent(['matric_no' => '']))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['matric_no' => 'Students must enter their matric number.']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_admin_registration_does_not_require_matric_number(): void
    {
        $this->post('/register', $this->validStudent(['role' => 'admin', 'matric_no' => '', 'email' => 'admin@raudah.usim.edu.my']))
            ->assertRedirect(route('register.submitted'));

        $this->assertDatabaseHas('users', ['email' => 'admin@raudah.usim.edu.my', 'role' => 'admin', 'status' => 'pending', 'matric_no' => null]);
    }

    public function test_nobody_can_register_as_owner(): void
    {
        $this->post('/register', $this->validStudent(['role' => 'owner']))
            ->assertSessionHasErrors('role');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_status_cannot_be_injected_through_the_form(): void
    {
        // An MPP Administrator request cannot make itself active or verified.
        $this->post('/register', $this->validStudent([
            'role' => 'admin', 'matric_no' => '', 'email' => 'hakim@usim.edu.my',
            'status' => 'active', 'verified_by' => 1, 'verified_at' => '2026-01-01 00:00:00',
        ]));

        $user = User::firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertSame('admin', $user->role);
        $this->assertNull($user->verified_by);
        $this->assertNull($user->verified_at);
        $this->assertGuest();
    }

    public function test_duplicate_email_and_matric_are_rejected(): void
    {
        User::factory()->create(['email' => 'aisyah@raudah.usim.edu.my', 'matric_no' => '1234567']);

        $this->post('/register', $this->validStudent())
            ->assertSessionHasErrors([
                'email' => 'This email address is already registered.',
                'matric_no' => 'This matric number is already registered.',
            ]);
    }

    public function test_weak_or_mismatched_password_is_rejected_and_never_echoed(): void
    {
        $this->from('/register')->post('/register', $this->validStudent(['password' => 'short', 'password_confirmation' => 'other']))
            ->assertSessionHasErrors('password')
            ->assertSessionHasInput('first_name', 'Aisyah')
            ->assertSessionMissing('_old_input.password');

        $this->get('/register')->assertDontSee('value="short"', false);
    }

    public function test_last_name_is_optional(): void
    {
        $this->post('/register', $this->validStudent(['last_name' => '']))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'aisyah@raudah.usim.edu.my', 'last_name' => null]);
    }

    public function test_registration_page_lists_required_fields(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('First name')
            ->assertSee('Matric number')
            ->assertSee('Email address')
            ->assertSee('Submit registration');
    }

    public function test_non_usim_email_is_rejected(): void
    {
        foreach (['aisyah@gmail.com', 'aisyah@usim.edu.my.evil.com', 'aisyah@notusim.edu.my'] as $email) {
            $this->post('/register', $this->validStudent(['email' => $email]))
                ->assertSessionHasErrors(['email' => User::EMAIL_RULE_MESSAGE]);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_usim_staff_and_student_domains_are_accepted(): void
    {
        $this->post('/register', $this->validStudent(['email' => 'aisyah@RAUDAH.usim.edu.my']))->assertSessionHasNoErrors();
        $this->post('/logout'); // the student was signed straight in
        $this->post('/register', $this->validStudent([
            'role' => 'admin', 'matric_no' => '', 'email' => 'hakim@usim.edu.my',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'aisyah@raudah.usim.edu.my']);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_matric_number_must_be_exactly_seven_digits(): void
    {
        foreach (['123456', '12345678', 'A123456', '123 456'] as $matric) {
            $this->post('/register', $this->validStudent(['matric_no' => $matric]))
                ->assertSessionHasErrors(['matric_no' => User::MATRIC_RULE_MESSAGE]);
        }

        $this->assertDatabaseCount('users', 0);
    }
}
