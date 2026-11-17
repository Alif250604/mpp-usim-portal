<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Enums\RegistrationStatus;
use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Feature requests decided by the researcher on 17 Nov 2026 (phone walkthrough):
 * 1. a student cancels their own volunteer registration;
 * 2. volunteer programs carry a poster, and a message plus WhatsApp group link for registered volunteers;
 * 3. the MPP attaches the signed approval document to an approved proposal;
 * 4. announcements carry a poster.
 */
class PostersCancellationAndApprovalDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://chat.whatsapp.com/AbCdEfGh123456';

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->student = User::factory()->create();
    }

    /** A genuine 1x1 PNG (finfo detects image/png from its contents). */
    private function png(string $name = 'poster.png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function svg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($path, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        return new UploadedFile($path, 'poster.svg', 'image/png', null, true);
    }

    private function createProgram(array $extra = []): VolunteerProgram
    {
        $this->actingAs($this->admin)->post(route('admin.volunteer.store'), $extra + [
            'title' => 'Gotong-Royong Kolej', 'description' => 'Clean-up.', 'venue' => 'Kolej Sample',
            'event_date' => now()->addDays(20)->toDateString(), 'deadline' => now()->addDays(10)->toDateString(), 'slots' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return VolunteerProgram::latest('program_id')->firstOrFail();
    }

    // ---- 1. Cancel a volunteer registration ----

    public function test_student_cancels_registration_and_the_place_is_released(): void
    {
        $program = VolunteerProgram::factory()->create(['slots' => 1]);
        $this->actingAs($this->student)->post(route('volunteer.register', $program));

        $this->get(route('volunteer.show', $program))->assertSee('Cancel my registration');
        $this->post(route('volunteer.cancel', $program))
            ->assertRedirect(route('volunteer.show', $program))
            ->assertSessionHas('success', 'Your registration was cancelled and your place was released.');

        $registration = VolunteerRegistration::firstOrFail();
        $this->assertSame(RegistrationStatus::Cancelled, $registration->status);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'volunteer_cancelled', 'user_id' => $this->student->user_id]);
        $this->get(route('volunteer.show', $program))->assertSee('You cancelled your registration')->assertSee('1 left of 1')
            ->assertSee('Register as a volunteer')->assertDontSee('Cancel my registration');

        // The released place can be taken by another student...
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('volunteer.register', $program))->assertSessionHas('success');

        // ...and the MPP still sees the cancelled row.
        $this->actingAs($this->admin)->get(route('admin.volunteer.show', $program))->assertSee('Cancelled')->assertSee('1 of 1 place taken');
    }

    public function test_cancelling_twice_or_without_registration_changes_nothing(): void
    {
        $program = VolunteerProgram::factory()->create();

        $this->actingAs($this->student)->post(route('volunteer.cancel', $program))
            ->assertSessionHas('warning', 'You have no active registration for this program to cancel.');

        $this->post(route('volunteer.register', $program));
        $this->post(route('volunteer.cancel', $program))->assertSessionHas('success');
        $this->post(route('volunteer.cancel', $program))->assertSessionHas('warning');

        $this->assertSame(1, \App\Models\AuditLog::where('action_performed', 'volunteer_cancelled')->count());
    }

    public function test_registration_cannot_be_cancelled_on_the_event_date(): void
    {
        $program = VolunteerProgram::factory()->create([
            'event_date' => now()->addDays(3)->toDateString(), 'deadline' => now()->addDay()->toDateString(),
        ]);
        $this->actingAs($this->student)->post(route('volunteer.register', $program));

        $this->travelTo(now()->addDays(3)->setTimezone(config('app.display_timezone'))->setTime(9, 0));
        $this->get(route('volunteer.show', $program))->assertDontSee('Cancel my registration');
        $this->post(route('volunteer.cancel', $program))->assertSessionHas('warning');

        $this->assertSame(RegistrationStatus::Registered, VolunteerRegistration::firstOrFail()->status);
    }

    public function test_only_students_can_cancel(): void
    {
        $program = VolunteerProgram::factory()->create();

        $this->actingAs($this->admin)->post(route('volunteer.cancel', $program))->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->post(route('volunteer.cancel', $program))->assertForbidden();
    }

    // ---- 2. Volunteer poster, message and WhatsApp group link ----

    public function test_program_poster_message_and_group_link_are_shown_only_where_intended(): void
    {
        $program = $this->createProgram([
            'poster' => $this->png(), 'registered_message' => 'Briefing at 8 AM, bring gloves.', 'group_link' => self::LINK,
        ]);

        $poster = Attachment::findOrFail($program->poster_attachment_id);
        $this->assertSame('volunteer_program', $poster->entity_type->value);
        $this->assertSame($program->program_id, $poster->entity_id);
        $this->assertSame('image/png', $poster->mime_type);

        // Before registering: poster yes, message and link no.
        $this->actingAs($this->student)->get(route('volunteer.index'))->assertSee(route('files.image', $poster), false);
        $this->get(route('volunteer.show', $program))
            ->assertSee(route('files.image', $poster), false)
            ->assertDontSee('Briefing at 8 AM')->assertDontSee(self::LINK);

        $this->get(route('files.image', $poster))->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $this->get(route('files.image', $poster))->headers->get('Content-Disposition'));

        // After registering: both shown, the link opens safely in a new tab.
        $this->post(route('volunteer.register', $program));
        $this->get(route('volunteer.show', $program))
            ->assertSee('Briefing at 8 AM, bring gloves.')
            ->assertSee('href="'.self::LINK.'"', false)
            ->assertSee('rel="noopener noreferrer"', false);

        // After cancelling: hidden again.
        $this->post(route('volunteer.cancel', $program));
        $this->get(route('volunteer.show', $program))->assertDontSee(self::LINK);
    }

    public function test_group_link_must_be_a_whatsapp_invite_and_poster_must_be_an_image(): void
    {
        foreach (['http://chat.whatsapp.com/AbCdEfGh123456', 'https://evil.example/chat.whatsapp.com/AbCdEfGh1', 'javascript:alert(1)', 'https://chat.whatsapp.com.evil.example/AbCdEfGh1'] as $bad) {
            $this->actingAs($this->admin)->post(route('admin.volunteer.store'), [
                'title' => 'T', 'description' => 'D', 'venue' => 'V', 'slots' => 2,
                'event_date' => now()->addDays(20)->toDateString(), 'deadline' => now()->addDays(10)->toDateString(),
                'group_link' => $bad,
            ])->assertSessionHasErrors('group_link');
        }

        $this->post(route('admin.volunteer.store'), [
            'title' => 'T', 'description' => 'D', 'venue' => 'V', 'slots' => 2,
            'event_date' => now()->addDays(20)->toDateString(), 'deadline' => now()->addDays(10)->toDateString(),
            'poster' => $this->svg(),
        ])->assertSessionHasErrors('poster');

        $this->post(route('admin.volunteer.store'), [
            'title' => 'T', 'description' => 'D', 'venue' => 'V', 'slots' => 2,
            'event_date' => now()->addDays(20)->toDateString(), 'deadline' => now()->addDays(10)->toDateString(),
            'poster' => $this->fakePdf(),
        ])->assertSessionHasErrors('poster');

        $this->assertDatabaseCount('volunteer_programs', 0);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_replaces_and_removes_the_poster_and_old_files_are_kept(): void
    {
        $program = $this->createProgram(['poster' => $this->png('first.png')]);
        $first = $program->poster_attachment_id;

        $this->actingAs($this->admin)->post(route('admin.volunteer.details', $program), [
            'poster' => $this->png('second.png'), 'group_link' => self::LINK,
        ])->assertSessionHas('success');
        $program->refresh();
        $this->assertNotSame($first, $program->poster_attachment_id);
        $this->assertSame(self::LINK, $program->group_link);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'volunteer_program_details_changed', 'target_id' => $program->program_id]);

        // A student only ever gets the current poster; the MPP can still open the old one.
        $this->actingAs($this->student)->get(route('files.image', $first))->assertForbidden();
        $this->get(route('files.image', $program->poster_attachment_id))->assertOk();
        $this->actingAs($this->admin)->get(route('files.image', $first))->assertOk();

        $this->post(route('admin.volunteer.details', $program), ['remove_poster' => '1', 'group_link' => ''])->assertSessionHas('success');
        $program->refresh();
        $this->assertNull($program->poster_attachment_id);
        $this->assertNull($program->group_link);
        $this->assertDatabaseCount('attachments', 2);
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_program_poster_access_follows_program_visibility(): void
    {
        $program = $this->createProgram(['poster' => $this->png()]);
        $poster = $program->poster_attachment_id;

        $this->actingAs(User::factory()->owner()->create())->get(route('files.image', $poster))->assertForbidden();

        // Completed: only students who took part still see it.
        $participant = User::factory()->create();
        $this->actingAs($participant)->post(route('volunteer.register', $program));
        $program->forceFill(['status' => 'completed'])->save();

        $this->actingAs($participant)->get(route('files.image', $poster))->assertOk();
        $this->actingAs($this->student)->get(route('files.image', $poster))->assertForbidden();
    }

    public function test_completed_program_details_cannot_be_changed(): void
    {
        $program = VolunteerProgram::factory()->create(['status' => 'completed']);

        $this->actingAs($this->admin)->post(route('admin.volunteer.details', $program), ['group_link' => self::LINK])
            ->assertSessionHas('warning');
        $this->assertNull($program->refresh()->group_link);
        $this->actingAs($this->student)->post(route('admin.volunteer.details', $program), ['group_link' => self::LINK])->assertForbidden();
    }

    // ---- 3. Approval document on an approved proposal ----

    public function test_admin_approves_with_the_approval_document_and_the_student_downloads_it(): void
    {
        $proposal = Proposal::factory()->create(['user_id' => $this->student->user_id]);

        $this->actingAs($this->admin)->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'approved', 'expected_status' => 'pending', 'expected_version' => 1,
            'approval_document' => $this->fakePdf('surat-kelulusan.pdf'),
        ])->assertSessionHas('success');

        $this->assertSame(ProposalStatus::Approved, $proposal->refresh()->status);
        $review = $proposal->reviews()->firstOrFail();
        $doc = $review->documents()->firstOrFail();
        $this->assertSame('proposal_review', $doc->entity_type->value);
        $this->assertNull($doc->submission_version);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'proposal_approved', 'target_id' => $proposal->proposal_id]);

        $this->actingAs($this->student)->get(route('proposals.show', $proposal))
            ->assertSee('Download approval document')->assertSee(route('files.download', $doc), false);
        $this->get(route('files.download', $doc))->assertOk()->assertDownload('surat-kelulusan.pdf');

        $this->actingAs(User::factory()->create())->get(route('files.download', $doc))->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get(route('files.download', $doc))->assertForbidden();
    }

    public function test_approval_document_is_refused_with_other_decisions(): void
    {
        $proposal = Proposal::factory()->create();

        $this->actingAs($this->admin)->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'rejected', 'comments' => 'Not eligible.', 'expected_status' => 'pending', 'expected_version' => 1,
            'approval_document' => $this->fakePdf(),
        ])->assertSessionHasErrors('approval_document');

        $this->assertSame(ProposalStatus::Pending, $proposal->refresh()->status);
        $this->assertDatabaseCount('proposal_reviews', 0);
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_approval_document_can_be_attached_after_approval_and_the_student_is_notified(): void
    {
        $proposal = Proposal::factory()->create(['user_id' => $this->student->user_id]);
        $this->actingAs($this->admin)->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'approved', 'expected_status' => 'pending', 'expected_version' => 1,
        ]);
        $this->actingAs($this->student)->get(route('proposals.show', $proposal))->assertSee('has not attached a signed approval document yet');

        $this->actingAs($this->admin)->post(route('admin.proposals.approval-document', $proposal), ['approval_document' => $this->fakePdf()])
            ->assertSessionHas('success');

        $this->assertSame(1, $proposal->reviews()->firstOrFail()->documents()->count());
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'proposal_approval_document_added', 'target_id' => $proposal->proposal_id]);
        $this->assertSame(1, UserNotification::where('user_id', $this->student->user_id)->where('type', 'proposal_document_added')->count());
        $this->actingAs($this->student)->get(route('proposals.show', $proposal))->assertSee('Download approval document');
    }

    public function test_approval_document_is_refused_for_proposals_that_are_not_approved(): void
    {
        foreach ([ProposalStatus::Pending, ProposalStatus::Rejected, ProposalStatus::RevisionRequested] as $status) {
            $proposal = Proposal::factory()->status($status)->create();
            $this->actingAs($this->admin)->post(route('admin.proposals.approval-document', $proposal), ['approval_document' => $this->fakePdf()])
                ->assertSessionHas('warning', 'An approval document can only be attached to an approved proposal.');
        }

        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->actingAs($this->student)->post(route('admin.proposals.approval-document', Proposal::factory()->create()), ['approval_document' => $this->fakePdf()])
            ->assertForbidden();
    }

    // ---- 4. Announcement poster ----

    public function test_announcement_poster_is_published_with_the_notice(): void
    {
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'Program Ihya Ramadan', 'content' => 'Details in the poster.', 'action' => 'publish', 'poster' => $this->png(),
        ])->assertSessionHasNoErrors();
        $announcement = Announcement::firstOrFail();
        $this->assertNotNull($announcement->poster_attachment_id);

        $this->actingAs($this->student)->get(route('announcements.index'))->assertSee(route('files.image', $announcement->poster_attachment_id), false);
        $this->get(route('announcements.show', $announcement))->assertSee(route('files.image', $announcement->poster_attachment_id), false);
        $this->get(route('files.image', $announcement->poster_attachment_id))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->owner()->create())->get(route('files.image', $announcement->poster_attachment_id))->assertOk();
    }

    public function test_draft_and_archived_announcement_posters_are_not_visible_to_students(): void
    {
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'Draft notice', 'content' => 'Not yet.', 'action' => 'draft', 'poster' => $this->png(),
        ]);
        $announcement = Announcement::firstOrFail();

        $this->actingAs($this->student)->get(route('files.image', $announcement->poster_attachment_id))->assertForbidden();
        $this->actingAs($this->admin)->get(route('files.image', $announcement->poster_attachment_id))->assertOk();
    }

    public function test_announcement_poster_is_replaced_or_removed_through_the_editor(): void
    {
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'Notice', 'content' => 'Text.', 'action' => 'publish', 'poster' => $this->png('a.png'),
        ]);
        $announcement = Announcement::firstOrFail();
        $first = $announcement->poster_attachment_id;

        $this->put(route('admin.announcements.update', $announcement), [
            'title' => 'Notice', 'content' => 'Text.', 'action' => 'save', 'expected_revision' => 1, 'poster' => $this->png('b.png'),
        ])->assertSessionHasNoErrors();
        $announcement->refresh();
        $this->assertNotSame($first, $announcement->poster_attachment_id);
        $this->assertSame(2, $announcement->revision);
        $this->actingAs($this->student)->get(route('files.image', $first))->assertForbidden();

        $this->actingAs($this->admin)->put(route('admin.announcements.update', $announcement), [
            'title' => 'Notice', 'content' => 'Text.', 'action' => 'save', 'expected_revision' => 2, 'remove_poster' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNull($announcement->refresh()->poster_attachment_id);
        $this->assertDatabaseCount('attachments', 2);
    }

    public function test_stale_announcement_edit_with_a_poster_saves_nothing(): void
    {
        $announcement = Announcement::factory()->published()->create(['revision' => 3]);

        $this->actingAs($this->admin)->put(route('admin.announcements.update', $announcement), [
            'title' => 'Changed', 'content' => 'Text.', 'action' => 'save', 'expected_revision' => 2, 'poster' => $this->png(),
        ])->assertSessionHas('warning');

        $this->assertNull($announcement->refresh()->poster_attachment_id);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_image_route_never_serves_documents_inline(): void
    {
        $proposal = Proposal::factory()->create(['user_id' => $this->student->user_id]);
        $this->actingAs($this->admin)->post(route('admin.proposals.decide', $proposal), [
            'decision' => 'approved', 'expected_status' => 'pending', 'expected_version' => 1, 'approval_document' => $this->fakePdf(),
        ]);
        $doc = Attachment::firstOrFail();

        $this->actingAs($this->student)->get(route('files.image', $doc))->assertNotFound();
    }
}
