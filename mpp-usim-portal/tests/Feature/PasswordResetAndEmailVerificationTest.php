<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Mail\AccountMail;
use App\Models\AuditLog;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Decided by the researcher, 18 Nov 2026:
 * 1. Forgot password: a reset link by e-mail to active accounts, single use, 60 minutes.
 * 2. Required e-mail verification at registration: a new student is signed in but sees only
 *    "Check your e-mail" until the link is opened; an administrator request cannot be approved
 *    before it.
 */
class PasswordResetAndEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Baharu2026x';

    private function mailWithSubject(string $subject, User $to): ?AccountMail
    {
        return Mail::sent(AccountMail::class, fn (AccountMail $m) => $m->hasTo($to->email) && $m->subjectLine === $subject)->last();
    }

    private function resetMail(User $user): ?AccountMail
    {
        return $this->mailWithSubject('MPP USIM Portal: reset your password', $user);
    }

    private function tokenFrom(AccountMail $mail): string
    {
        return basename(parse_url($mail->url, PHP_URL_PATH));
    }

    // ---- 1. Forgot password ----

    public function test_sign_in_page_links_to_forgot_password(): void
    {
        $this->get('/login')->assertOk()->assertSee('Forgot password?')->assertSee(route('password.request'));
        $this->get(route('password.request'))->assertOk()->assertSee('Send reset link');
    }

    public function test_a_reset_link_is_e_mailed_to_an_active_account_and_the_answer_reveals_nothing(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->post(route('password.email'), ['login' => '1234567'])
            ->assertSessionHas('status', PasswordResetController::SENT_MESSAGE);

        $mail = $this->resetMail($student);
        $this->assertNotNull($mail);
        $this->assertStringStartsWith(url('/reset-password/'), $mail->url);
        $this->assertStringNotContainsString($student->email, $mail->url, 'no address in the link');
        $this->assertStringNotContainsString('1234567', $mail->url);
        $mail->assertSeeInText($mail->url); // the plain-text link is not HTML-escaped

        // The stored token is a hash, not the token in the e-mail.
        $stored = DB::table('password_reset_tokens')->where('email', $student->email)->value('token');
        $this->assertNotSame($this->tokenFrom($mail), $stored);

        $log = AuditLog::where('action_performed', 'password_reset_requested')->sole();
        $this->assertSame($student->user_id, (int) $log->target_id);
        $this->assertStringNotContainsString($this->tokenFrom($mail), json_encode($log->details));
    }

    public function test_unknown_pending_and_suspended_accounts_get_the_same_answer_and_no_e_mail(): void
    {
        Mail::fake();
        User::factory()->admin()->pending()->create(['email' => 'pending@usim.edu.my']);
        User::factory()->status(User::STATUS_SUSPENDED)->create(['matric_no' => '7654321']);

        foreach (['9999999', 'nobody@usim.edu.my', 'pending@usim.edu.my', '7654321'] as $login) {
            $this->post(route('password.email'), ['login' => $login])
                ->assertSessionHas('status', PasswordResetController::SENT_MESSAGE);
        }

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_repeated_requests_do_not_flood_the_mailbox(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('password.email'), ['login' => '1234567'])->assertSessionHas('status');
        }

        $this->assertCount(1, Mail::sent(AccountMail::class, fn (AccountMail $m) => $m->hasTo($student->email)));
    }

    public function test_the_link_sets_a_new_password_once_and_signs_out_every_device(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $student->user_id, 'payload' => '', 'last_activity' => time()]);

        $this->post(route('password.email'), ['login' => '1234567']);
        $token = $this->tokenFrom($this->resetMail($student));

        $this->get(route('password.reset', $token))->assertOk()->assertSee('Choose a new password');
        $this->post(route('password.update'), [
            'token' => $token, 'login' => '1234567',
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect(route('login'))->assertSessionHas('status', fn ($m) => str_contains($m, 'Your password was changed'));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $student->user_id)->count());
        $this->assertNotNull($this->mailWithSubject('MPP USIM Portal: your password was changed', $student));
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'password_reset', 'target_id' => $student->user_id]);

        // The old password no longer works; the new one does.
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => '1234567', 'password' => self::NEW_PASSWORD])->assertRedirect(route('home'));
        $this->post(route('logout'));

        // The same link cannot be used twice.
        $this->post(route('password.update'), [
            'token' => $token, 'login' => '1234567',
            'password' => 'Lagi2026xyz', 'password_confirmation' => 'Lagi2026xyz',
        ])->assertSessionHasErrors('login');
    }

    public function test_a_link_does_not_work_for_another_account_or_after_60_minutes(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);
        User::factory()->create(['matric_no' => '7654321']);

        $this->post(route('password.email'), ['login' => '1234567']);
        $token = $this->tokenFrom($this->resetMail($student));
        $form = ['token' => $token, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];

        $this->post(route('password.update'), $form + ['login' => '7654321'])->assertSessionHasErrors('login');
        $this->post(route('password.update'), array_merge($form, ['login' => '1234567', 'token' => str_repeat('a', 64)]))->assertSessionHasErrors('login');

        $this->travel(61)->minutes();
        $this->post(route('password.update'), $form + ['login' => '1234567'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])->assertRedirect(route('home'));
    }

    public function test_the_new_password_follows_the_registration_rules(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);
        $this->post(route('password.email'), ['login' => '1234567']);
        $token = $this->tokenFrom($this->resetMail($student));

        $this->post(route('password.update'), ['token' => $token, 'login' => '1234567', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post(route('password.update'), ['token' => $token, 'login' => '1234567', 'password' => self::NEW_PASSWORD, 'password_confirmation' => 'Different123'])
            ->assertSessionHasErrors('password');
    }

    public function test_resetting_through_the_e_mail_also_confirms_the_address(): void
    {
        Mail::fake();
        $student = User::factory()->unverified()->create(['matric_no' => '1234567']);
        $this->post(route('password.email'), ['login' => '1234567']);
        $token = $this->tokenFrom($this->resetMail($student));

        $this->post(route('password.update'), ['token' => $token, 'login' => '1234567', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD]);

        $this->assertTrue($student->fresh()->hasVerifiedEmail());
    }

    // ---- 2. E-mail verification ----

    private function registerStudent(): User
    {
        $this->post('/register', [
            'first_name' => 'Aisyah', 'last_name' => 'Rahman', 'role' => 'student', 'faculty' => 'FST', 'phone_no' => '0123456789', 'matric_no' => '1234567',
            'email' => 'aisyah@raudah.usim.edu.my', 'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ])->assertRedirect(route('verification.notice'));

        return User::where('email', 'aisyah@raudah.usim.edu.my')->firstOrFail();
    }

    private function verifyMail(User $user): ?AccountMail
    {
        return $this->mailWithSubject('MPP USIM Portal: confirm your e-mail address', $user);
    }

    public function test_a_new_student_must_confirm_the_e_mail_before_using_the_portal(): void
    {
        Mail::fake();
        $student = $this->registerStudent();
        $this->assertFalse($student->hasVerifiedEmail());

        $mail = $this->verifyMail($student);
        $this->assertNotNull($mail, 'confirmation e-mail sent at registration');
        $mail->assertSeeInText($mail->url); // plain text: "&" in the signed link is not escaped
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'email_verification_sent', 'target_id' => $student->user_id]);

        // Every portal page leads back to "Check your e-mail"; signing out still works.
        foreach (['student.home', 'proposals.index', 'volunteer.index', 'announcements.index', 'notifications.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('verification.notice'));
        }
        $this->post(route('proposals.store'), [])->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('aisyah@raudah.usim.edu.my');

        $this->get($mail->url)->assertRedirect(route('home'))->assertSessionHas('success');
        $this->assertTrue($student->fresh()->hasVerifiedEmail());
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'email_verified', 'target_id' => $student->user_id]);
        // The message survives the hop through /home to the student home.
        $this->actingAs($student->fresh())->get(route('home'))->assertRedirect(route('student.home'));
        $this->get(route('student.home'))->assertOk()->assertSee('Your e-mail address is confirmed');
        $this->get(route('verification.notice'))->assertRedirect(route('home'));
    }

    public function test_an_unconfirmed_student_can_ask_for_a_new_link_and_sign_out(): void
    {
        Mail::fake();
        $student = $this->registerStudent();

        $this->post(route('verification.resend'))->assertSessionHas('status', fn ($m) => str_contains($m, 'aisyah@raudah.usim.edu.my'));
        $this->assertCount(2, Mail::sent(AccountMail::class, fn (AccountMail $m) => $m->hasTo($student->email)));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_link_works_on_another_device_where_nobody_is_signed_in(): void
    {
        Mail::fake();
        $student = $this->registerStudent();
        $url = $this->verifyMail($student)->url;
        $this->post(route('logout'));

        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('status', fn ($m) => str_contains($m, 'You can now sign in'));
        $this->assertTrue($student->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_expired_or_outdated_links_confirm_nothing(): void
    {
        Mail::fake();
        $student = $this->registerStudent();
        $url = $this->verifyMail($student)->url;
        $this->post(route('logout'));

        // Changed signature, and a link for another account built from this one.
        $this->get($url.'x')->assertRedirect(route('verification.resend-form'))->assertSessionHasErrors('link');
        $other = User::factory()->unverified()->create();
        $this->get(str_replace('/verify-email/'.$student->user_id.'/', '/verify-email/'.$other->user_id.'/', $url))
            ->assertRedirect(route('verification.resend-form'));
        // The address changed after the link was sent.
        DB::table('users')->where('user_id', $student->user_id)->update(['email' => 'lain@raudah.usim.edu.my']);
        $this->get($url)->assertRedirect(route('verification.resend-form'))->assertSessionHasErrors('link');
        DB::table('users')->where('user_id', $student->user_id)->update(['email' => 'aisyah@raudah.usim.edu.my']);
        // Older than 24 hours.
        $this->travel(25)->hours();
        $this->get($url)->assertRedirect(route('verification.resend-form'))->assertSessionHasErrors('link');

        $this->assertFalse($student->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_an_administrator_request_can_be_approved_only_after_the_e_mail_is_confirmed(): void
    {
        Mail::fake();
        $owner = User::factory()->owner()->create();
        $this->post('/register', [
            'first_name' => 'Hakim', 'role' => 'admin', 'email' => 'hakim@usim.edu.my',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ])->assertRedirect(route('register.submitted'));
        $this->assertGuest();
        $admin = User::where('email', 'hakim@usim.edu.my')->firstOrFail();
        $url = $this->verifyMail($admin)->url;

        $this->actingAs($owner)->get(route('owner.verifications.show', $admin))->assertOk()->assertSee('Not yet');
        $this->post(route('owner.verifications.decide', $admin), ['decision' => 'approve'])
            ->assertSessionHasErrors(['decision' => 'This person has not confirmed their e-mail address yet, so the account cannot be activated. They can ask for a new confirmation link from the sign-in page.']);
        $this->assertSame(User::STATUS_PENDING, $admin->fresh()->status);
        auth()->logout();

        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('status', fn ($m) => str_contains($m, 'waiting for the System Owner'));

        $this->actingAs($owner)->post(route('owner.verifications.decide', $admin), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(User::STATUS_ACTIVE, $admin->fresh()->status);
    }

    public function test_the_signed_out_resend_form_answers_the_same_and_sends_only_when_waiting(): void
    {
        Mail::fake();
        $waiting = User::factory()->admin()->pending()->unverified()->create(['email' => 'waiting@usim.edu.my']);
        User::factory()->admin()->pending()->create(['email' => 'done@usim.edu.my']);

        foreach (['waiting@usim.edu.my', 'done@usim.edu.my', 'nobody@usim.edu.my'] as $login) {
            $this->post(route('verification.resend'), ['login' => $login])
                ->assertSessionHas('status', EmailVerificationController::RESENT_MESSAGE);
        }

        Mail::assertSentCount(1);
        $this->assertNotNull($this->verifyMail($waiting));
        $this->get(route('verification.resend-form'))->assertOk();
    }

    public function test_the_owner_cannot_reactivate_a_rejected_account_whose_e_mail_was_never_confirmed(): void
    {
        $owner = User::factory()->owner()->create();
        $rejected = User::factory()->unverified()->status(User::STATUS_REJECTED)->create();

        $this->actingAs($owner)->put(route('owner.users.status', $rejected), ['expected_status' => 'rejected', 'status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertSame(User::STATUS_REJECTED, $rejected->fresh()->status);
    }
}
