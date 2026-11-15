<?php

namespace Tests\Feature\Database;

use App\Enums\AnnouncementStatus;
use App\Enums\LetterheadStatus;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\Announcement;
use App\Models\LetterheadRequest;
use App\Models\User;
use App\Services\LetterheadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Blueprint checks 13 (service side) and 14. */
class LetterheadAndAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_issuance_sets_issuer_time_and_private_path_together_and_only_once(): void
    {
        $service = app(LetterheadService::class);
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $request = $service->request($student, ['purpose' => 'Letter to sample sponsor', 'template_type' => 'sponsorship', 'date_needed' => '2027-01-15']);
        $this->assertSame(LetterheadStatus::Pending, $request->status);
        $this->assertNull($request->file_path);

        $issued = $service->issue($admin, $request->request_id, $this->fakePdf('official.pdf'));
        $this->assertSame(LetterheadStatus::Issued, $issued->status);
        $this->assertSame($admin->user_id, $issued->issued_by);
        $this->assertNotNull($issued->issued_at);
        Storage::disk('local')->assertExists($issued->file_path);
        $this->assertArrayNotHasKey('file_path', $issued->toArray(), 'private path is never serialised');

        // A stale second issuance cannot replace the document; its new file is cleaned up.
        $firstPath = $issued->file_path;
        try {
            $service->issue(User::factory()->admin()->create(), $request->request_id, $this->fakePdf('other.pdf'));
            $this->fail('Second issuance must conflict');
        } catch (StaleRecordException) {
        }
        $this->assertSame($firstPath, $request->fresh()->file_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('letterhead_issued'));
    }

    public function test_issued_pdf_download_is_limited_to_requester_and_admins(): void
    {
        $service = app(LetterheadService::class);
        $student = User::factory()->create();
        $request = $service->request($student, ['purpose' => 'P', 'template_type' => 'general']);

        $this->actingAs($student)->get(route('letterheads.download', $request))->assertForbidden(); // still pending

        $service->issue(User::factory()->admin()->create(), $request->request_id, $this->fakePdf());
        $this->actingAs($student)->get(route('letterheads.download', $request))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('letterheads.download', $request))->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get(route('letterheads.download', $request))->assertForbidden();
    }

    public function test_issued_letter_must_be_a_real_pdf(): void
    {
        $service = app(LetterheadService::class);
        $request = $service->request(User::factory()->create(), ['purpose' => 'P', 'template_type' => 'general']);

        $this->expectException(InvalidUploadException::class);
        $service->issue(User::factory()->admin()->create(), $request->request_id, $this->disguisedExecutable());
    }

    public function test_rejection_records_reason_code_only_in_audit(): void
    {
        $service = app(LetterheadService::class);
        $request = $service->request(User::factory()->create(), ['purpose' => 'P', 'template_type' => 'general']);
        try {
            // An E-Aduan-only reason is not valid for letterheads.
            $service->reject(User::factory()->admin()->create(), $request->request_id, 'out_of_scope');
            $this->fail('E-Aduan reason must be refused for letterheads');
        } catch (\InvalidArgumentException) {
        }

        $service->reject(User::factory()->admin()->create(), $request->request_id, 'insufficient_time');

        $this->assertSame(LetterheadStatus::Rejected, $request->fresh()->status);
        $this->assertNull($request->fresh()->issued_by);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'letterhead_rejected', 'target_entity' => 'letterhead_request']);
    }

    /** Check 14 */
    public function test_feed_excludes_draft_future_archived_and_expired_notices(): void
    {
        $visibleOld = Announcement::factory()->published(now()->subDays(3))->create(['title' => 'Visible older']);
        $visibleNew = Announcement::factory()->published(now()->subHour())->create(['title' => 'Visible newer']);
        Announcement::factory()->create(['title' => 'Draft']);
        Announcement::factory()->published(now()->addDay())->create(['title' => 'Future']);
        Announcement::factory()->published(now()->subDays(5))->create(['title' => 'Expired', 'expires_at' => now()->subMinute()]);
        Announcement::factory()->create(['title' => 'Archived', 'status' => AnnouncementStatus::Archived, 'published_at' => now()->subDays(2)]);

        $titles = Announcement::query()->activeFeed()->pluck('title')->all();

        $this->assertSame(['Visible newer', 'Visible older'], $titles);
        $this->assertNotNull($visibleOld);
        $this->assertNotNull($visibleNew);
    }
}
