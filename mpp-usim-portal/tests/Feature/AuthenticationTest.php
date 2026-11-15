<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Journey 1: AUTH-01, AUTH-05, AUTH-06 and TC-01 .. TC-03 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_in_page_offers_registration(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Matric number / Portal ID')
            ->assertSee('Register an account');
    }

    public function test_tc01_active_student_signs_in_with_matric_number_and_reaches_student_home(): void
    {
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->post('/login', ['login' => '1234567', 'password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($student);

        $this->get(route('home'))->assertRedirect(route('student.home'));
        $this->get(route('student.home'))->assertOk()->assertSee('Welcome, '.$student->first_name);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $student->user_id, 'action_performed' => 'login']);
    }

    public function test_tc02_wrong_password_shows_generic_message(): void
    {
        User::factory()->create(['matric_no' => '1234567']);

        $this->from('/login')->post('/login', ['login' => '1234567', 'password' => 'wrong-pass1'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['login' => 'Invalid credentials. Check your details and try again.']);

        $this->assertGuest();
    }

    public function test_unknown_identifier_gets_the_same_generic_message(): void
    {
        $this->from('/login')->post('/login', ['login' => '9999999', 'password' => 'whatever1'])
            ->assertSessionHasErrors(['login' => 'Invalid credentials. Check your details and try again.']);

        $this->assertGuest();
    }

    public function test_tc03_pending_account_is_refused_after_correct_credentials(): void
    {
        User::factory()->pending()->create(['matric_no' => '1234567']);

        $this->from('/login')->post('/login', ['login' => '1234567', 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHas('account_status', 'pending');

        $this->assertGuest();
        $this->get('/login')->assertSee('Your account is awaiting verification.');
    }

    public function test_rejected_and_suspended_accounts_are_blocked_with_status_message(): void
    {
        User::factory()->status('rejected')->create(['matric_no' => '1111111']);
        User::factory()->status('suspended')->create(['matric_no' => '2222222']);

        $this->post('/login', ['login' => '1111111', 'password' => 'password'])->assertSessionHas('account_status', 'rejected');
        $this->assertGuest();

        $this->post('/login', ['login' => '2222222', 'password' => 'password'])->assertSessionHas('account_status', 'suspended');
        $this->assertGuest();
    }

    public function test_pending_status_is_not_revealed_when_password_is_wrong(): void
    {
        User::factory()->pending()->create(['matric_no' => '1234567']);

        $this->post('/login', ['login' => '1234567', 'password' => 'wrong-pass1'])
            ->assertSessionHasErrors('login')
            ->assertSessionMissing('account_status');
    }

    public function test_admin_signs_in_with_portal_id_and_lands_on_admin_dashboard(): void
    {
        $admin = User::factory()->admin('ADM0001')->create();

        $this->post('/login', ['login' => 'adm0001', 'password' => 'password'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('home'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_cannot_sign_in_with_a_matric_number(): void
    {
        User::factory()->admin('ADM0001')->create(['matric_no' => '1230999']);

        $this->post('/login', ['login' => '1230999', 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_owner_lands_on_owner_dashboard(): void
    {
        User::factory()->owner('OWN0001')->create();

        $this->post('/login', ['login' => 'OWN0001', 'password' => 'password']);
        $this->get(route('home'))->assertRedirect(route('owner.dashboard'));
        $this->get(route('owner.dashboard'))->assertOk()->assertSee('System Owner dashboard');
    }

    public function test_sign_in_is_rate_limited_after_five_failed_attempts(): void
    {
        User::factory()->create(['matric_no' => '1234567']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => '1234567', 'password' => 'wrong-pass1']);
        }

        // Even the correct password is refused while locked out.
        $this->post('/login', ['login' => '1234567', 'password' => 'password'])
            ->assertSessionHasErrors('login');

        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_guest_is_sent_to_sign_in_with_a_message(): void
    {
        $this->get(route('student.home'))->assertRedirect(route('login'));
        $this->get('/login')->assertSee('Please sign in to continue.');
    }

    public function test_sign_out_ends_the_session_and_is_audited(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $student->user_id, 'action_performed' => 'logout']);
    }

    public function test_signed_in_user_suspended_mid_session_is_signed_out_on_next_request(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student);

        $student->forceFill(['status' => 'suspended'])->save();

        $this->get(route('student.home'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('account_status', 'suspended');
        $this->assertGuest();
    }

    public function test_signed_in_user_visiting_sign_in_goes_to_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect(route('home'));
    }

    public function test_password_hash_is_bcrypt_not_plain_text(): void
    {
        $user = User::factory()->create(['password_hash' => 'Secret123']);

        $this->assertNotSame('Secret123', $user->getRawOriginal('password_hash'));
        $this->assertStringStartsWith('$2y$', $user->getRawOriginal('password_hash'));
    }
}
