<?php

namespace Tests\Feature\Database;

use Tests\Concerns\OpensProposalPhase;
use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Exceptions\Domain\InvalidUploadException;
use App\Models\Attachment;
use App\Models\EAduan;
use App\Models\User;
use App\Services\EAduanService;
use App\Services\Files\AttachmentService;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Review 17 Nov 2026 (storage exhaustion). Decided: a per-account cumulative upload allowance and a
 * server free-space floor, OFF until the sizes are agreed. These tests switch them on with test-only
 * values; the concurrent case is in ConcurrencyTest.
 */
class UploadQuotaTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
        Storage::fake('local');
        $this->student = User::factory()->create();
    }

    /** A genuine PDF (finfo: application/pdf) of about $kb kilobytes. */
    private function pdf(int $kb, string $name = 'evidence.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, "%PDF-1.4\n".str_repeat('0', $kb * 1024 - 9));

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function submitReport(array $files)
    {
        return $this->actingAs($this->student)->post(route('aduan.store'), [
            'title' => 'Lamp', 'category' => 'Facilities', 'description' => 'The lamp has been broken for a week.',
            'attachments' => $files,
        ]);
    }

    private function storedFiles(): int
    {
        return count(Storage::disk('local')->allFiles());
    }

    public function test_agreed_sizes_are_the_defaults(): void
    {
        $source = file_get_contents(config_path('portal.php'));
        $this->assertStringContainsString("env('PORTAL_UPLOAD_QUOTA_KB', 204800)", $source);
        $this->assertStringContainsString("env('PORTAL_MIN_FREE_DISK_KB', 5242880)", $source);
    }

    /** phpunit.xml sets both to null, as an operator would in .env to switch them off. */
    public function test_quota_can_be_switched_off(): void
    {
        $this->assertNull(config('portal.quota.per_account_kb'));
        $this->assertNull(config('portal.quota.min_free_disk_kb'));
        $this->assertNull(AttachmentService::quotaBytes());

        $this->submitReport([$this->pdf(400)])->assertSessionHasNoErrors();
        $this->submitReport([$this->pdf(400)])->assertSessionHasNoErrors();
        $this->assertSame(2, EAduan::count());
    }

    public function test_an_upload_that_would_exceed_the_allowance_is_refused_and_leaves_nothing_behind(): void
    {
        config(['portal.quota.per_account_kb' => 100]);

        $this->submitReport([$this->pdf(60)])->assertSessionHasNoErrors();
        $this->submitReport([$this->pdf(60)])
            ->assertSessionHasErrors(['attachments' => 'This upload (60 KB) would go over your account\'s file storage allowance: 60 KB of 100 KB already used. Please contact the MPP if you need more space.']);

        $this->assertSame(1, EAduan::count(), 'the refused report was not saved');
        $this->assertSame(1, Attachment::count());
        $this->assertSame(1, $this->storedFiles(), 'the refused file was deleted from storage');
        $this->assertSame(60 * 1024, app(AttachmentService::class)->usageBytes($this->student));
    }

    /** Staging 17 Nov 2026: with nothing uploaded yet, the message said "1 KB of 1 KB already used". */
    public function test_an_account_with_no_uploads_is_shown_as_zero_used(): void
    {
        config(['portal.quota.per_account_kb' => 1]);

        $this->submitReport([$this->pdf(3)])
            ->assertSessionHasErrors(['attachments' => 'This upload (3 KB) would go over your account\'s file storage allowance: 0 KB of 1 KB already used. Please contact the MPP if you need more space.']);
    }

    public function test_several_files_in_one_request_are_checked_together(): void
    {
        config(['portal.quota.per_account_kb' => 100]);

        $this->submitReport([$this->pdf(40), $this->pdf(40), $this->pdf(40)])->assertSessionHasErrors('attachments');

        $this->assertSame(0, EAduan::count());
        $this->assertSame(0, $this->storedFiles());
    }

    public function test_the_allowance_covers_every_module_and_each_account_separately(): void
    {
        config(['portal.quota.per_account_kb' => 100]);
        $other = User::factory()->create();

        app(ProposalService::class)->submit($this->student, [
            'title' => 'Event', 'description' => 'D', 'category' => 'Academic', 'budget' => '10',
            'event_date' => now()->addMonth()->toDateString(), 'venue' => 'Hall',
        ], $this->pdf(70, 'kertas-kerja.pdf'));

        $this->submitReport([$this->pdf(40)])->assertSessionHasErrors('attachments'); // 70 + 40 > 100

        $this->actingAs($other)->post(route('aduan.store'), [
            'title' => 'Other', 'category' => 'Other', 'description' => 'Another student, own allowance.', 'attachments' => [$this->pdf(40)],
        ])->assertSessionHasNoErrors();
    }

    /** Preserved history: a resubmission that reuses the earlier document is never refused. */
    public function test_reused_document_on_resubmission_is_allowed_even_when_the_allowance_is_full(): void
    {
        config(['portal.quota.per_account_kb' => 100]);
        $service = app(ProposalService::class);
        $data = ['title' => 'Event', 'description' => 'D', 'category' => 'Academic', 'budget' => '10',
            'event_date' => now()->addMonth()->toDateString(), 'venue' => 'Hall'];

        $proposal = $service->submit($this->student, $data, $this->pdf(90, 'kertas-kerja.pdf'));
        $service->decide(User::factory()->admin()->create(), $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Add the schedule');

        $service->resubmit($this->student, $proposal->proposal_id, 1, $data); // no new file: the v1 document is copied
        $this->assertSame(2, $proposal->fresh()->submission_version);
        $this->assertSame(2, Attachment::count(), 'v1 is kept and v2 has its own copy');

        // The copy counts towards usage, so a new upload is now refused.
        $this->assertSame(180 * 1024, app(AttachmentService::class)->usageBytes($this->student));
        $this->submitReport([$this->pdf(1)])->assertSessionHasErrors('attachments');
    }

    public function test_a_failed_operation_does_not_use_up_the_allowance(): void
    {
        config(['portal.quota.per_account_kb' => 100]);

        EAduan::creating(function () {
            throw new \RuntimeException('simulated failure inside the transaction');
        });
        try {
            app(EAduanService::class)->submit($this->student, ['title' => 'T', 'description' => 'D', 'category' => 'Other'], [$this->pdf(90)]);
            $this->fail('the simulated failure should propagate');
        } catch (\RuntimeException) {
        }
        EAduan::flushEventListeners();

        $this->assertSame(0, app(AttachmentService::class)->usageBytes($this->student));
        $this->assertSame(0, $this->storedFiles(), 'the staged file was deleted');

        $this->submitReport([$this->pdf(90)])->assertSessionHasNoErrors();
    }

    public function test_server_free_space_floor_refuses_new_files_before_writing_them(): void
    {
        config(['portal.quota.min_free_disk_kb' => PHP_INT_MAX >> 11]); // far more than any disk has

        $this->expectException(InvalidUploadException::class);
        $this->expectExceptionMessage('server storage is nearly full');
        try {
            app(AttachmentService::class)->stage($this->pdf(1), 'e_aduan');
        } finally {
            $this->assertSame(0, $this->storedFiles());
        }
    }

    /** Requests above PHP's post_max_size get the portal's own page instead of a bare fallback. */
    public function test_oversized_request_shows_the_portal_413_page(): void
    {
        $this->actingAs($this->student)
            ->call('POST', route('aduan.store'), [], [], [], ['CONTENT_LENGTH' => (string) (1024 * 1024 * 1024)])
            ->assertStatus(413)
            ->assertSee('Files too large')
            ->assertSee('css/app.css', false)
            ->assertHeader('Content-Security-Policy', \App\Http\Middleware\SecurityHeaders::CONTENT_SECURITY_POLICY)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
