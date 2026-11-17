<?php

namespace Tests\Feature\Database;

use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VolunteerProgram;
use App\Services\EAduanService;
use App\Services\Files\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/** Blueprint checks 9 (reports/files), 10, 15 and 17 plus E-Aduan state rules. */
class EAduanPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private EAduanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->service = app(EAduanService::class);
    }

    private function report(User $student): EAduan
    {
        return $this->service->submit($student, [
            'title' => 'Broken light', 'description' => 'CONFIDENTIAL complaint text', 'category' => 'Facilities', 'location' => 'Sample Block A',
        ], [$this->fakePdf('evidence.pdf')]);
    }

    /** Check 9 */
    public function test_another_student_cannot_read_report_or_guess_its_attachment(): void
    {
        $owner = User::factory()->create();
        $report = $this->report($owner);
        $file = Attachment::firstOrFail();
        $intruder = User::factory()->create();

        $this->assertTrue($owner->can('view', $report));
        $this->assertTrue(User::factory()->admin()->create()->can('view', $report));
        $this->assertFalse($intruder->can('view', $report));
        $this->actingAs($intruder)->get(route('files.download', $file))->assertForbidden();
        $this->actingAs($intruder)->get(route('files.download', $file->attachment_id + 999))->assertNotFound();
    }

    /** Check 17: the owner sees audit metadata but cannot read the report or download its files. */
    public function test_owner_sees_metadata_only(): void
    {
        $report = $this->report(User::factory()->create());
        $file = Attachment::firstOrFail();
        $systemOwner = User::factory()->owner()->create();

        $this->assertFalse($systemOwner->can('view', $report));
        $this->actingAs($systemOwner)->get(route('files.download', $file))->assertForbidden();

        $log = AuditLog::where('action_performed', 'e_aduan_submitted')->firstOrFail();
        $this->actingAs($systemOwner)->get(route('audit.show', $log))
            ->assertOk()
            ->assertSee('e_aduan')
            ->assertDontSee('CONFIDENTIAL complaint text')
            ->assertDontSee('Broken light');

        foreach (AuditLog::all() as $entry) {
            $this->assertStringNotContainsString('CONFIDENTIAL', json_encode($entry->details));
        }
        foreach (UserNotification::all() as $n) {
            $this->assertStringNotContainsString('CONFIDENTIAL', json_encode($n->data));
        }
    }

    /** Check 10: polymorphic parent integrity is enforced by the service. */
    public function test_attachment_with_missing_or_wrong_parent_is_rejected(): void
    {
        $files = app(AttachmentService::class);
        $student = User::factory()->create();
        $staged = $files->stage($this->fakePdf(), 'e_aduan');

        $unsaved = new EAduan(['title' => 'x', 'description' => 'x', 'category' => 'x']);
        try {
            $files->record($student, $unsaved, $staged);
            $this->fail('Missing parent must be rejected');
        } catch (InvalidArgumentException) {
        }

        $ghost = (new EAduan)->forceFill(['complaint_id' => 424242]);
        $ghost->exists = true;
        try {
            $files->record($student, $ghost, $staged);
            $this->fail('Non-existent parent must be rejected');
        } catch (InvalidArgumentException) {
        }

        // A user account is never an attachment parent. (Volunteer programs used to be the example
        // here; since 17 Nov 2026 they are valid parents for their poster image.)
        try {
            $files->record($student, $student, $staged);
            $this->fail('Wrong parent type must be rejected');
        } catch (InvalidArgumentException) {
        }

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_upload_count_limit_is_enforced(): void
    {
        $this->expectException(InvalidUploadException::class);
        $this->service->submit(User::factory()->create(), ['title' => 't', 'description' => 'd', 'category' => 'c'],
            [$this->fakePdf(), $this->fakePdf(), $this->fakePdf(), $this->fakePdf()]);
    }

    public function test_status_transitions_priority_and_reason_codes(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $report = $this->report($student);
        $this->assertSame(AduanPriority::Medium, $report->fresh()->priority, 'blueprint default priority');

        $this->service->updateStatus($admin, $report->complaint_id, AduanStatus::Open, $report->fresh()->revision, AduanStatus::InProgress, AduanPriority::High);
        $this->assertSame(AduanPriority::High, $report->fresh()->priority);
        $this->assertDatabaseHas('notifications', ['user_id' => $student->user_id, 'type' => 'e_aduan_status_changed']);

        try {
            $this->service->updateStatus($admin, $report->complaint_id, AduanStatus::Open, $report->fresh()->revision, AduanStatus::Resolved);
            $this->fail('Stale expected status');
        } catch (StaleRecordException) {
        }

        try {
            $this->service->updateStatus($admin, $report->complaint_id, AduanStatus::InProgress, $report->fresh()->revision, AduanStatus::Closed);
            $this->fail('Closing without resolving needs a reason code');
        } catch (InvalidArgumentException) {
        }

        try {
            // A letterhead-only reason is not valid for E-Aduan.
            $this->service->updateStatus($admin, $report->complaint_id, AduanStatus::InProgress, $report->fresh()->revision, AduanStatus::Closed, null, 'insufficient_time');
            $this->fail('Letterhead reason must be refused for E-Aduan');
        } catch (InvalidArgumentException) {
        }

        $this->service->updateStatus($admin, $report->complaint_id, AduanStatus::InProgress, $report->fresh()->revision, AduanStatus::Closed, null, 'duplicate');
        $this->assertSame(AduanStatus::Closed, $report->fresh()->status);

        $this->expectException(InvalidTransitionException::class);
        $this->service->updateStatus($admin, $report->complaint_id, AduanStatus::Closed, $report->fresh()->revision, AduanStatus::Open);
    }
}
