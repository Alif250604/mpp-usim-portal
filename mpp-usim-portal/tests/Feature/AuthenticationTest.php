<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Journey 1: AUTH-01, AUTH-05, AUTH-06, TC-01 .. TC-03, blueprint checks 4 and 18. */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_in_page_offers_registration(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Matric number or email')
            ->assertSee('Register an account');
    }

    public function test_tc01_active_student_signs_in_with_matric_number_and_reaches_student_home(): void
    {
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->post('/login', ['login' => '1234567', 'password' => $this->pw()])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($student);
        $this->get(route('home'))->assertRedirect(route('student.home'));
        $this->get(route('student.home'))->assertOk()->assertSee('Welcome, '.$student->first_name);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $student->user_id, 'action_performed' => 'login', 'target_entity' => 'user']);
    }

    public function test_student_can_also_sign_in_with_email_in_any_letter_case(): void
    {
        $student = User::factory()->create(['email' => 'aisyah@raudah.usim.edu.my']);

        $this->post('/login', ['login' => '  Aisyah@RAUDAH.usim.edu.my ', 'password' => $this->pw()]);

        $this->assertAuthenticatedAs($student);
    }

    public function test_admin_without_matric_signs_in_with_email_and_lands_on_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'hakim@usim.edu.my']);

        $this->post('/login', ['login' => 'hakim@usim.edu.my', 'password' => $this->pw()])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('home'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_never_matches_by_name(): void
    {
        $user = User::factory()->create(['first_name' => 'Farid']);

        $this->post('/login', ['login' => 'Farid', 'password' => $this->pw()])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->assertNotNull($user);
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
        $this->post('/login', ['login' => '9999999', 'password' => 'whatever1'])
            ->assertSessionHasErrors(['login' => 'Invalid credentials. Check your details and try again.']);
        $this->post('/login', ['login' => 'nobody@usim.edu.my', 'password' => 'whatever1'])
            ->assertSessionHasErrors(['login' => 'Invalid credentials. Check your details and try again.']);

        $this->assertGuest();
    }

    public function test_tc03_pending_account_is_refused_after_correct_credentials(): void
    {
        User::factory()->pending()->create(['matric_no' => '1234567']);

        $this->from('/login')->post('/login', ['login' => '1234567', 'password' => $this->pw()])
            ->assertRedirect('/login')
            ->assertSessionHas('account_status', 'pending');

        $this->assertGuest();
        $this->get('/login')->assertSee('Your account is awaiting verification.');
    }

    public function test_rejected_and_suspended_accounts_are_blocked_with_status_message(): void
    {
        User::factory()->status('rejected')->create(['matric_no' => '1111111']);
        User::factory()->status('suspended')->create(['matric_no' => '2222222']);

        $this->post('/login', ['login' => '1111111', 'password' => $this->pw()])->assertSessionHas('account_status', 'rejected');
        $this->assertGuest();

        $this->post('/login', ['login' => '2222222', 'password' => $this->pw()])->assertSessionHas('account_status', 'suspended');
        $this->assertGuest();
    }

    public function test_pending_status_is_not_revealed_when_password_is_wrong(): void
    {
        User::factory()->pending()->create(['matric_no' => '1234567']);

        $this->post('/login', ['login' => '1234567', 'password' => 'wrong-pass1'])
            ->assertSessionHasErrors('login')
            ->assertSessionMissing('account_status');
    }

    public function test_owner_lands_on_owner_dashboard(): void
    {
        $owner = User::factory()->owner()->create();

        $this->post('/login', ['login' => $owner->email, 'password' => $this->pw()]);
        $this->get(route('home'))->assertRedirect(route('owner.dashboard'));
        $this->get(route('owner.dashboard'))->assertOk()->assertSee('System Owner dashboard');
    }

    public function test_sign_in_is_rate_limited_after_five_failed_attempts(): void
    {
        // A real account is locked after 3 (AccountLockoutTest); the 5-attempt wait covers unknown identifiers too.
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => '1234567', 'password' => 'wrong-pass1']);
        }

        User::factory()->create(['matric_no' => '1234567']);
        $this->post('/login', ['login' => '1234567', 'password' => $this->pw()])->assertSessionHasErrors('login');

        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_guest_is_sent_to_sign_in_with_a_message(): void
    {
        $this->get(route('student.home'))->assertRedirect(route('login'));
        $this->get('/login')->assertSee('Please sign in to continue.');
    }

    /** Session expiry: the user returns to the page they were trying to open. */
    public function test_after_sign_in_the_user_returns_to_the_page_they_asked_for(): void
    {
        User::factory()->admin()->create(['email' => 'admin@usim.edu.my']);

        $this->get('/admin/aduan')->assertRedirect(route('login'));
        $this->post('/login', ['login' => 'admin@usim.edu.my', 'password' => $this->pw()])
            ->assertRedirect(url('/admin/aduan'));
    }

    /**
     * Walkthrough 17 Nov 2026: a page remembered from someone else on the same browser sent the
     * next person to "Access denied". A page the new role may not open is ignored.
     */
    public function test_a_remembered_page_for_another_role_is_ignored_at_sign_in(): void
    {
        User::factory()->owner()->create(['email' => 'owner@usim.edu.my']);
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->get('/admin/aduan')->assertRedirect(route('login'));
        $this->post('/login', ['login' => 'owner@usim.edu.my', 'password' => $this->pw()])
            ->assertRedirect(route('home'));
        $this->assertNull(session('url.intended'), 'the remembered page is used up');

        $this->post('/logout');
        $this->get('/owner/users')->assertRedirect(route('login'));
        $this->post('/login', ['login' => '1234567', 'password' => $this->pw()])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_a_remembered_page_on_another_host_or_unknown_path_is_ignored(): void
    {
        User::factory()->create(['matric_no' => '1234567']);

        foreach (['https://evil.example/student', url('/no-such-page')] as $remembered) {
            $this->withSession(['url.intended' => $remembered])
                ->post('/login', ['login' => '1234567', 'password' => $this->pw()])
                ->assertRedirect(route('home'));
            $this->post('/logout');
        }
    }

    public function test_sign_out_ends_the_session_and_is_audited(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $student->user_id, 'action_performed' => 'logout']);
    }

    /** Blueprint check 4: suspended accounts lose access even with an existing session. */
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

    /** Blueprint check 18: password_hash mapping works end to end and hides credentials. */
    public function test_password_hash_mapping_hashing_and_serialisation(): void
    {
        $user = User::factory()->create(['password_hash' => 'Secret123x']);

        $raw = $user->getRawOriginal('password_hash');
        $this->assertNotSame('Secret123x', $raw);
        $this->assertStringStartsWith('$2y$', $raw);
        $this->assertSame('password_hash', $user->getAuthPasswordName());
        $this->assertArrayNotHasKey('password_hash', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());

        $this->post('/login', ['login' => $user->email, 'password' => 'Secret123x']);
        $this->assertAuthenticatedAs($user);
    }
}
