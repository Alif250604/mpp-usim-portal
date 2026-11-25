<?php

namespace Tests\Feature;

use App\Enums\AduanPriority;
use App\Enums\ProposalStatus;
use App\Models\Announcement;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\OpensProposalPhase;
use Tests\TestCase;

/** Decision 35: interactive student home and administrator dashboard. */
class InteractiveDashboardTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
        $this->student = User::factory()->create(['first_name' => 'Alif', 'last_name' => 'Farhan']);
    }

    private function date(int $days): string
    {
        return now()->setTimezone(config('app.display_timezone'))->addDays($days)->toDateString();
    }

    private function duty(string $title, int $inDays, ?User $student = null): VolunteerProgram
    {
        $program = VolunteerProgram::factory()->create(['title' => $title, 'event_date' => $this->date($inDays), 'deadline' => $this->date(min($inDays, 0) - 1)]);
        (new VolunteerRegistration)->forceFill([
            'program_id' => $program->program_id, 'user_id' => ($student ?? $this->student)->user_id,
            'status' => 'registered', 'registered_at' => now(),
        ])->save();

        return $program;
    }

    public function test_new_student_sees_a_greeting_and_friendly_empty_panels(): void
    {
        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSee('Selamat datang, Alif Farhan')
            ->assertSee('Nothing needs your attention right now.')
            ->assertDontSee('Needs your attention</h2>', false)
            ->assertSee('Upcoming events')->assertSee('No events in the next two months.')->assertSee('Browse volunteer programs')
            ->assertSee('Latest announcements')->assertSee('No announcements right now.')
            ->assertSee('Quick links')->assertSee('Submit event proposal')->assertSee(route('proposals.create'), false)
            ->assertSee(route('aduan.create'), false)->assertSee(route('letterheads.create'), false);
    }

    public function test_to_do_list_links_to_what_needs_the_student(): void
    {
        $revise = Proposal::factory()->create(['user_id' => $this->student->user_id, 'title' => 'Program Revise Me', 'status' => ProposalStatus::RevisionRequested]);
        $done = Proposal::factory()->create(['user_id' => $this->student->user_id, 'title' => 'Karnival Selesai', 'status' => ProposalStatus::Approved, 'event_date' => $this->date(-2)]);
        Proposal::factory()->create(['user_id' => $this->student->user_id, 'title' => 'Future Approved', 'status' => ProposalStatus::Approved, 'event_date' => $this->date(10)]);
        $duty = $this->duty('Gotong-royong Kolej', 3);
        app(NotificationService::class)->notify($this->student, 'volunteer_registered', ['entity_type' => 'volunteer_program', 'entity_id' => $duty->program_id]);

        $html = $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSee('Here is what needs you now.')
            ->assertSee('Needs your attention')
            ->assertSee('Revise and resubmit “Program Revise Me”', false)
            ->assertSee(route('proposals.edit', $revise), false)
            ->assertSee('Submit the post-program report for “Karnival Selesai”', false)
            ->assertSee(route('proposals.show', $done).'#post-program-report', false)
            ->assertDontSee('post-program report for “Future Approved”', false)
            ->assertSee('Your volunteer duty “Gotong-royong Kolej”', false)
            ->assertSee('1 unread notification')
            // Status chips on the proposal tile, words with colour.
            ->assertSee('2 approved')->assertSee('1 report due')
            ->getContent();

        $this->assertStringContainsString('is-waiting', $html);
    }

    public function test_upcoming_events_show_dates_badges_and_only_what_the_student_may_see(): void
    {
        $this->duty('Bantuan Banjir', 0);
        VolunteerProgram::factory()->create(['title' => 'Open Program Later', 'event_date' => $this->date(5), 'deadline' => $this->date(0)]);
        VolunteerProgram::factory()->create(['title' => 'Completed Not Mine', 'event_date' => $this->date(2), 'deadline' => $this->date(0), 'status' => 'completed']);
        Announcement::factory()->published()->create(['title' => 'Majlis Ilmu', 'event_date' => $this->date(1)]);
        Announcement::factory()->create(['title' => 'Draft Secret Event', 'event_date' => $this->date(1)]);
        Announcement::factory()->published()->create(['title' => 'Far Away Event', 'event_date' => $this->date(90)]);

        $res = $this->actingAs($this->student)->get(route('student.home'))->assertOk();
        $res->assertSeeInOrder(['Upcoming events', 'Bantuan Banjir', 'Your duty', 'Today', 'Majlis Ilmu', 'Tomorrow', 'Open Program Later', 'This week'])
            ->assertDontSee('Completed Not Mine')->assertDontSee('Draft Secret Event')
            ->assertSee(route('calendar.index'), false);

        // More than 60 days ahead: not an upcoming event (it is still a live notice under Latest announcements).
        $html = $res->getContent();
        $events = substr($html, strpos($html, 'id="events-title"'), strpos($html, 'id="notices-title"') - strpos($html, 'id="events-title"'));
        $this->assertStringNotContainsString('Far Away Event', $events);
    }

    public function test_latest_announcements_shows_the_three_newest_live_notices(): void
    {
        foreach (range(1, 4) as $i) {
            Announcement::factory()->published(now()->subDays(10 - $i))->create(['title' => "Notice number {$i}"]);
        }
        Announcement::factory()->published()->create(['title' => 'Expired notice', 'expires_at' => now()->subMinute()]);

        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSeeInOrder(['Latest announcements', 'Notice number 4', 'Notice number 3', 'Notice number 2'])
            ->assertDontSee('Notice number 1')->assertDontSee('Expired notice');
    }

    public function test_home_never_shows_another_students_records(): void
    {
        $other = User::factory()->create();
        Proposal::factory()->create(['user_id' => $other->user_id, 'title' => 'Other Revision', 'status' => ProposalStatus::RevisionRequested]);
        Proposal::factory()->create(['user_id' => $other->user_id, 'title' => 'Other Report Due', 'status' => ProposalStatus::Approved, 'event_date' => $this->date(-1)]);
        $this->duty('Other Student Duty', 2, $other);

        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertDontSee('Other Revision')->assertDontSee('Other Report Due')
            ->assertDontSee('Your duty')->assertSee('Nothing needs your attention right now.');
    }

    public function test_quick_link_explains_when_submissions_are_closed(): void
    {
        ProposalPhase::query()->update(['mode' => 'closed']);

        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSee('Submit event proposal (submissions closed)')
            ->assertDontSee('href="'.route('proposals.create').'"', false);
    }

    public function test_admin_dashboard_shows_what_to_open_first_and_this_weeks_events(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Waiting for you')->assertSee('Nothing is waiting.')
            ->assertSee('Events this week')->assertSee('No events in the next seven days.');

        $old = Proposal::factory()->create(['title' => 'Oldest Waiting', 'submitted_at' => now()->subDays(9), 'last_submitted_at' => now()->subDays(9)]);
        Proposal::factory()->create(['title' => 'Newer Waiting', 'submitted_at' => now()->subDay(), 'last_submitted_at' => now()->subDay()]);
        LetterheadRequest::factory()->create(['date_needed' => null]);
        $urgent = LetterheadRequest::factory()->create(['date_needed' => $this->date(1)]);
        EAduan::factory()->create(['title' => 'Low thing', 'priority' => AduanPriority::Low]);
        $high = EAduan::factory()->create(['title' => 'Broken stairs', 'priority' => AduanPriority::High]);
        VolunteerProgram::factory()->create(['title' => 'Program In Three Days', 'event_date' => $this->date(3), 'deadline' => $this->date(0)]);
        VolunteerProgram::factory()->create(['title' => 'Program In Ten Days', 'event_date' => $this->date(10), 'deadline' => $this->date(0)]);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Oldest proposal waiting')->assertSee('Oldest Waiting')->assertDontSee('Newer Waiting')
            ->assertSee(route('admin.proposals.show', $old), false)
            ->assertSee('Most urgent letterhead request')->assertSee(route('admin.letterheads.show', $urgent), false)->assertSee('Due soon')
            ->assertSee('E-Aduan to handle first')->assertSee('Broken stairs')->assertSee('High priority')
            ->assertSee(route('admin.aduan.show', $high), false)
            ->assertSee('Program In Three Days')->assertDontSee('Program In Ten Days');
    }
}
