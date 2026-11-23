<?php

namespace Tests\Feature;

use App\Enums\AnnouncementStatus;
use App\Enums\ProgramStatus;
use App\Mail\BroadcastMail;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VolunteerProgram;
use App\Services\BroadcastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** MPP e-mails about announcements and volunteer programs, scheduling, daily cap, opt-out and receipts (decision 30). */
class EmailBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->admin()->create();
    }

    private function announcement(array $o = []): Announcement
    {
        return Announcement::factory()->published()->create($o + ['published_by' => $this->admin->user_id, 'title' => 'Majlis Ilmu Bulanan', 'content' => 'Semua pelajar dijemput hadir.']);
    }

    private function tick(): array
    {
        return app(BroadcastService::class)->processDue();
    }

    public function test_send_now_reaches_every_eligible_student_and_nobody_else(): void
    {
        $students = User::factory()->count(3)->create();
        $optedOut = User::factory()->create(['broadcast_emails' => false]);
        $unverified = User::factory()->unverified()->create();
        $suspended = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
        $a = $this->announcement(['event_date' => now()->addWeek()->toDateString()]);

        $this->actingAs($this->admin)->get(route('admin.email.create', ['type' => 'announcement', 'id' => $a->announcement_id]))
            ->assertOk()->assertSee('Majlis Ilmu Bulanan')->assertSee('Goes to the <strong>3</strong> students', false);
        $this->post(route('admin.email.store'), ['type' => 'announcement', 'id' => $a->announcement_id, 'when' => 'now'])
            ->assertRedirect(route('admin.email.index'))->assertSessionHas('success');

        $summary = $this->tick();
        $this->assertSame(1, $summary['started']);
        $this->assertSame(3, $summary['queued']);

        Mail::assertSent(BroadcastMail::class, 3);
        foreach ($students as $s) {
            Mail::assertSent(BroadcastMail::class, fn (BroadcastMail $m) => $m->hasTo($s->email));
        }
        foreach ([$optedOut, $unverified, $suspended, $this->admin] as $u) {
            Mail::assertNotSent(BroadcastMail::class, fn (BroadcastMail $m) => $m->hasTo($u->email));
        }

        $this->tick();
        $b = EmailBroadcast::sole();
        $this->assertSame('sent', $b->status);
        $this->assertSame(3, $b->recipients_total);
        $this->assertSame(3, $b->sent_count);
        $this->assertSame(['email_broadcast_scheduled', 'email_broadcast_started', 'email_broadcast_finished'],
            AuditLog::where('target_entity', 'email_broadcast')->orderBy('log_id')->pluck('action_performed')->all());

        $this->get(route('admin.email.index'))->assertOk()->assertSee('3 of 3 sent')->assertSee('Sent');
    }

    public function test_the_email_holds_the_item_details_and_a_way_to_stop(): void
    {
        $student = User::factory()->create(['first_name' => 'Hanis']);
        $p = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id, 'title' => 'Gotong-Royong Kampus', 'venue' => 'Dataran USIM']);
        app(BroadcastService::class)->schedule($this->admin, 'volunteer_program', $p->program_id);
        $this->tick();

        Mail::assertSent(BroadcastMail::class, function (BroadcastMail $m) use ($student, $p) {
            $html = $m->render();
            $this->assertStringContainsString('Hello Hanis', $html);
            $this->assertStringContainsString('Gotong-Royong Kampus', $html);
            $this->assertStringContainsString('Dataran USIM', $html);
            $this->assertStringContainsString(e(route('volunteer.show', $p)), $html);
            $this->assertStringContainsString('Stop these e-mails', $html);
            $this->assertStringContainsString('/email/stop/'.$student->user_id, $html);

            return $m->hasTo($student->email) && $m->hasSubject('MPP volunteer program: Gotong-Royong Kampus');
        });
    }

    public function test_large_sends_are_spread_over_days_within_the_daily_cap(): void
    {
        config(['portal.broadcast.daily_cap' => 2]);
        User::factory()->count(5)->create();
        app(BroadcastService::class)->schedule($this->admin, 'announcement', $this->announcement()->announcement_id);

        $this->assertSame(2, $this->tick()['queued']);
        $this->assertSame(0, $this->tick()['queued'], 'nothing more today');
        $this->assertSame('sending', EmailBroadcast::sole()->status);
        Mail::assertSent(BroadcastMail::class, 2);

        $this->travelTo(now()->setTimezone('Asia/Kuala_Lumpur')->addDay()->startOfDay()->addHours(8));
        $this->assertSame(2, $this->tick()['queued']);
        $this->travel(1)->days();
        $this->tick();
        $this->tick();

        Mail::assertSent(BroadcastMail::class, 5);
        $this->assertSame('sent', EmailBroadcast::sole()->status);
    }

    public function test_scheduled_send_waits_can_be_moved_and_cancelled(): void
    {
        User::factory()->count(2)->create();
        $a = $this->announcement();
        $later = now()->setTimezone('Asia/Kuala_Lumpur')->addDays(2)->setTime(9, 0);

        $this->actingAs($this->admin)->post(route('admin.email.store'), [
            'type' => 'announcement', 'id' => $a->announcement_id, 'when' => 'later', 'send_at' => $later->format('Y-m-d\TH:i'),
        ])->assertRedirect(route('admin.email.index'));
        $b = EmailBroadcast::sole();
        $this->assertTrue($b->scheduled_at->eq($later->copy()->utc()));

        $this->assertSame(0, $this->tick()['started']);
        Mail::assertNothingSent();

        $this->put(route('admin.email.update', $b), ['when' => 'later', 'send_at' => $later->copy()->addDay()->format('Y-m-d\TH:i')])->assertRedirect();
        $this->assertTrue($b->fresh()->scheduled_at->eq($later->copy()->addDay()->utc()));

        $this->post(route('admin.email.cancel', $b))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->travel(5)->days();
        $this->tick();
        Mail::assertNothingSent();

        // A time in the past is refused.
        $this->post(route('admin.email.store'), [
            'type' => 'announcement', 'id' => $a->announcement_id, 'when' => 'later', 'send_at' => now()->subDays(10)->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('send_at');
    }

    public function test_only_published_announcements_and_open_programs_and_one_active_send_per_item(): void
    {
        $draft = Announcement::factory()->create(['published_by' => $this->admin->user_id]);
        $closed = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id, 'status' => ProgramStatus::Closed]);
        $a = $this->announcement();

        $this->actingAs($this->admin)->post(route('admin.email.store'), ['type' => 'announcement', 'id' => $draft->announcement_id, 'when' => 'now'])->assertSessionHasErrors('when');
        $this->post(route('admin.email.store'), ['type' => 'volunteer_program', 'id' => $closed->program_id, 'when' => 'now'])->assertSessionHasErrors('when');

        $this->post(route('admin.email.store'), ['type' => 'announcement', 'id' => $a->announcement_id, 'when' => 'later', 'send_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->post(route('admin.email.store'), ['type' => 'announcement', 'id' => $a->announcement_id, 'when' => 'now'])->assertSessionHasErrors('when');
        $this->assertSame(1, EmailBroadcast::count());
    }

    public function test_an_item_withdrawn_before_sending_cancels_the_send(): void
    {
        User::factory()->create();
        $a = $this->announcement();
        app(BroadcastService::class)->schedule($this->admin, 'announcement', $a->announcement_id, now()->addHour());
        $a->forceFill(['status' => AnnouncementStatus::Archived])->save();

        $this->travel(2)->hours();
        $this->assertSame(1, $this->tick()['cancelled']);
        $b = EmailBroadcast::sole();
        $this->assertSame('cancelled', $b->status);
        $this->assertSame('item_unavailable', $b->cancel_reason);
        Mail::assertNothingSent();
    }

    public function test_a_student_who_turns_emails_off_after_sending_starts_is_skipped(): void
    {
        config(['portal.broadcast.daily_cap' => 1]);
        $first = User::factory()->create();
        $second = User::factory()->create();
        app(BroadcastService::class)->schedule($this->admin, 'announcement', $this->announcement()->announcement_id);
        $this->tick(); // one sent today, one waiting

        $waiting = EmailBroadcastRecipient::where('status', 'pending')->sole();
        User::whereKey($waiting->user_id)->update(['broadcast_emails' => false]);
        $this->travel(1)->days();
        $this->tick();
        $this->tick();

        $this->assertSame('skipped', $waiting->fresh()->status);
        Mail::assertSent(BroadcastMail::class, 1);
        $this->assertSame('sent', EmailBroadcast::sole()->status);
    }

    public function test_students_turn_emails_off_in_settings_or_from_the_signed_link(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student)->get(route('account.settings'))->assertOk()->assertSee('E-mail updates');
        $this->put(route('account.email-preference.update'), ['broadcast_emails' => 0])->assertRedirect(route('account.settings'));
        $this->assertFalse($student->fresh()->broadcast_emails);
        $this->put(route('account.email-preference.update'), ['broadcast_emails' => 1]);
        $this->assertTrue($student->fresh()->broadcast_emails);

        auth()->logout();
        $url = URL::signedRoute('email.unsubscribe', ['user' => $student->user_id]);
        $this->get($url)->assertOk()->assertSee('Stop MPP e-mails?');
        $this->assertTrue($student->fresh()->broadcast_emails, 'opening the link alone changes nothing');
        $this->post($url)->assertOk()->assertSee('MPP e-mails turned off');
        $this->assertFalse($student->fresh()->broadcast_emails);

        $this->get(route('email.unsubscribe', ['user' => $student->user_id]))->assertForbidden(); // unsigned
        $this->assertSame(3, AuditLog::where('action_performed', 'broadcast_emails_changed')->count());
    }

    public function test_students_cannot_send_or_see_mpp_emails(): void
    {
        $student = User::factory()->create();
        $a = $this->announcement();
        $this->actingAs($student)->get(route('admin.email.index'))->assertForbidden();
        $this->post(route('admin.email.store'), ['type' => 'announcement', 'id' => $a->announcement_id, 'when' => 'now'])->assertForbidden();
        $this->assertSame(0, EmailBroadcast::count());
    }

    public function test_admin_pages_offer_email_to_students_for_sendable_items(): void
    {
        $a = $this->announcement();
        $p = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id]);
        $this->actingAs($this->admin)->get(route('admin.announcements.index', ['tab' => 'published']))
            ->assertSee(route('admin.email.create', ['type' => 'announcement', 'id' => $a->announcement_id]));
        $this->get(route('admin.volunteer.show', $p))
            ->assertSee(route('admin.email.create', ['type' => 'volunteer_program', 'id' => $p->program_id]));
    }

    public function test_students_get_a_receipt_when_they_submit_a_letterhead_request_and_an_e_aduan(): void
    {
        Storage::fake('local');
        $student = User::factory()->create();
        $this->actingAs($student)->post(route('letterheads.store'), [
            'template_type' => 'general', 'date_needed' => now()->addWeeks(2)->toDateString(), 'purpose' => 'Letter to the faculty office',
        ])->assertSessionHasNoErrors();
        $this->post(route('aduan.store'), ['title' => 'Lamp', 'category' => 'Facilities', 'description' => 'Broken for a week.'])->assertSessionHasNoErrors();

        $types = UserNotification::where('user_id', $student->user_id)->pluck('type')->all();
        $this->assertEqualsCanonicalizing(['letterhead_received', 'e_aduan_received'], $types);
        $this->get(route('notifications.index'))
            ->assertSee('Your letterhead request was received and is waiting to be processed.')
            ->assertSee('Your E-Aduan report was received. The MPP will review it.');
    }
}
