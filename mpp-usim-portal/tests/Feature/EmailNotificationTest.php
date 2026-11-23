<?php

namespace Tests\Feature;

use Tests\Concerns\OpensProposalPhase;
use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Jobs\SendNotificationEmail;
use App\Mail\NotificationMail;
use App\Models\EAduan;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * E-mail copies of in-app notifications (thesis: SMTP mail service for e-mail notifications;
 * built 17 Nov 2026). Queued after commit; no record content in the e-mail; a mail failure
 * never breaks the saved action.
 */
class EmailNotificationTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
        Storage::fake('local');
    }

    private function pdf(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, "%PDF-1.4\n".str_repeat('0', 2048));

        return new UploadedFile($path, 'kertas-kerja.pdf', 'application/pdf', null, true);
    }

    private function proposalData(): array
    {
        return ['title' => 'Secret Gala Night', 'description' => 'Private plans', 'category' => 'Academic', 'budget' => '10',
            'event_date' => now()->addMonth()->toDateString(), 'venue' => 'Hall'];
    }

    /** Every active administrator, plus the submitting student's receipt (decision 30); nobody else. */
    public function test_a_new_proposal_emails_every_active_administrator_and_nobody_else(): void
    {
        Mail::fake();
        [$a, $b] = User::factory()->admin()->count(2)->create()->all();
        $suspended = User::factory()->admin()->create(['status' => User::STATUS_SUSPENDED]);
        User::factory()->owner()->create();
        $student = User::factory()->create();

        app(ProposalService::class)->submit($student, $this->proposalData(), $this->pdf());

        Mail::assertSentCount(3);
        foreach ([$a, $b] as $admin) {
            Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($admin->email)
                && $m->hasSubject('MPP USIM Portal: Event proposals update'));
        }
        // The student gets only the receipt, which holds no record content.
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($student->email)
            && str_contains($m->render(), 'Your event proposal was received and is waiting for review.')
            && ! str_contains($m->render(), 'Secret Gala Night'));
        Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($suspended->email));
    }

    public function test_the_decision_email_tells_the_student_without_revealing_record_content(): void
    {
        $student = User::factory()->create(['first_name' => 'Aisyah']);
        $admin = User::factory()->admin()->create();
        $service = app(ProposalService::class);
        $proposal = $service->submit($student, $this->proposalData(), $this->pdf());

        Mail::fake();
        $service->decide($admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Budget table is missing');

        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($student) {
            $html = $mail->render();
            $text = view('mail.notification-text', $mail->content()->with)->render();

            foreach ([$html, $text] as $body) {
                $this->assertStringContainsString('Hello Aisyah', $body);
                $this->assertStringContainsString('A decision was recorded on your event proposal: Revision requested.', $body);
                $this->assertStringContainsString(route('notifications.index'), $body);
                $this->assertStringNotContainsString('Secret Gala Night', $body);
                $this->assertStringNotContainsString('Budget table is missing', $body);
            }

            return $mail->hasTo($student->email);
        });
    }

    public function test_an_e_aduan_email_to_administrators_holds_no_complaint_text(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs(User::factory()->create())->post(route('aduan.store'), [
            'title' => 'Harassment in Block C', 'category' => 'Safety and security', 'description' => 'Names and details of the incident.',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($admin) {
            if (! $mail->hasTo($admin->email)) {
                return false; // the student's own receipt (decision 30) is checked below
            }
            $html = $mail->render();
            $this->assertStringContainsString('A new E-Aduan report was submitted.', $html);
            $this->assertStringNotContainsString('Harassment', $html);
            $this->assertStringNotContainsString('Names and details', $html);

            return true;
        });

        // The student's receipt holds no complaint text either.
        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($admin) {
            if ($mail->hasTo($admin->email)) {
                return false;
            }
            $html = $mail->render();
            $this->assertStringContainsString('Your E-Aduan report was received.', $html);
            $this->assertStringNotContainsString('Harassment', $html);
            $this->assertStringNotContainsString('Names and details', $html);

            return true;
        });
    }

    /** A pending user cannot see in-app notifications yet, so the approval e-mail is how they learn of it. */
    public function test_owner_approval_emails_the_new_user(): void
    {
        Mail::fake();
        $pending = User::factory()->pending()->create();

        $this->actingAs(User::factory()->owner()->create())
            ->post(route('owner.verifications.decide', $pending), ['decision' => 'approve']);

        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($pending->email)
            && str_contains($m->render(), 'Your account was verified.'));
    }

    public function test_email_is_queued_only_after_the_transaction_commits_and_carries_only_the_id(): void
    {
        Queue::fake();
        $student = User::factory()->create();

        DB::transaction(function () use ($student) {
            app(NotificationService::class)->notify($student, 'volunteer_registered', ['entity_type' => 'volunteer_program', 'entity_id' => 1]);
            Queue::assertNothingPushed();
        });

        Queue::assertPushed(SendNotificationEmail::class, 1);
        Queue::assertPushed(SendNotificationEmail::class, function (SendNotificationEmail $job) use ($student) {
            $payload = serialize($job);
            $this->assertStringNotContainsString($student->email, $payload, 'the queued job holds no personal data');

            return DB::table('notifications')->where('notification_id', $job->notificationId)->exists();
        });
    }

    public function test_a_rolled_back_action_sends_no_email(): void
    {
        Mail::fake();
        $student = User::factory()->create();

        try {
            DB::transaction(function () use ($student) {
                app(NotificationService::class)->notify($student, 'volunteer_registered', ['entity_type' => 'volunteer_program', 'entity_id' => 1]);
                throw new \RuntimeException('simulated failure after the notification');
            });
        } catch (\RuntimeException) {
        }

        Mail::assertNothingSent();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_email_can_be_switched_off(): void
    {
        config(['portal.email_notifications' => false]);
        Mail::fake();

        app(NotificationService::class)->notify(User::factory()->create(), 'account_verified', ['entity_type' => 'user', 'entity_id' => 1]);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('notifications', 1); // the in-app notification is still saved
    }

    /** The recipient is checked again when the queued job runs. */
    public function test_no_email_to_an_account_suspended_or_released_before_the_job_runs(): void
    {
        Queue::fake();
        $suspended = User::factory()->create();
        $released = User::factory()->create();
        $service = app(NotificationService::class);
        $n1 = $service->notify($suspended, 'volunteer_registered', ['entity_type' => 'volunteer_program', 'entity_id' => 1]);
        $n2 = $service->notify($released, 'volunteer_registered', ['entity_type' => 'volunteer_program', 'entity_id' => 1]);

        $suspended->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $released->forceFill(['email' => 'released-'.$released->user_id.'@'.User::RELEASED_EMAIL_DOMAIN])->save();

        Mail::fake();
        (new SendNotificationEmail($n1->notification_id))->handle();
        (new SendNotificationEmail($n2->notification_id))->handle();

        Mail::assertNothingSent();
    }

    public function test_a_mail_server_failure_does_not_break_the_saved_action(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        User::factory()->admin()->create();
        Log::spy();

        $this->actingAs(User::factory()->create())->post(route('aduan.store'), [
            'title' => 'Lamp', 'category' => 'Facilities', 'description' => 'The lamp has been broken for a week.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, EAduan::count(), 'the report was saved');
        // The administrator's notification and the student's receipt (decision 30): both saved, both e-mails failed and logged.
        $this->assertDatabaseCount('notifications', 2);
        Log::shouldHaveReceived('error')->with('Notification e-mail could not be sent or queued.', Mockery::type('array'))->twice();
    }
}
