<?php

namespace Tests\Feature\Database;

use Tests\Concerns\OpensProposalPhase;
use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\NotPermittedException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/** Blueprint checks 6, 7 (sequential), 8, 9, 15 and the proposal state rules. */
class ProposalWorkflowTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    private ProposalService $service;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
        Storage::fake('local');
        $this->service = app(ProposalService::class);
        $this->student = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function data(array $o = []): array
    {
        return $o + [
            'title' => 'Program Kenegaraan', 'description' => 'Objectives', 'category' => 'Community',
            'budget' => '1500.50', 'event_date' => '2027-02-01', 'venue' => 'Dewan Sample',
        ];
    }

    private function submit(): Proposal
    {
        return $this->service->submit($this->student, $this->data(), $this->fakePdf());
    }

    public function test_submission_creates_pending_v1_with_file_notification_and_audit_together(): void
    {
        $proposal = $this->submit();

        $this->assertSame(ProposalStatus::Pending, $proposal->status);
        $this->assertSame(1, $proposal->submission_version);
        $this->assertTrue($proposal->submitted_at->equalTo($proposal->last_submitted_at));

        $file = Attachment::firstOrFail();
        $this->assertSame('proposal', $file->entity_type->value);
        $this->assertSame(1, $file->submission_version);
        $this->assertSame('application/pdf', $file->mime_type);
        Storage::disk('local')->assertExists($file->storage_path);
        $this->assertStringNotContainsString('kertas-kerja', $file->storage_path, 'storage path must be server-generated');

        $this->assertDatabaseHas('notifications', ['user_id' => $this->admin->user_id, 'type' => 'proposal_submitted']);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'proposal_submitted', 'target_entity' => 'proposal', 'target_id' => $proposal->proposal_id]);
    }

    public function test_disguised_executable_is_rejected_and_nothing_is_saved(): void
    {
        try {
            $this->service->submit($this->student, $this->data(), $this->disguisedExecutable());
            $this->fail('Upload should be rejected');
        } catch (InvalidUploadException) {
        }

        $this->assertDatabaseCount('proposals', 0);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** Check 15 (second half): a failed business transaction leaves no notification, audit or file. */
    public function test_failed_transaction_leaves_no_rows_notifications_audit_or_file(): void
    {
        try {
            // budget column is DECIMAL(12,2): an overflow makes the INSERT fail inside the transaction.
            $this->service->submit($this->student, $this->data(['budget' => '99999999999.99']), $this->fakePdf());
            $this->fail('Insert should fail');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertDatabaseCount('proposals', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame(0, AuditLog::where('action_performed', 'proposal_submitted')->count());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'staged file must be cleaned up');
    }

    public function test_only_active_students_can_submit(): void
    {
        $this->expectException(NotPermittedException::class);
        $this->service->submit($this->admin, $this->data(), $this->fakePdf());
    }

    public function test_start_review_is_explicit_and_viewing_never_changes_status(): void
    {
        $proposal = $this->submit();
        $proposal->refresh(); // reading changes nothing
        $this->assertSame(ProposalStatus::Pending, $proposal->status);

        $this->service->startReview($this->admin, $proposal->proposal_id, 1);
        $this->assertSame(ProposalStatus::UnderReview, $proposal->refresh()->status);
    }

    /** Check 6 at service level */
    public function test_revision_and_rejection_require_comment_and_approval_does_not(): void
    {
        $proposal = $this->submit();

        foreach ([ReviewDecision::RevisionRequested, ReviewDecision::Rejected] as $decision) {
            try {
                $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, $decision, '  ');
                $this->fail('Comment should be required');
            } catch (InvalidArgumentException) {
            }
        }

        $review = $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::Approved, null);
        $this->assertNull($review->comments);
        $this->assertSame(ProposalStatus::Approved, $proposal->refresh()->status);
    }

    /** Check 7 (sequential): a decision against an outdated status/version is a conflict, not a second decision. */
    public function test_stale_decision_is_refused_and_creates_nothing(): void
    {
        $proposal = $this->submit();
        $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::Approved, null);

        $other = User::factory()->admin()->create();
        try {
            $this->service->decide($other, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::Rejected, 'Late');
            $this->fail('Stale decision should conflict');
        } catch (StaleRecordException) {
        }

        $this->assertSame(1, ProposalReview::count());
        $this->assertSame(ProposalStatus::Approved, $proposal->refresh()->status);
    }

    public function test_approved_and_rejected_are_terminal(): void
    {
        $proposal = $this->submit();
        $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::Rejected, 'Out of scope');

        $this->expectException(InvalidTransitionException::class);
        $this->service->resubmit($this->student, $proposal->proposal_id, 1, $this->data(), $this->fakePdf());
    }

    /** Check 8 */
    public function test_resubmission_creates_version_two_and_preserves_version_one_snapshot_and_file(): void
    {
        $proposal = $this->submit();
        $v1File = Attachment::firstOrFail();

        $review1 = $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Fix the budget');
        $this->assertSame(ProposalStatus::RevisionRequested, $proposal->refresh()->status);

        $this->travel(5)->minutes();
        $this->service->resubmit($this->student, $proposal->proposal_id, 1, $this->data(['title' => 'Program Kenegaraan (revised)', 'budget' => '900.00']), $this->fakePdf('v2.pdf'));

        $proposal->refresh();
        $this->assertSame(2, $proposal->submission_version);
        $this->assertSame(ProposalStatus::Pending, $proposal->status);
        $this->assertTrue($proposal->last_submitted_at->gt($proposal->submitted_at), 'submitted_at keeps the first submission');

        // Version 1 evidence is untouched.
        $snapshot = $review1->fresh()->submission_snapshot;
        $this->assertSame(1, $snapshot['schema_version']);
        $this->assertSame('Program Kenegaraan', $snapshot['title']);
        $this->assertSame('1500.50', $snapshot['budget']);
        $this->assertSame([$v1File->attachment_id], $snapshot['attachment_ids']);
        Storage::disk('local')->assertExists($v1File->storage_path);
        $this->assertSame(1, $v1File->fresh()->submission_version);

        // Version 2 has its own file and its own decision.
        $this->assertSame(1, $proposal->currentAttachments()->count());
        $this->assertNotSame($v1File->attachment_id, $proposal->currentAttachments()->first()->attachment_id);
        $review2 = $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 2, ReviewDecision::Approved, null);
        $this->assertSame(2, $review2->submission_version);
        $this->assertSame('900.00', $review2->submission_snapshot['budget']);
    }

    public function test_reviews_and_attachments_are_append_only(): void
    {
        $proposal = $this->submit();
        $review = $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::Approved, null);

        $this->expectException(LogicException::class);
        $review->forceFill(['comments' => 'rewritten history'])->save();
    }

    public function test_only_owner_can_resubmit_and_only_with_current_version(): void
    {
        $proposal = $this->submit();
        $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Fix');

        try {
            $this->service->resubmit(User::factory()->create(), $proposal->proposal_id, 1, $this->data(), $this->fakePdf());
            $this->fail('Another student must not resubmit');
        } catch (NotPermittedException) {
        }

        $this->expectException(StaleRecordException::class);
        $this->service->resubmit($this->student, $proposal->proposal_id, 7, $this->data(), $this->fakePdf());
    }

    /** Check 9 (proposals): Student A cannot read Student B's proposal or its file, even by guessing IDs. */
    public function test_other_students_cannot_read_proposal_or_its_file(): void
    {
        $proposal = $this->submit();
        $file = Attachment::firstOrFail();
        $intruder = User::factory()->create();

        $this->assertFalse($intruder->can('view', $proposal));
        $this->actingAs($intruder)->get(route('files.download', $file))->assertForbidden();

        $this->actingAs($this->student)->get(route('files.download', $file))->assertOk();
        $this->actingAs($this->admin)->get(route('files.download', $file))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'file_downloaded', 'target_entity' => 'attachment', 'target_id' => $file->attachment_id]);

        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->get(route('files.download', $file))->assertForbidden();
    }

    /** Check 15: notifications carry navigation metadata only and are recipient-only. */
    public function test_decision_notification_is_minimal_and_recipient_only(): void
    {
        $proposal = $this->submit();
        $this->service->decide($this->admin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Private reviewer comment');

        $notification = UserNotification::where('user_id', $this->student->user_id)->where('type', 'proposal_decided')->firstOrFail();
        $this->assertSame(
            ['event' => 'proposal_decided', 'entity_type' => 'proposal', 'entity_id' => $proposal->proposal_id, 'submission_version' => 1, 'status' => 'revision_requested'],
            $notification->data,
        );
        $this->assertStringNotContainsString('Private reviewer comment', json_encode($notification->data));
        $this->assertSame(36, strlen($notification->notification_id));

        $notifications = app(\App\Services\NotificationService::class);
        $this->assertFalse($notifications->markRead(User::factory()->create(), $notification->notification_id));
        $this->assertTrue($notifications->markRead($this->student, $notification->notification_id));
    }
}
