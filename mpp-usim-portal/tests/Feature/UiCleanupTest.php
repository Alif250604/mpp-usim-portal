<?php

namespace Tests\Feature;

use App\Mail\BroadcastMail;
use App\Models\Announcement;
use App\Models\EmailBroadcast;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Services\BroadcastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Interface changes of decision 31 (24 Nov 2026). */
class UiCleanupTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->student = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * 1. Decision 31 removed the "Latest announcements" panel; decision 35 (26 Nov 2026) brought it back to the
     * student home at the researcher's request. The administrator dashboard still has none.
     */
    public function test_latest_announcements_panel_is_on_the_student_home_only(): void
    {
        $a = Announcement::factory()->published()->create(['published_by' => $this->admin->user_id, 'title' => 'Majlis Ilmu Bulanan']);

        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSee('Latest announcements')->assertSee('Majlis Ilmu Bulanan')->assertSee(route('announcements.show', $a), false);
        $this->get(route('announcements.index'))->assertOk()->assertSee('Majlis Ilmu Bulanan');
        $this->get(route('announcements.show', $a))->assertOk();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Latest announcements')->assertDontSee('Majlis Ilmu Bulanan');
    }

    /** 5. Volunteer and Announcement sit next to each other, and each link opens its page. */
    public function test_menus_put_volunteer_and_announcement_side_by_side(): void
    {
        $html = $this->actingAs($this->student)->get(route('student.home'))->assertOk()->getContent();
        $this->assertMenuOrder($html, [
            route('proposals.index'), route('letterheads.index'), route('volunteer.index'), route('announcements.index'), route('aduan.index'),
        ]);
        $this->assertAdjacent($html, route('volunteer.index'), route('announcements.index'));
        foreach (['volunteer.index', 'announcements.index', 'aduan.index'] as $name) {
            $this->get(route($name))->assertOk();
        }

        $html = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertMenuOrder($html, [
            route('admin.letterheads.index'), route('admin.volunteer.index'), route('admin.announcements.index'), route('admin.aduan.index'), route('admin.email.index'),
        ]);
        $this->assertAdjacent($html, route('admin.volunteer.index'), route('admin.announcements.index'));
        foreach (['admin.volunteer.index', 'admin.announcements.index', 'admin.aduan.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    /** 6. The button always reads "Send". */
    public function test_email_form_button_reads_send(): void
    {
        $p = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id]);
        $this->actingAs($this->admin)->get(route('admin.email.create', ['type' => 'volunteer_program', 'id' => $p->program_id]))->assertOk()
            ->assertSee('>Send</button>', false)->assertDontSee('Send or schedule');

        $b = app(BroadcastService::class)->schedule($this->admin, 'volunteer_program', $p->program_id, now()->addDay());
        $this->get(route('admin.email.edit', $b))->assertOk()->assertSee('>Send</button>', false)->assertDontSee('Save new time');
    }

    /** 6. "Send now" starts at once even when the date field holds a value. */
    public function test_send_now_ignores_a_filled_in_date(): void
    {
        User::factory()->count(2)->create();
        $p = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id]);

        $this->actingAs($this->admin)->post(route('admin.email.store'), [
            'type' => 'volunteer_program', 'id' => $p->program_id, 'when' => 'now', 'send_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ])->assertRedirect(route('admin.email.index'))->assertSessionHas('success');

        $b = EmailBroadcast::sole();
        $this->assertTrue($b->scheduled_at->lte(now()), 'scheduled for now, not the date in the field');
        app(BroadcastService::class)->processDue();
        Mail::assertSent(BroadcastMail::class, 3); // this test's student and the two others
    }

    /** 6. "Schedule" uses the Malaysia date and time; missing or invalid stops it and sends nothing. */
    public function test_schedule_needs_a_valid_malaysia_date_and_time(): void
    {
        $p = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id]);
        $base = ['type' => 'volunteer_program', 'id' => $p->program_id, 'when' => 'later'];

        $this->actingAs($this->admin)->post(route('admin.email.store'), $base + ['send_at' => ''])->assertSessionHasErrors('send_at');
        $this->post(route('admin.email.store'), $base + ['send_at' => 'not-a-date'])->assertSessionHasErrors('send_at');
        $this->post(route('admin.email.store'), $base + ['send_at' => '2026-13-45T25:99'])->assertSessionHasErrors('send_at');
        $this->assertSame(0, EmailBroadcast::count());

        $at = now()->setTimezone('Asia/Kuala_Lumpur')->addDays(3)->setTime(8, 30);
        $this->post(route('admin.email.store'), $base + ['send_at' => $at->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertTrue(EmailBroadcast::sole()->scheduled_at->eq($at->copy()->utc()));

        app(BroadcastService::class)->processDue();
        Mail::assertNothingSent();
    }

    /** @param list<string> $urls expected order in the main menu */
    private function assertMenuOrder(string $html, array $urls): void
    {
        $nav = substr($html, strpos($html, 'id="mainNav"'));
        $nav = substr($nav, 0, strpos($nav, '</ul>'));
        $positions = array_map(fn ($u) => strpos($nav, 'href="'.$u.'"'), $urls);
        foreach ($positions as $i => $pos) {
            $this->assertNotFalse($pos, "menu link missing: {$urls[$i]}");
        }
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'menu order: '.implode(' → ', $urls));
    }

    /** Volunteer is directly followed by Announcement in the main menu. */
    private function assertAdjacent(string $html, string $volunteer, string $announcement): void
    {
        $nav = substr($html, strpos($html, 'id="mainNav"'));
        $nav = substr($nav, 0, strpos($nav, '</ul>'));
        preg_match_all('/<a class="nav-link[^"]*"[^>]*?href="([^"]+)"/s', $nav, $m);
        $links = $m[1];
        $v = array_search($volunteer, $links, true);
        $this->assertNotFalse($v, 'Volunteer link in the menu');
        $this->assertSame($announcement, $links[$v + 1] ?? null, 'Announcement directly after Volunteer');
    }
}
