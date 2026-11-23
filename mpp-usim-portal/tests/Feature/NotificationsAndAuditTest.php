<?php

namespace Tests\Feature;

use Tests\Concerns\OpensProposalPhase;
use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\EAduanService;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Journey 8: SUP-01..SUP-04 and the storyboard's accountability rules. */
class NotificationsAndAuditTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
        Storage::fake('local');
        $this->student = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function decidedProposal(): Proposal
    {
        $service = app(ProposalService::class);
        $proposal = $service->submit($this->student, [
            'title' => 'Program Kerjaya', 'description' => 'D', 'category' => 'Academic', 'budget' => '10',
            'event_date' => now()->addMonth()->toDateString(), 'venue' => 'V',
        ], $this->fakePdf());
        $service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Add the schedule');

        return $proposal;
    }

    /** SUP-01 */
    public function test_sup01_list_shows_only_my_notifications_with_unread_state_and_badge(): void
    {
        $this->decidedProposal();

        $this->actingAs($this->student)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('A decision was recorded on your event proposal: Revision requested.')
            ->assertSee('Program Kerjaya')
            ->assertSee('Unread')
            ->assertSee('Your event proposal was received and is waiting for review.') // receipt (decision 30)
            ->assertSee('Mark all as read');
        // Two unread: the receipt and the decision.
        $this->get(route('student.home'))->assertSee('2<span class="visually-hidden"> unread</span>', false);

        // The admin's list holds the admin's own notification, not the student's.
        $this->actingAs($this->admin)->get(route('notifications.index'))
            ->assertSee('A new event proposal was submitted for review.')
            ->assertDontSee('A decision was recorded on your event proposal')
            ->assertDontSee('Your event proposal was received');
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->student)->get(route('notifications.index'))->assertSee('You are up to date')->assertDontSee('Mark all as read');
    }

    /** SUP-02: opening marks it read and leads to the CURRENT record through its policy. */
    public function test_sup02_open_marks_read_and_goes_to_the_current_record(): void
    {
        $proposal = $this->decidedProposal();
        $n = UserNotification::where('user_id', $this->student->user_id)->firstOrFail();

        $this->actingAs($this->student)->post(route('notifications.open', $n->notification_id))
            ->assertRedirect(route('proposals.show', $proposal));
        $this->assertNotNull($n->fresh()->read_at);

        // The record changed after the notification: the page shows the latest decision, not a stale copy.
        app(ProposalService::class)->resubmit($this->student, $proposal->proposal_id, 1, [
            'title' => 'Program Kerjaya', 'description' => 'D2', 'category' => 'Academic', 'budget' => '10',
            'event_date' => now()->addMonth()->toDateString(), 'venue' => 'V',
        ]);
        $this->get(route('proposals.show', $proposal))->assertSee('Pending')->assertDontSee('Edit and resubmit');

        // Admins land on the review page for the same proposal.
        $adminN = UserNotification::where('user_id', $this->admin->user_id)->where('type', 'proposal_submitted')->firstOrFail();
        $this->actingAs($this->admin)->post(route('notifications.open', $adminN->notification_id))
            ->assertRedirect(route('admin.proposals.show', $proposal));
    }

    public function test_someone_elses_notification_behaves_as_missing_and_stays_unread(): void
    {
        $this->decidedProposal();
        $n = UserNotification::where('user_id', $this->student->user_id)->firstOrFail();

        $this->actingAs(User::factory()->create())->post(route('notifications.open', $n->notification_id))->assertNotFound();
        $this->assertNull($n->fresh()->read_at);
        $this->post(route('notifications.open', 'not-a-uuid'))->assertNotFound();
    }

    /** Storyboard: a related record that is no longer accessible shows an unavailable state without leaking content. */
    public function test_record_no_longer_accessible_shows_unavailable_without_content(): void
    {
        $report = app(EAduanService::class)->submit($this->student, [
            'title' => 'CONFIDENTIAL report title', 'description' => 'Some private complaint text', 'category' => 'Other',
        ]);
        $n = UserNotification::where('user_id', $this->admin->user_id)->where('type', 'e_aduan_submitted')->firstOrFail();

        // The administrator is later moved to a student role (no E-Aduan access any more).
        $this->admin->forceFill(['role' => 'student', 'matric_no' => '7654321'])->save();

        $this->actingAs($this->admin->fresh())->get(route('notifications.index'))
            ->assertSee('Record no longer available')->assertDontSee('CONFIDENTIAL report title');
        $this->post(route('notifications.open', $n->notification_id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('warning', 'The record for this notification is no longer available to you.');
        $this->assertNotNull($report);
    }

    public function test_mark_all_read_is_recipient_only(): void
    {
        $this->decidedProposal();

        $this->actingAs($this->student)->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, UserNotification::where('user_id', $this->student->user_id)->whereNull('read_at')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->user_id)->whereNull('read_at')->count());
    }

    /** SUP-03: administrators trace a decision to its actor and time, and may open records they can view. */
    public function test_sup03_admin_audit_entry_links_to_records_the_admin_can_open(): void
    {
        $proposal = $this->decidedProposal();
        $log = AuditLog::where('action_performed', 'proposal_revision_requested')->firstOrFail();

        $this->actingAs($this->admin)->get(route('audit.index', ['area' => 'proposal']))
            ->assertOk()->assertSee('Proposal revision requested')->assertDontSee('Account registered');
        $this->get(route('audit.show', $log))
            ->assertSee($this->admin->fullName())
            ->assertSee('Event proposals #'.$proposal->proposal_id)
            ->assertSee(route('admin.proposals.show', $proposal), false);
    }

    /** SUP-04 and "audit access does not override module privacy". */
    public function test_sup04_owner_sees_metadata_but_no_link_into_private_modules(): void
    {
        $this->decidedProposal();
        $report = app(EAduanService::class)->submit($this->student, [
            'title' => 'PRIVATE-TITLE', 'description' => 'PRIVATE-TEXT of the complaint', 'category' => 'Other',
        ]);
        $owner = User::factory()->owner()->create();
        $pending = User::factory()->pending()->create();
        $this->actingAs($owner)->post(route('owner.verifications.decide', $pending), ['decision' => 'approve']);

        $aduanLog = AuditLog::where('action_performed', 'e_aduan_submitted')->firstOrFail();
        $this->get(route('audit.show', $aduanLog))
            ->assertOk()->assertSee('E-Aduan #'.$report->complaint_id)
            ->assertDontSee('PRIVATE-TITLE')->assertDontSee('PRIVATE-TEXT')
            ->assertDontSee(route('admin.aduan.show', $report), false)
            ->assertSee('audit entries hold metadata only');

        $accountLog = AuditLog::where('action_performed', 'account_approved')->firstOrFail();
        $this->get(route('audit.show', $accountLog))
            ->assertSee($pending->fullName())
            ->assertSee(route('owner.users.show', $pending), false);
    }

    public function test_students_cannot_open_the_audit_log(): void
    {
        $this->actingAs($this->student)->get(route('audit.index'))->assertForbidden();
    }
}
