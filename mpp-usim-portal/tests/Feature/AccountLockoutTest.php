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

    /** 22 Nov 2026: an identifier with no account answers exactly like a real one, so the messages never reveal who is registered. */
    public function test_unknown_accounts_show_the_same_messages_as_real_ones(): void
    {
        User::factory()->create(['matric_no' => '1234567']);
        foreach (['1234567', '7777777', 'Nobody@usim.edu.my'] as $login) {
            $this->wrong($login)->assertSessionHasErrors(['login' => self::GENERIC]);
            $this->wrong($login)->assertSessionHasErrors(['login' => self::GENERIC]);
            $this->wrong($login)->assertSessionHasErrors(['login' => User::LOCKED_MESSAGE]);
            $this->post('/login', ['login' => $login, 'password' => UserFactory::plainPassword()])
                ->assertSessionHasErrors(['login' => User::LOCKED_MESSAGE]);
        }
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action_performed', 'account_locked')->count(), 'only the real account is audited');

        // Someone who registers later with that matric number is not locked by the earlier guesses.
        User::factory()->create(['matric_no' => '7777777']);
        $this->post('/login', ['login' => '7777777', 'password' => UserFactory::plainPassword()])->assertRedirect(route('home'));
    }

    /** 22 Nov 2026: the System Owner can unlock a locked account; nobody else can, and the password does not change. */
    public function test_the_owner_can_unlock_a_locked_account(): void
    {
        $owner = User::factory()->owner()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create(['matric_no' => '1234567']);
        $this->wrong();
        $this->wrong();
        $this->wrong();
        $this->assertTrue($student->fresh()->isLockedOut());

        // An administrator or the student cannot unlock.
        $this->actingAs($admin)->post(route('owner.users.unlock', $student))->assertForbidden();
        $this->assertTrue($student->fresh()->isLockedOut());

        $this->actingAs($owner)->get(route('owner.users.index'))->assertSee('>Locked</span>', false);
        $this->get(route('owner.users.show', $student))->assertSee('Locked after 3 wrong passwords')->assertSee('Unlock account');
        $this->post(route('owner.users.unlock', $student))
            ->assertRedirect(route('owner.users.show', $student))->assertSessionHas('success');
        $this->assertFalse($student->fresh()->isLockedOut());
        $this->get(route('owner.users.show', $student))->assertDontSee('Unlock account')->assertSee('Account unlocked by the System Owner');

        $log = AuditLog::where('action_performed', 'account_unlocked')->sole();
        $this->assertSame([$owner->user_id, $student->user_id], [$log->user_id, $log->target_id]);

        // Unlocking again changes nothing and logs nothing.
        $this->post(route('owner.users.unlock', $student))->assertSessionHas('status', 'This account is not locked.');
        $this->assertSame(1, AuditLog::where('action_performed', 'account_unlocked')->count());

        // The student signs in with the same password as before.
        $this->post(route('logout'));
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])->assertRedirect(route('home'));
    }

    /** 22 Nov 2026: a new password set in Settings unlocks the account, like the e-mailed reset. */
    public function test_changing_the_password_in_settings_unlocks_the_account(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567']);
        $this->actingAs($student);  // signed in on another device while someone else types wrong passwords
        $student->forceFill(['failed_login_attempts' => User::MAX_FAILED_LOGINS])->save();

        $this->put(route('account.password.update'), [
            'current_password' => UserFactory::plainPassword(), 'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($student->fresh()->isLockedOut());

        $this->post(route('logout'));
        $this->post('/login', ['login' => '1234567', 'password' => 'Baharu2026x'])->assertRedirect(route('home'));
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
