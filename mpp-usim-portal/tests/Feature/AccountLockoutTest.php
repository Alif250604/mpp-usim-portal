<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** 20 Nov 2026: three wrong passwords lock the account until its password is reset. */
class AccountLockoutTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = 'Invalid credentials. Check your details and try again.';

    private function wrong(string $login = '1234567'): \Illuminate\Testing\TestResponse
    {
        return $this->post('/login', ['login' => $login, 'password' => 'Wrong-pass-1']);
    }

    public function test_the_third_wrong_password_locks_the_account_even_for_the_right_password(): void
    {
        $student = User::factory()->create(['matric_no' => '1234567']);
        $this->get('/login')->assertSee('After 3 wrong passwords the account is locked until its password is reset.');

        $this->wrong()->assertSessionHasErrors(['login' => self::GENERIC]);
        $this->wrong()->assertSessionHasErrors(['login' => self::GENERIC]);
        $this->wrong()->assertSessionHasErrors(['login' => User::LOCKED_MESSAGE]);
        $this->assertTrue($student->fresh()->isLockedOut());

        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])
            ->assertSessionHasErrors(['login' => User::LOCKED_MESSAGE]);
        $this->assertGuest();

        // The e-mail address finds the same locked account.
        $this->post('/login', ['login' => $student->email, 'password' => UserFactory::plainPassword()])
            ->assertSessionHasErrors(['login' => User::LOCKED_MESSAGE]);
        $this->assertGuest();

        $log = AuditLog::where('action_performed', 'account_locked')->sole();
        $this->assertSame($student->user_id, $log->target_id);
        $this->assertNull($log->user_id, 'whoever typed the passwords is unknown');
    }

    public function test_a_correct_sign_in_before_the_third_attempt_starts_the_count_again(): void
    {
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->wrong();
        $this->wrong();
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])->assertRedirect(route('home'));
        $this->assertSame(0, $student->fresh()->failed_login_attempts);
        $this->post(route('logout'));

        $this->wrong()->assertSessionHasErrors(['login' => self::GENERIC]);
        $this->wrong()->assertSessionHasErrors(['login' => self::GENERIC]);
        $this->assertFalse($student->fresh()->isLockedOut());
    }

    public function test_unknown_accounts_keep_the_generic_message(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->wrong('7777777')->assertSessionHasErrors(['login' => self::GENERIC]);
        }
    }

    public function test_resetting_the_password_unlocks_the_account(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);
        $this->wrong();
        $this->wrong();
        $this->wrong();
        $this->assertTrue($student->fresh()->isLockedOut());

        // A locked student can still ask for the reset link.
        $this->post(route('password.email'), ['login' => '1234567'])->assertSessionHasNoErrors();

        $token = Password::broker()->createToken($student->fresh());
        $this->post(route('password.update'), [
            'token' => $token, 'login' => '1234567', 'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x',
        ])->assertRedirect(route('login'));

        $this->assertFalse($student->fresh()->isLockedOut());
        $this->post('/login', ['login' => '1234567', 'password' => 'Baharu2026x'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($student);
    }
}
