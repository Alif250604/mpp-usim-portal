<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Mail\NotificationMail;
use App\Mail\SignInAlertMail;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VolunteerProgram;
use App\Services\AccountService;
use App\Services\ProposalService;
use App\Services\VolunteerService;
use App\Support\DeviceSummary;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Decided by the researcher, 18 Nov 2026:
 * 1. a sign-in confirmation e-mail after every successful sign-in;
 * 2. e-mails for updates that had none: review started, volunteer cancellation, volunteer
 *    program details changed, account reactivated, account type changed.
 */
class SignInAndUpdateEmailTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    // ---- 1. Sign-in confirmation ----

    public function test_a_successful_sign_in_emails_the_account_holder_with_time_device_and_ip(): void
    {
        Mail::fake();
        $student = User::factory()->create(['matric_no' => '1234567', 'first_name' => 'Aisyah']);

        $this->withHeader('User-Agent', self::CHROME_WINDOWS)
            ->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])
            ->assertRedirect(route('home'));

        Mail::assertSent(SignInAlertMail::class, function (SignInAlertMail $mail) use ($student) {
            $html = $mail->render();

            return $mail->hasTo($student->email)
                && $mail->hasSubject('MPP USIM Portal: new sign-in to your account')
                && $mail->device === 'Chrome on Windows'
                && $mail->ipAddress === '127.0.0.1'
                && str_contains($html, 'Hello Aisyah')
                && str_contains($html, '(Malaysia time)')
                && str_contains($html, 'If this wasn')
                && ! str_contains($html, 'AppleWebKit');
        });
        // A sign-in is not an in-app notification.
        $this->assertSame(0, UserNotification::count());
    }

    public function test_a_wrong_password_or_an_inactive_account_sends_no_sign_in_email(): void
    {
        Mail::fake();
        User::factory()->create(['matric_no' => '1234567']);
        User::factory()->admin()->status(User::STATUS_PENDING)->create(['email' => 'pending@usim.edu.my']);

        $this->post('/login', ['login' => '1234567', 'password' => 'Wrong-password-1']);
        $this->post('/login', ['login' => 'pending@usim.edu.my', 'password' => UserFactory::plainPassword()]);

        Mail::assertNothingSent();
    }

    public function test_the_sign_in_email_is_queued_and_can_be_switched_off(): void
    {
        Queue::fake();
        User::factory()->create(['matric_no' => '1234567']);
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()]);
        Queue::assertPushed(\App\Jobs\SendSignInAlert::class, 1);

        $this->post(route('logout'));
        config(['portal.sign_in_alerts' => false]);
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()]);
        Queue::assertPushed(\App\Jobs\SendSignInAlert::class, 1);
    }

    public function test_a_failing_mail_server_does_not_block_the_sign_in(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        User::factory()->create(['matric_no' => '1234567']);

        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])
            ->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_device_summary_only_returns_known_names(): void
    {
        $this->assertSame('Chrome on Windows', DeviceSummary::from(self::CHROME_WINDOWS));
        $this->assertSame('Safari on iPhone', DeviceSummary::from('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'));
        $this->assertSame('Microsoft Edge on Windows', DeviceSummary::from('Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36 Edg/131.0'));
        $this->assertSame('An unknown browser on an unknown device', DeviceSummary::from('<script>alert(1)</script>'));
        $this->assertSame('An unknown browser on an unknown device', DeviceSummary::from(null));
    }

    // ---- 2. Update e-mails ----

    private function sentTo(User $user, string $type): bool
    {
        return UserNotification::where('user_id', $user->getKey())->where('type', $type)->exists()
            && Mail::sent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($user->email)
                && $m->notification->type === $type)->isNotEmpty();
    }

    public function test_starting_a_review_tells_the_student(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $proposal = Proposal::factory()->create(['user_id' => $student->getKey(), 'status' => ProposalStatus::Pending]);

        Mail::fake();
        app(ProposalService::class)->startReview($admin, $proposal->getKey(), $proposal->submission_version);

        $this->assertTrue($this->sentTo($student, 'proposal_review_started'));
        Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($admin->email));
    }

    public function test_cancelling_a_volunteer_registration_confirms_by_email(): void
    {
        $student = User::factory()->create();
        $program = VolunteerProgram::factory()->create();
        $service = app(VolunteerService::class);
        $service->register($student, $program->getKey());

        Mail::fake();
        $service->cancel($student, $program->getKey());

        $this->assertTrue($this->sentTo($student, 'volunteer_cancelled'));
    }

    public function test_changing_program_details_tells_only_students_still_registered(): void
    {
        $admin = User::factory()->admin()->create();
        [$staying, $leaving, $never] = User::factory()->count(3)->create()->all();
        $program = VolunteerProgram::factory()->create(['slots' => 5]);
        $service = app(VolunteerService::class);
        $service->register($staying, $program->getKey());
        $service->register($leaving, $program->getKey());
        $service->cancel($leaving, $program->getKey());

        Mail::fake();
        $service->updateDetails($admin, $program->getKey(), [
            'registered_message' => 'Bring gloves.',
            'group_link' => 'https://chat.whatsapp.com/AbCdEfGh123456',
        ], null, false);

        $this->assertTrue($this->sentTo($staying, 'volunteer_program_updated'));
        Mail::assertSentCount(1);
        // The e-mail never carries the message or the group link.
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => ! str_contains($m->render(), 'Bring gloves')
            && ! str_contains($m->render(), 'chat.whatsapp.com'));

        // Saving the same details again changes nothing and sends nothing.
        $service->updateDetails($admin, $program->getKey(), [
            'registered_message' => 'Bring gloves.',
            'group_link' => 'https://chat.whatsapp.com/AbCdEfGh123456',
        ], null, false);
        Mail::assertSentCount(1);
    }

    public function test_reactivating_a_suspended_account_tells_the_user_but_suspending_does_not(): void
    {
        $owner = User::factory()->owner()->create();
        $student = User::factory()->create();
        $service = app(AccountService::class);

        Mail::fake();
        $service->changeStatus($owner, $student->getKey(), User::STATUS_ACTIVE, User::STATUS_SUSPENDED);
        Mail::assertNothingSent();

        $service->changeStatus($owner, $student->getKey(), User::STATUS_SUSPENDED, User::STATUS_ACTIVE);
        $this->assertTrue($this->sentTo($student, 'account_reactivated'));
    }

    public function test_changing_the_account_type_tells_the_user_the_new_type(): void
    {
        $owner = User::factory()->owner()->create();
        $admin = User::factory()->admin()->create(['matric_no' => '7654321']);

        Mail::fake();
        app(AccountService::class)->changeRole($owner, $admin->getKey(), User::ROLE_ADMIN, User::ROLE_STUDENT);

        $this->assertTrue($this->sentTo($admin, 'account_role_changed'));
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => str_contains($m->render(), 'Your account type was changed to Student.'));
    }
}
