<?php

namespace Tests\Feature\Database;

use Tests\Concerns\OpensProposalPhase;
use App\Enums\ProposalStatus;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationService;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Retention decision (16 Nov 2026): only temporary data is removed after 7 days. */
class RetentionTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    public function test_prunes_only_old_temporary_data_and_keeps_records_and_referenced_files(): void
    {
        Storage::fake('local');
        $this->openProposalPhase();
        $disk = Storage::disk('local');
        $student = User::factory()->create();
        User::factory()->admin()->create();
        $notifications = app(NotificationService::class);

        // A real proposal with its referenced file, created 10 days ago.
        $this->travel(-10)->days();
        $proposal = app(ProposalService::class)->submit($student, [
            'title' => 'T', 'description' => 'D', 'category' => 'C', 'budget' => '1', 'event_date' => '2027-01-01', 'venue' => 'V',
        ], $this->fakePdf());
        $referenced = Attachment::firstOrFail()->storage_path;

        $oldRead = $notifications->notify($student, 'proposal_decided', ['entity_type' => 'proposal', 'entity_id' => 1]);
        $oldUnread = $notifications->notify($student, 'proposal_decided', ['entity_type' => 'proposal', 'entity_id' => 1]);
        $notifications->markRead($student, $oldRead->notification_id);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $student->user_id, 'payload' => 'x', 'last_activity' => now()->getTimestamp()]);
        $this->travelBack();

        // Orphaned files: one old, one fresh (could be an in-flight upload).
        $disk->put('proposal/2026/11/old-orphan.pdf', 'x');
        touch($disk->path('proposal/2026/11/old-orphan.pdf'), now()->subDays(8)->getTimestamp());
        touch($disk->path($referenced), now()->subDays(10)->getTimestamp());
        $disk->put('proposal/2026/11/fresh-orphan.pdf', 'x');

        $recentRead = $notifications->notify($student, 'proposal_decided', ['entity_type' => 'proposal', 'entity_id' => 1]);
        $notifications->markRead($student, $recentRead->notification_id);
        DB::table('sessions')->insert(['id' => 'new-session', 'user_id' => $student->user_id, 'payload' => 'x', 'last_activity' => now()->getTimestamp()]);

        $auditBefore = AuditLog::count();

        // Dry run changes nothing.
        $this->artisan('portal:prune-temporary', ['--dry-run' => true])
            ->expectsOutputToContain('Would remove (older than 7 days): 1 read notification(s), 1 expired session(s), 1 orphaned file(s).')
            ->assertSuccessful();
        $disk->assertExists('proposal/2026/11/old-orphan.pdf');

        $this->artisan('portal:prune-temporary')->assertSuccessful();

        // Removed: old READ notification, old session, old unreferenced file.
        $this->assertNull(UserNotification::find($oldRead->notification_id));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $disk->assertMissing('proposal/2026/11/old-orphan.pdf');

        // Kept: unread and recent notifications, recent session, fresh orphan, referenced file, all records.
        $this->assertNotNull(UserNotification::find($oldUnread->notification_id));
        $this->assertNotNull(UserNotification::find($recentRead->notification_id));
        $this->assertDatabaseHas('sessions', ['id' => 'new-session']);
        $disk->assertExists('proposal/2026/11/fresh-orphan.pdf');
        $disk->assertExists($referenced);
        $this->assertSame(ProposalStatus::Pending, Proposal::firstOrFail()->status);
        $this->assertSame($auditBefore, AuditLog::count());
    }

    public function test_command_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('portal:prune-temporary')->assertSuccessful();
    }
}
