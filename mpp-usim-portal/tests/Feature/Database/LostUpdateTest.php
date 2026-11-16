<?php

namespace Tests\Feature\Database;

use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\EAduanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Review finding 3: explicit revision counters prevent lost updates.
 * (A real two-process race for announcements is in ConcurrencyTest.)
 */
class LostUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->adminA, $this->adminB] = User::factory()->admin()->count(2)->create()->all();
    }

    private function editAnnouncement(User $admin, Announcement $a, int $revision, string $title)
    {
        return $this->actingAs($admin)->put(route('admin.announcements.update', $a), [
            'title' => $title, 'content' => 'Body', 'action' => 'save', 'expected_revision' => $revision,
        ]);
    }

    /** Old check used updated_at (one-second precision): two edits in the same second both passed. */
    public function test_competing_announcement_edits_within_the_same_second_give_one_save_and_one_conflict(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 03:00:00', 'UTC')); // the clock does not move at all
        $a = Announcement::factory()->published()->for($this->adminA, 'author')->create(['title' => 'Original']);
        $loaded = $a->fresh();

        $this->editAnnouncement($this->adminA, $a, $loaded->revision, 'Edit by A')->assertSessionHas('success');
        $afterA = $a->fresh();
        $this->assertEquals($loaded->updated_at, $afterA->updated_at, 'same second: a timestamp check could not tell the edits apart');

        $this->editAnnouncement($this->adminB, $a, $loaded->revision, 'Edit by B')
            ->assertRedirect(route('admin.announcements.edit', $a))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'changed this announcement after you opened it'));

        $this->assertSame('Edit by A', $a->fresh()->title);
        $this->assertSame(2, $a->fresh()->revision);
        $this->assertSame(1, AuditLog::where('action_performed', 'announcement_updated')->count(), 'the refused edit is not audited');
    }

    /** After a validation error the form must keep the revision originally loaded, not pick up a newer one. */
    public function test_form_redisplayed_after_a_validation_error_keeps_the_original_revision(): void
    {
        $a = Announcement::factory()->published()->for($this->adminA, 'author')->create(['title' => 'Original']);

        $this->editAnnouncement($this->adminB, $a, 1, 'Edit by B')->assertSessionHas('success'); // now revision 2

        // Admin A, still on revision 1, submits an empty title and gets the form back.
        $this->actingAs($this->adminA)->from(route('admin.announcements.edit', $a))
            ->put(route('admin.announcements.update', $a), ['title' => '', 'content' => 'Body', 'action' => 'save', 'expected_revision' => 1])
            ->assertSessionHasErrors('title');
        $this->get(route('admin.announcements.edit', $a))->assertSee('name="expected_revision" value="1"', false);

        $this->editAnnouncement($this->adminA, $a, 1, 'Edit by A')->assertSessionHas('warning');
        $this->assertSame('Edit by B', $a->fresh()->title);
    }

    public function test_an_older_eaduan_form_cannot_overwrite_a_priority_only_change(): void
    {
        $student = User::factory()->create();
        $report = app(EAduanService::class)->submit($student, ['title' => 'Lamp', 'description' => 'Broken lamp near the path', 'category' => 'Facilities']);
        $loaded = $report->fresh(); // admin A opens the report: open, medium, revision 1

        // Admin B changes only the priority.
        $this->actingAs($this->adminB)->post(route('admin.aduan.update', $report), [
            'expected_status' => 'open', 'expected_revision' => 1, 'status' => 'open', 'priority' => 'high',
        ])->assertSessionHas('success', 'Priority updated.');

        $notificationsBefore = UserNotification::count();

        // Admin A submits the old form: the status still matches, but the revision does not.
        $this->actingAs($this->adminA)->post(route('admin.aduan.update', $report), [
            'expected_status' => $loaded->status->value, 'expected_revision' => $loaded->revision, 'status' => 'in_progress', 'priority' => 'medium',
        ])->assertRedirect(route('admin.aduan.show', $report))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'changed this report (its status or priority) after you opened it'));

        $fresh = $report->fresh();
        $this->assertSame(AduanPriority::High, $fresh->priority, 'the priority change survives');
        $this->assertSame(AduanStatus::Open, $fresh->status);
        $this->assertSame(2, $fresh->revision);
        $this->assertSame(1, AuditLog::where('action_performed', 'e_aduan_updated')->count(), 'no misleading audit entry for the refused form');
        $this->assertSame($notificationsBefore, UserNotification::count(), 'no notification for the refused form');
    }

    public function test_revisions_start_at_one_and_rise_only_on_real_changes(): void
    {
        $student = User::factory()->create();
        $service = app(EAduanService::class);
        $report = $service->submit($student, ['title' => 'T', 'description' => 'Long enough text', 'category' => 'Other']);
        $this->assertSame(1, $report->fresh()->revision);

        $service->updateStatus($this->adminA, $report->complaint_id, AduanStatus::Open, 1, AduanStatus::Open, AduanPriority::Medium);
        $this->assertSame(1, $report->fresh()->revision, 'nothing changed: no new revision');

        $service->updateStatus($this->adminA, $report->complaint_id, AduanStatus::Open, 1, AduanStatus::InProgress, AduanPriority::Medium);
        $this->assertSame(2, $report->fresh()->revision);

        $this->expectException(\App\Exceptions\Domain\StaleRecordException::class);
        $service->updateStatus($this->adminB, $report->complaint_id, AduanStatus::InProgress, 1, AduanStatus::Resolved);
    }

    public function test_archiving_makes_an_open_announcement_edit_form_stale(): void
    {
        $a = Announcement::factory()->published()->for($this->adminA, 'author')->create();
        $this->actingAs($this->adminB)->post(route('admin.announcements.archive', $a));
        $this->assertSame(2, $a->fresh()->revision);
    }
}
