<?php

namespace Tests\Feature;

use App\Enums\LetterheadStatus;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\LetterheadRequest;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Journey 3 through the real screens: LTR-01..06, TC-10 and the storyboard error paths. */
class LetterheadJourneyTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->student = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function requestAsStudent(array $o = []): LetterheadRequest
    {
        $this->actingAs($this->student)->post(route('letterheads.store'), $o + [
            'template_type' => 'sponsorship',
            'date_needed' => now()->addWeek()->toDateString(),
            'purpose' => "Sponsorship letter to Syarikat Sample Sdn Bhd\nAttn: Marketing Manager",
        ])->assertRedirect();

        return LetterheadRequest::latest('request_id')->firstOrFail();
    }

    public function test_ltr01_empty_list_and_form(): void
    {
        $this->actingAs($this->student)->get(route('letterheads.index'))->assertOk()->assertSee('No requests yet')->assertSee('Request letterhead');
        $this->get(route('letterheads.create'))->assertOk()->assertSee('Template type')->assertSee('Date needed')->assertSee('Purpose and recipient');
    }

    /** LTR-02/03 */
    public function test_request_is_saved_pending_with_no_download_and_admins_notified(): void
    {
        $r = $this->requestAsStudent(['attachments' => [$this->fakePdf('kertas-kerja-approved.pdf')]]);

        $this->assertSame(LetterheadStatus::Pending, $r->status);
        $this->assertSame(1, Attachment::where('entity_type', 'letterhead_request')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->user_id)->where('type', 'letterhead_requested')->count());

        $this->get(route('letterheads.show', $r))->assertOk()
            ->assertSee('awaiting processing')->assertSee('Sponsorship request')->assertSee('kertas-kerja-approved.pdf')
            ->assertDontSee('Download PDF');
        $this->get(route('letterheads.download', $r))->assertForbidden();
    }

    public function test_missing_fields_and_past_date_are_refused(): void
    {
        $this->actingAs($this->student)->post(route('letterheads.store'), ['template_type' => '', 'date_needed' => '2020-01-01', 'purpose' => ''])
            ->assertSessionHasErrors(['template_type', 'date_needed', 'purpose']);
        $this->post(route('letterheads.store'), [
            'template_type' => 'general', 'date_needed' => now()->addDay()->toDateString(), 'purpose' => 'Long enough purpose text',
            'attachments' => [UploadedFile::fake()->create('a.exe', 5, 'application/x-msdownload')],
        ])->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseCount('letterhead_requests', 0);
    }

    /** Confirmed: only two template types are offered and accepted. */
    public function test_only_general_and_sponsorship_templates_are_available(): void
    {
        $this->actingAs($this->student)->get(route('letterheads.create'))
            ->assertSee('General official letter')->assertSee('Sponsorship request')->assertDontSee('Invitation letter');

        $this->post(route('letterheads.store'), [
            'template_type' => 'invitation', 'date_needed' => now()->addWeeks(2)->toDateString(), 'purpose' => 'Invitation to a guest speaker',
        ])->assertSessionHasErrors(['template_type' => 'Choose a letter type from the list.']);
        $this->assertDatabaseCount('letterhead_requests', 0);
    }

    /** Confirmed: at least 3 working days (Mon–Fri, Malaysia time) before the date needed. */
    public function test_date_needed_requires_three_working_days_notice(): void
    {
        $this->actingAs($this->student);
        $post = fn (string $date) => $this->post(route('letterheads.store'), [
            'template_type' => 'general', 'date_needed' => $date, 'purpose' => 'Letter to the sample faculty office',
        ]);

        // Friday 20 Nov 2026, 10:00 in Kuala Lumpur: Mon 23, Tue 24, Wed 25 -> earliest is Wed 25 Nov.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-20 02:00:00', 'UTC'));
        $post('2026-11-24')->assertSessionHasErrors(['date_needed' => 'Allow at least 3 working days: the date needed must be on or after Wed, 25 Nov 2026.']);
        $post('2026-11-25')->assertSessionHasNoErrors();
        $this->get(route('letterheads.create'))->assertSee('min="2026-11-25"', false)->assertSee('on or after Wed, 25 Nov 2026');

        // Monday 23 Nov 2026 -> earliest Thursday 26 Nov.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-23 02:00:00', 'UTC'));
        $post('2026-11-25')->assertSessionHasErrors('date_needed');
        $post('2026-11-26')->assertSessionHasNoErrors();

        // 23:30 Sunday 22 Nov in KL is 15:30 UTC Sunday: earliest is still Wed 25 Nov (Mon, Tue, Wed).
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-22 15:30:00', 'UTC'));
        $post('2026-11-24')->assertSessionHasErrors('date_needed');
        // 00:30 Monday 23 Nov in KL is 16:30 UTC Sunday: Monday is now "today", so the earliest is Thu 26 Nov.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-22 16:30:00', 'UTC'));
        $post('2026-11-25')->assertSessionHasErrors('date_needed');

        $this->assertDatabaseCount('letterhead_requests', 2);
    }

    /** TC-10 and LTR-04/05/06 */
    public function test_tc10_admin_issues_uploaded_pdf_and_student_downloads_it(): void
    {
        $r = $this->requestAsStudent();

        $this->actingAs($this->admin)->get(route('admin.letterheads.index'))->assertOk()->assertSee($this->student->fullName())->assertSee('Process');
        $this->get(route('admin.letterheads.show', $r))->assertOk()->assertSee('Issue letterhead')->assertSee('Reject request');

        $this->post(route('admin.letterheads.issue', $r), ['letter_pdf' => $this->fakePdf('official-letter.pdf')])
            ->assertRedirect(route('admin.letterheads.show', $r))->assertSessionHas('success');

        $r->refresh();
        $this->assertSame(LetterheadStatus::Issued, $r->status);
        $this->assertSame($this->admin->user_id, $r->issued_by);
        $this->assertNotNull($r->issued_at);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'letterhead_issued', 'target_id' => $r->request_id]);
        $this->assertSame(1, UserNotification::where('user_id', $this->student->user_id)->where('type', 'letterhead_processed')->count());

        $this->actingAs($this->student)->get(route('letterheads.show', $r))->assertSee('Issued')->assertSee('Download PDF');
        $this->get(route('letterheads.index'))->assertSee('Download PDF')->assertSee('View issued request');
        $this->get(route('letterheads.download', $r))->assertOk()->assertDownload('MPP-letterhead-'.$r->request_id.'.pdf');
    }

    public function test_issuing_requires_a_real_pdf(): void
    {
        $r = $this->requestAsStudent();

        $this->actingAs($this->admin)->post(route('admin.letterheads.issue', $r), [])->assertSessionHasErrors(['letter_pdf' => 'Upload the prepared official letter as a PDF.']);
        $this->post(route('admin.letterheads.issue', $r), ['letter_pdf' => UploadedFile::fake()->create('letter.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
            ->assertSessionHasErrors('letter_pdf');
        $this->post(route('admin.letterheads.issue', $r), ['letter_pdf' => $this->disguisedExecutable()])->assertSessionHasErrors('letter_pdf');

        $this->assertSame(LetterheadStatus::Pending, $r->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles('letterhead_issued'));
    }

    public function test_rejection_needs_a_reason_and_offers_no_download(): void
    {
        $r = $this->requestAsStudent();

        $this->actingAs($this->admin)->post(route('admin.letterheads.reject', $r), [])->assertSessionHasErrors('reason_code');
        $this->post(route('admin.letterheads.reject', $r), ['reason_code' => 'insufficient_time'])->assertSessionHas('success');

        $this->assertSame(LetterheadStatus::Rejected, $r->fresh()->status);
        $log = AuditLog::where('action_performed', 'letterhead_rejected')->firstOrFail();
        $this->assertSame('insufficient_time', $log->details['reason_code']);

        $this->actingAs($this->student)->get(route('letterheads.show', $r))->assertSee('Rejected')->assertDontSee('Download PDF')->assertDontSee('insufficient');
        $this->get(route('letterheads.download', $r))->assertForbidden();
    }

    public function test_second_processing_from_an_old_page_is_refused(): void
    {
        $r = $this->requestAsStudent();
        $this->actingAs($this->admin)->post(route('admin.letterheads.issue', $r), ['letter_pdf' => $this->fakePdf()]);
        $path = $r->fresh()->file_path;

        $other = User::factory()->admin()->create();
        $this->actingAs($other)->post(route('admin.letterheads.issue', $r), ['letter_pdf' => $this->fakePdf('replacement.pdf')])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'already processed'));
        $this->post(route('admin.letterheads.reject', $r), ['reason_code' => 'duplicate'])->assertSessionHas('warning');

        $this->assertSame($path, $r->fresh()->file_path);
        $this->assertSame(LetterheadStatus::Issued, $r->fresh()->status);
        $this->assertCount(1, Storage::disk('local')->allFiles('letterhead_issued'));
    }

    public function test_students_cannot_issue_and_others_cannot_see_or_download(): void
    {
        $r = $this->requestAsStudent(['attachments' => [$this->fakePdf()]]);
        $file = Attachment::firstOrFail();
        $intruder = User::factory()->create();
        $owner = User::factory()->owner()->create();

        $this->actingAs($this->student)->get(route('admin.letterheads.show', $r))->assertForbidden();
        $this->post(route('admin.letterheads.issue', $r), ['letter_pdf' => $this->fakePdf()])->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.letterheads.issue', $r), ['letter_pdf' => $this->fakePdf()]);

        foreach ([$intruder, $owner] as $user) {
            $this->actingAs($user)->get(route('letterheads.show', $r))->assertForbidden();
            $this->get(route('letterheads.download', $r))->assertForbidden();
            $this->get(route('files.download', $file))->assertForbidden();
        }
        $this->actingAs($intruder)->get(route('letterheads.index'))->assertDontSee('Syarikat Sample');
        $this->actingAs($owner)->get(route('admin.letterheads.index'))->assertForbidden();
    }

    public function test_purpose_text_is_escaped(): void
    {
        $r = $this->requestAsStudent(['purpose' => '<script>alert(1)</script> letter to sample company']);

        $this->actingAs($this->admin)->get(route('admin.letterheads.show', $r))
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }
}
