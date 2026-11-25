<?php

namespace Tests\Feature;

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Journey 4 through the real screens: ANN-01..05, TC-11 and the storyboard error paths. */
class AnnouncementJourneyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->student = User::factory()->create();
    }

    private function post_(array $o = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.announcements.store'), $o + [
            'title' => 'Pendaftaran Kursus Kepimpinan', 'content' => "Registration opens Monday.\nVenue: Dewan Sample.", 'action' => 'publish',
        ]);
    }

    /** TC-11: a published notice appears at the top of the feed, in date order, after the page is loaded. */
    public function test_tc11_published_notice_appears_first_in_the_feed(): void
    {
        Announcement::factory()->published(now()->subDay())->create(['title' => 'Older notice']);

        $this->post_()->assertRedirect(route('admin.announcements.index', ['tab' => 'published']));
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'announcement_published', 'target_entity' => 'announcement']);

        $this->actingAs($this->student)->get(route('announcements.index'))
            ->assertOk()
            ->assertSeeInOrder(['Pendaftaran Kursus Kepimpinan', 'Older notice']);
        // Decision 35: the newest notices are back on the student home, newest first.
        $this->get(route('student.home'))->assertOk()->assertSeeInOrder(['Latest announcements', 'Pendaftaran Kursus Kepimpinan', 'Older notice']);
    }

    public function test_ann04_details_show_full_content(): void
    {
        $this->post_();
        $a = Announcement::firstOrFail();

        $this->actingAs($this->student)->get(route('announcements.show', $a))
            ->assertOk()->assertSee('Registration opens Monday.')->assertSee('Venue: Dewan Sample.')->assertSee('Campus announcements</a>', false);
    }

    public function test_draft_is_saved_but_hidden_until_published(): void
    {
        $this->post_(['action' => 'draft'])->assertRedirect(route('admin.announcements.index', ['tab' => 'draft']));
        $a = Announcement::firstOrFail();
        $this->assertSame(AnnouncementStatus::Draft, $a->status);
        $this->assertNull($a->published_at);

        $this->actingAs($this->student)->get(route('announcements.index'))->assertDontSee('Pendaftaran Kursus Kepimpinan')->assertSee('No announcements right now');
        $this->get(route('announcements.show', $a))->assertNotFound();

        // Publish the draft from the editor.
        $this->actingAs($this->admin)->put(route('admin.announcements.update', $a), [
            'title' => $a->title, 'content' => $a->content, 'action' => 'publish', 'expected_revision' => $a->revision,
        ])->assertSessionHas('success');
        $this->assertSame(AnnouncementStatus::Published, $a->fresh()->status);
        $this->assertNotNull($a->fresh()->published_at);
        $this->actingAs($this->student)->get(route('announcements.index'))->assertSee('Pendaftaran Kursus Kepimpinan');
    }

    public function test_empty_title_or_content_is_refused_with_field_errors(): void
    {
        $this->post_(['title' => '  ', 'content' => ''])->assertSessionHasErrors(['title', 'content']);
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_expiry_is_entered_in_malaysia_time_and_hides_the_notice_afterwards(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 02:00:00', 'UTC')); // 10:00 in Kuala Lumpur

        $this->post_(['expires_at' => '2026-12-01T18:00'])->assertSessionHasNoErrors();
        $a = Announcement::firstOrFail();
        $this->assertSame('2026-12-01 10:00:00', $a->expires_at->format('Y-m-d H:i:s'), 'stored in UTC');

        $this->actingAs($this->student)->get(route('announcements.index'))->assertSee($a->title);

        $this->travelTo(Carbon::parse('2026-12-01 10:00:01', 'UTC')); // 18:00:01 Kuala Lumpur
        $this->get(route('announcements.index'))->assertDontSee($a->title);
        $this->get(route('announcements.show', $a))->assertNotFound();
    }

    public function test_publishing_with_an_expiry_in_the_past_is_refused(): void
    {
        $this->post_(['expires_at' => now()->subDay()->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors(['expires_at' => 'The expiry date must be after the publication time.']);
        $this->assertDatabaseCount('announcements', 0);
    }

    /** ANN-05: editing keeps the publication time; archiving removes it from the feed on the next load. */
    public function test_ann05_edit_keeps_publication_time_and_archive_removes_from_feed(): void
    {
        $this->post_();
        $a = Announcement::firstOrFail();
        $publishedAt = $a->published_at->toIso8601String();

        $this->travel(2)->hours();
        $this->actingAs($this->admin)->put(route('admin.announcements.update', $a), [
            'title' => 'Pendaftaran Kursus Kepimpinan (updated)', 'content' => 'New venue.', 'action' => 'save',
            'expected_revision' => $a->revision,
        ])->assertSessionHas('success', 'Announcement saved.');
        $this->assertSame($publishedAt, $a->fresh()->published_at->toIso8601String());

        $this->post(route('admin.announcements.archive', $a))->assertRedirect(route('admin.announcements.index', ['tab' => 'archived']));
        $this->assertSame(AnnouncementStatus::Archived, $a->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'announcement_archived', 'target_id' => $a->announcement_id]);

        $this->actingAs($this->student)->get(route('announcements.index'))->assertDontSee('updated');
        $this->actingAs($this->admin)->get(route('admin.announcements.edit', $a))->assertRedirect(route('admin.announcements.index', ['tab' => 'archived']));
    }

    public function test_concurrent_edit_from_an_old_page_is_refused(): void
    {
        $this->post_();
        $a = Announcement::firstOrFail();
        $loaded = $a->revision;

        $this->travel(1)->minutes();
        $this->actingAs($this->admin)->put(route('admin.announcements.update', $a), ['title' => 'Edit by A', 'content' => 'A', 'action' => 'save', 'expected_revision' => $loaded]);

        $this->actingAs(User::factory()->admin()->create())->put(route('admin.announcements.update', $a), [
            'title' => 'Edit by B', 'content' => 'B', 'action' => 'save', 'expected_revision' => $loaded,
        ])->assertSessionHas('warning', fn ($m) => str_contains($m, 'changed this announcement after you opened it'));

        $this->assertSame('Edit by A', $a->fresh()->title);
    }

    public function test_students_and_owner_read_but_cannot_publish(): void
    {
        $owner = User::factory()->owner()->create();
        $this->post_();
        $a = Announcement::firstOrFail();

        foreach ([$this->student, $owner] as $reader) {
            $this->actingAs($reader)->get(route('announcements.index'))->assertOk()->assertSee($a->title)->assertDontSee('Manage announcements');
            $this->get(route('admin.announcements.index'))->assertForbidden();
            $this->get(route('admin.announcements.create'))->assertForbidden();
            $this->post(route('admin.announcements.store'), ['title' => 'x', 'content' => 'y', 'action' => 'publish'])->assertForbidden();
            $this->post(route('admin.announcements.archive', $a))->assertForbidden();
        }

        $this->assertDatabaseCount('announcements', 1);
        $this->assertSame(AnnouncementStatus::Published, $a->fresh()->status);
    }

    public function test_script_like_content_is_displayed_safely(): void
    {
        $this->post_(['title' => 'Notice <b>bold</b>', 'content' => '<script>alert("x")</script> Hello']);
        $a = Announcement::firstOrFail();

        $this->actingAs($this->student)->get(route('announcements.show', $a))
            ->assertDontSee('<script>alert("x")</script>', false)
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<b>bold</b>', false);
    }

    public function test_admin_manage_tabs_and_empty_states(): void
    {
        $this->actingAs($this->admin)->get(route('admin.announcements.index'))->assertOk()->assertSee('No published announcements');
        $this->post_(['action' => 'draft']);
        $this->get(route('admin.announcements.index', ['tab' => 'draft']))->assertSee('Pendaftaran Kursus Kepimpinan')->assertSee('Drafts (1)');
    }
}
