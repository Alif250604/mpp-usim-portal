<?php

namespace Tests\Feature;

use Tests\Concerns\OpensProposalPhase;
use App\Enums\ProposalStatus;
use App\Models\Attachment;
use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Journey 2 through the real HTTP screens: PROP-01..06, TC-05..TC-09, TC-15. */
class ProposalJourneyTest extends TestCase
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

    private function form(array $o = []): array
    {
        return $o + [
            'title' => 'Program Ihya Ramadan', 'category' => 'Religious', 'budget' => '1,250.00',
            'event_date' => now()->addMonth()->toDateString(), 'venue' => 'Dewan Sample',
            'description' => "Objective 1\nObjective 2", 'document' => $this->fakePdf(),
        ];
    }

    private function submitAsStudent(array $o = []): Proposal
    {
        $this->actingAs($this->student)->post(route('proposals.store'), $this->form($o))->assertRedirect();

        return Proposal::latest('proposal_id')->firstOrFail();
    }

    public function test_prop01_empty_list_and_entry_point(): void
    {
        $this->actingAs($this->student)->get(route('proposals.index'))
            ->assertOk()->assertSee('No proposals yet')->assertSee('Submit event proposal');
        $this->get(route('proposals.create'))->assertOk()->assertSee('Kertas Kerja document')->assertSee('PDF, DOCX, up to 10 MB');
    }

    /** TC-05 */
    public function test_tc05_valid_submission_is_pending_and_admins_are_notified(): void
    {
        $proposal = $this->submitAsStudent();

        $this->assertSame(ProposalStatus::Pending, $proposal->status);
        $this->assertSame('1250.00', (string) $proposal->budget);
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->user_id)->where('type', 'proposal_submitted')->count());

        $this->get(route('proposals.show', $proposal))->assertOk()->assertSee('Pending')->assertSee('RM 1,250.00')->assertSee('Download Kertas Kerja');
        $this->get(route('proposals.index'))->assertSee('Program Ihya Ramadan');
    }

    /** TC-06 */
    public function test_tc06_unsupported_or_oversized_file_is_rejected_with_field_error(): void
    {
        $this->actingAs($this->student);

        $this->from(route('proposals.create'))->post(route('proposals.store'), $this->form(['document' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')]))
            ->assertRedirect(route('proposals.create'))
            ->assertSessionHasErrors(['document' => 'Invalid file type. Upload a PDF or DOCX file.']);

        $this->post(route('proposals.store'), $this->form(['document' => UploadedFile::fake()->create('big.pdf', 11 * 1024, 'application/pdf')]))
            ->assertSessionHasErrors(['document' => 'File too large. The maximum is 10 MB.']);

        // Renamed executable passes the browser-supplied type check but not content sniffing.
        $this->post(route('proposals.store'), $this->form(['document' => $this->disguisedExecutable()]))
            ->assertSessionHasErrors('document');

        $this->assertDatabaseCount('proposals', 0);
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_missing_fields_and_past_date_keep_the_form_with_errors(): void
    {
        $this->actingAs($this->student)->from(route('proposals.create'))
            ->post(route('proposals.store'), $this->form(['title' => '', 'category' => 'Party', 'budget' => '-5', 'event_date' => '2020-01-01']))
            ->assertRedirect(route('proposals.create'))
            ->assertSessionHasErrors(['title', 'category', 'budget', 'event_date'])
            ->assertSessionHasInput('venue', 'Dewan Sample');

        $this->assertDatabaseCount('proposals', 0);
    }

    /** Confirmed rule: at least 14 days' notice, counted in Kuala Lumpur campus dates. */
    public function test_event_needs_at_least_fourteen_days_notice_in_campus_time(): void
    {
        // 23:30 on 1 Dec in Kuala Lumpur = 15:30 UTC on 1 Dec; the campus "today" is 1 Dec.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 15:30:00', 'UTC'));
        $this->actingAs($this->student);

        $this->post(route('proposals.store'), $this->form(['event_date' => '2026-12-14']))
            ->assertSessionHasErrors(['event_date' => 'The event must be at least 14 days from today (on or after 15 Dec 2026).']);
        $this->assertDatabaseCount('proposals', 0);

        $this->post(route('proposals.store'), $this->form(['event_date' => '2026-12-15']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('proposals', 1);

        // 00:30 on 2 Dec in Kuala Lumpur (16:30 UTC on 1 Dec): 15 Dec is now only 13 days away.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 16:30:00', 'UTC'));
        $this->post(route('proposals.store'), $this->form(['event_date' => '2026-12-15']))->assertSessionHasErrors('event_date');
        $this->get(route('proposals.create'))->assertSee('min="2026-12-16"', false)->assertSee('on or after 16 Dec 2026');
    }

    /** TC-07 */
    public function test_tc07_admin_approves_and_student_sees_green_approved_label(): void
    {
        $proposal = $this->submitAsStudent();

        $this->actingAs($this->admin)->get(route('admin.proposals.index'))->assertOk()->assertSee('Program Ihya Ramadan')->assertSee('Review');
        $this->get(route('admin.proposals.show', $proposal))->assertOk()->assertSee('Download Kertas Kerja')->assertSee($this->student->fullName());

        $this->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'approved', 'expected_status' => 'pending', 'expected_version' => 1,
        ])->assertRedirect(route('admin.proposals.show', $proposal))->assertSessionHas('success');

        $this->assertSame(ProposalStatus::Approved, $proposal->fresh()->status);
        $this->assertDatabaseHas('proposal_reviews', ['proposal_id' => $proposal->proposal_id, 'decision' => 'approved']);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'proposal_approved', 'target_id' => $proposal->proposal_id]);
        $this->assertSame(1, UserNotification::where('user_id', $this->student->user_id)->where('type', 'proposal_decided')->count());

        $this->actingAs($this->student)->get(route('proposals.show', $proposal))
            ->assertSee('badge status-badge text-bg-success">Approved', false);
    }

    /** TC-08 */
    public function test_tc08_revision_without_comment_is_refused_and_status_unchanged(): void
    {
        $proposal = $this->submitAsStudent();

        $this->actingAs($this->admin)->from(route('admin.proposals.show', $proposal))
            ->post(route('admin.proposals.decide', $proposal), [
                'decision' => 'revision_requested', 'comments' => '', 'expected_status' => 'pending', 'expected_version' => 1,
            ])
            ->assertRedirect(route('admin.proposals.show', $proposal))
            ->assertSessionHasErrors(['comments' => 'A comment is required when you request a revision or reject a proposal.']);

        $this->assertSame(ProposalStatus::Pending, $proposal->fresh()->status);
        $this->assertDatabaseCount('proposal_reviews', 0);
    }

    /** TC-09 and PROP-04/05/06: revision loop end to end */
    public function test_tc09_revision_loop_with_resubmission_and_final_outcome(): void
    {
        $proposal = $this->submitAsStudent();
        $v1File = Attachment::firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.proposals.start-review', $proposal), ['expected_version' => 1]);
        $this->assertSame(ProposalStatus::UnderReview, $proposal->fresh()->status);

        $this->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'revision_requested', 'comments' => 'Please break down the budget.', 'expected_status' => 'under_review', 'expected_version' => 1,
        ])->assertSessionHas('success');

        // PROP-04: student sees the request and the comment.
        $this->actingAs($this->student)->get(route('proposals.show', $proposal))
            ->assertSee('Revision requested')->assertSee('Please break down the budget.')->assertSee('Edit and resubmit');

        // PROP-05: revise form keeps the comment visible; resubmit without a new file reuses a copy of the old one.
        $this->get(route('proposals.edit', $proposal))->assertOk()->assertSee('Please break down the budget.')->assertSee('Leave empty to keep your current file');
        $this->post(route('proposals.resubmit', $proposal), $this->form(['budget' => '980.00', 'document' => null, 'expected_version' => 1]))
            ->assertRedirect(route('proposals.show', $proposal))->assertSessionHas('success');

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Pending, $proposal->status);
        $this->assertSame(2, $proposal->submission_version);
        $v2File = $proposal->currentAttachments()->firstOrFail();
        $this->assertNotSame($v1File->storage_path, $v2File->storage_path, 'reused file is an immutable copy');
        Storage::disk('local')->assertExists($v1File->storage_path);
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->user_id)->where('type', 'proposal_resubmitted')->count());

        // Pending again: the student can no longer edit.
        $this->get(route('proposals.edit', $proposal))->assertRedirect(route('proposals.show', $proposal));

        // PROP-06: final decision on version 2.
        $this->actingAs($this->admin)->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'rejected', 'comments' => 'Date clashes with exams.', 'expected_status' => 'pending', 'expected_version' => 2,
        ]);
        $this->actingAs($this->student)->get(route('proposals.show', $proposal))
            ->assertSee('Rejected')->assertSee('Date clashes with exams.')->assertSee('Version 2')->assertSee('Version 1')
            ->assertDontSee('Edit and resubmit');
        $this->assertSame(2, ProposalReview::where('proposal_id', $proposal->proposal_id)->count());
    }

    public function test_stale_decision_from_an_old_page_is_refused_with_a_clear_message(): void
    {
        $proposal = $this->submitAsStudent();
        $this->actingAs($this->admin)->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'approved', 'expected_status' => 'pending', 'expected_version' => 1,
        ]);

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'rejected', 'comments' => 'Late', 'expected_status' => 'pending', 'expected_version' => 1,
        ])->assertSessionHas('warning', fn ($m) => str_contains($m, 'decided by someone else'));

        $this->assertSame(ProposalStatus::Approved, $proposal->fresh()->status);
    }

    /** TC-15 and storyboard: another student's proposal or file is denied without revealing content. */
    public function test_tc15_other_students_cannot_open_proposal_revise_or_download(): void
    {
        $proposal = $this->submitAsStudent();
        $file = Attachment::firstOrFail();
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get(route('proposals.show', $proposal))->assertForbidden()->assertDontSee('Program Ihya Ramadan');
        $this->get(route('proposals.edit', $proposal))->assertForbidden();
        $this->post(route('proposals.resubmit', $proposal), $this->form(['expected_version' => 1]))->assertForbidden();
        $this->get(route('files.download', $file))->assertForbidden();
        $this->get(route('proposals.index'))->assertDontSee('Program Ihya Ramadan');
    }

    public function test_role_boundaries_for_proposal_screens(): void
    {
        $proposal = $this->submitAsStudent();
        $owner = User::factory()->owner()->create();

        // Students cannot review; admins and the owner cannot submit; the owner cannot review.
        $this->actingAs($this->student)->get(route('admin.proposals.index'))->assertForbidden();
        $this->post(route('admin.proposals.decide', $proposal), ['decision' => 'approved', 'expected_status' => 'pending', 'expected_version' => 1])->assertForbidden();
        $this->actingAs($this->admin)->get(route('proposals.create'))->assertForbidden();
        $this->actingAs($owner)->get(route('admin.proposals.show', $proposal))->assertForbidden();
        $this->get(route('proposals.show', $proposal))->assertForbidden();

        $this->assertSame(ProposalStatus::Pending, $proposal->fresh()->status);
    }

    public function test_opening_the_review_page_never_changes_status(): void
    {
        $proposal = $this->submitAsStudent();

        $this->actingAs($this->admin)->get(route('admin.proposals.show', $proposal))->assertOk()->assertSee('Start review');

        $this->assertSame(ProposalStatus::Pending, $proposal->fresh()->status);
    }

    public function test_script_in_proposal_text_is_shown_as_plain_text(): void
    {
        $proposal = $this->submitAsStudent(['title' => '<script>alert(1)</script>']);

        $this->actingAs($this->admin)->get(route('admin.proposals.show', $proposal))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
