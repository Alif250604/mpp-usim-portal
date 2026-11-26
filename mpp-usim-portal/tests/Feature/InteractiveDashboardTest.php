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
            // Decision 36: the panel stays, with a compact empty state.
            ->assertSee('Needs your attention')->assertSee('You are all caught up. Nothing needs action from you right now.')
            ->assertSee('You have not submitted anything yet.')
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
            // Decision 36: each item names the record and has a button straight to the step.
            ->assertSeeInOrder(['id="todo-title"', 'Program Revise Me', 'Revision requested', 'href="'.route('proposals.edit', $revise).'"', 'Revise proposal'], false)
            ->assertSeeInOrder(['Post-program report', 'Karnival Selesai', 'Report due', 'href="'.route('proposals.show', $done).'#post-program-report"', 'Submit program report'], false)
            ->assertSeeInOrder(['Volunteer duty', 'Gotong-royong Kolej', 'View duty', 'id="recent-title"'], false)
            ->assertSee('1 unread notification')
            // Status chips on the proposal tile, words with colour.
            ->assertSee('2 approved')->assertSee('1 report due')
            ->getContent();

        $this->assertStringContainsString('is-waiting', $html);
        $todo = substr($html, strpos($html, 'id="todo-title"'), strpos($html, 'id="recent-title"') - strpos($html, 'id="todo-title"'));
        $this->assertStringNotContainsString('Future Approved', $todo);
    }

    public function test_every_revision_gets_its_own_button_and_the_rest_link_to_the_list(): void
    {
        foreach (range(1, 7) as $i) {
            Proposal::factory()->create(['user_id' => $this->student->user_id, 'title' => "Revise {$i}", 'status' => ProposalStatus::RevisionRequested]);
        }

        $html = $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSee('2 more proposals need revision')
            ->assertSee(e(route('proposals.index', ['q' => 'revision requested'])), false)
            ->getContent();
        $this->assertSame(5, substr_count($html, '>Revise proposal<'));
    }

    public function test_recent_submissions_show_the_students_own_records_with_their_status(): void
    {
        $other = User::factory()->create();
        $p = Proposal::factory()->create(['user_id' => $this->student->user_id, 'title' => 'Majlis Sukan', 'status' => ProposalStatus::UnderReview, 'submitted_at' => now()->subDays(3), 'last_submitted_at' => now()->subDays(3)]);
        $l = LetterheadRequest::factory()->create(['user_id' => $this->student->user_id, 'purpose' => 'Surat jemputan penceramah', 'created_at' => now()->subDays(2)]);
        $a = EAduan::factory()->create(['user_id' => $this->student->user_id, 'title' => 'Lampu rosak', 'created_at' => now()->subDay()]);
        Proposal::factory()->create(['user_id' => $other->user_id, 'title' => 'Not My Proposal']);

        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSeeInOrder(['id="recent-title"',
                'E-Aduan report', 'href="'.route('aduan.show', $a).'"', 'Lampu rosak', 'Open',
                'Letterhead request', 'href="'.route('letterheads.show', $l).'"', 'Surat jemputan penceramah', 'Pending',
                'Event proposal', 'href="'.route('proposals.show', $p).'"', 'Majlis Sukan', 'Under review',
                'id="events-title"'], false)
            ->assertDontSee('Not My Proposal');
    }

    public function test_upcoming_events_show_the_next_three_with_venues(): void
    {
        foreach (range(1, 4) as $i) {
            VolunteerProgram::factory()->create(['title' => "Program {$i}", 'venue' => "Dewan {$i}", 'event_date' => $this->date($i), 'deadline' => $this->date(0)]);
        }

        $html = $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSeeInOrder(['id="events-title"', 'Program 1', 'Dewan 1', 'Program 2', 'Dewan 2', 'Program 3', 'Dewan 3', 'id="notices-title"'], false)
            ->getContent();
        $events = substr($html, strpos($html, 'id="events-title"'), strpos($html, 'id="notices-title"') - strpos($html, 'id="events-title"'));
        $this->assertStringNotContainsString('Program 4', $events);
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

    public function test_admin_dashboard_leads_with_the_review_queue_and_this_weeks_events(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['Review queue', 'No items awaiting review.', 'Workload'])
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
            ->assertDontSee('No items awaiting review.')
            // Each queue in its own list's order, with title, type, date received, status and a specific action.
            ->assertSeeInOrder(['id="queue-title"',
                '2 proposals awaiting a decision', 'Event proposal', 'Oldest Waiting', 'Received', 'Pending', 'Review proposal', 'Newer Waiting',
                '2 requests waiting to be processed', 'href="'.route('admin.letterheads.show', $urgent).'"', 'Due soon', 'Process request',
                '2 reports open or in progress', 'Broken stairs', 'High priority', 'Review report', 'Low thing',
                'Workload'], false)
            ->assertSee(route('admin.proposals.show', $old), false)
            ->assertSee(route('admin.aduan.show', $high), false)
            ->assertSee('Program In Three Days')->assertDontSee('Program In Ten Days');
    }

    /** Decision 36: every queue count opens its list with the same filter, and the list holds the same records. */
    public function test_admin_queue_counts_open_the_same_records_in_their_lists(): void
    {
        $admin = User::factory()->admin()->create();
        Proposal::factory()->count(4)->create();
        Proposal::factory()->create(['title' => 'Already Approved', 'status' => ProposalStatus::Approved]);
        LetterheadRequest::factory()->count(2)->create();
        EAduan::factory()->create(['title' => 'Closed Case', 'status' => 'resolved']);
        EAduan::factory()->create(['title' => 'Live Case']);

        $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('4 proposals awaiting a decision · see all')->assertDontSee('Already Approved')
            ->assertSee('2 requests waiting to be processed')
            ->assertSee('1 report open or in progress')->assertDontSee('Closed Case')
            ->getContent();

        foreach ([
            [route('admin.proposals.index', ['status' => 'open']), '/admin/proposals/', 4],
            [route('admin.letterheads.index', ['tab' => 'pending']), '/admin/letterheads/', 2],
            [route('admin.aduan.index', ['tab' => 'active']), '/admin/aduan/', 1],
        ] as [$url, $path, $count]) {
            $this->assertStringContainsString('href="'.e($url).'"', $html);
            $this->assertSame($count, $this->recordsLinked($this->get($url)->assertOk()->getContent(), $path), $url);
        }
        $this->get(route('admin.proposals.index', ['status' => 'open']))->assertDontSee('Already Approved');
        $this->get(route('admin.aduan.index', ['tab' => 'active']))->assertSee('Live Case')->assertDontSee('Closed Case');
    }

    /** Decision 36: the letterhead queue puts the soonest date needed first and undated requests last, on both pages. */
    public function test_letterhead_queue_puts_undated_requests_last(): void
    {
        $admin = User::factory()->admin()->create();
        // The list shows the student's name, so each request belongs to a differently named student.
        foreach ([['Undated', null, 5], ['Nextweek', 7, 0], ['Tomorrow', 1, 0]] as [$name, $in, $ago]) {
            LetterheadRequest::factory()->create([
                'user_id' => User::factory()->create(['first_name' => 'Pelajar', 'last_name' => $name])->user_id,
                'date_needed' => $in === null ? null : $this->date($in), 'created_at' => now()->subDays($ago),
            ]);
        }

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSeeInOrder(['Pelajar Tomorrow', 'Pelajar Nextweek', 'Pelajar Undated']);
        $this->get(route('admin.letterheads.index'))->assertSeeInOrder(['Pelajar Tomorrow', 'Pelajar Nextweek', 'Pelajar Undated']);
    }

    public function test_dashboards_stay_with_their_role(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();

        $this->actingAs($this->student)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->student)->get(route('owner.dashboard'))->assertForbidden();
        $this->actingAs($admin)->get(route('owner.dashboard'))->assertForbidden();
        $this->actingAs($admin)->get(route('student.home'))->assertForbidden();
        $this->actingAs($owner)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($owner)->get(route('student.home'))->assertForbidden();
    }

    /** Decision 36: the System Owner's metrics count accounts only, and each opens the list with the same filter. */
    public function test_owner_metrics_open_matching_account_lists(): void
    {
        $owner = User::factory()->owner()->create();
        User::factory()->count(2)->create(['status' => User::STATUS_SUSPENDED, 'last_name' => 'Digantung']);
        User::factory()->admin()->create(['last_name' => 'Pentadbir']);
        $older = User::factory()->create(['status' => User::STATUS_PENDING, 'first_name' => 'Older', 'last_name' => 'Applicant', 'created_at' => now()->subDays(3)]);
        User::factory()->create(['status' => User::STATUS_PENDING, 'first_name' => 'Newer', 'last_name' => 'Applicant', 'created_at' => now()->subDay()]);

        $html = $this->actingAs($owner)->get(route('owner.dashboard'))->assertOk()
            ->assertSeeInOrder(['Account overview', 'Pending registrations', 'Active students', 'Active MPP administrators', 'Suspended accounts'])
            ->assertSeeInOrder(['Registrations waiting longest', 'Older Applicant', 'Review registration', 'Newer Applicant', 'Recent account activity'])
            ->assertSee(route('owner.verifications.show', $older), false)
            ->getContent();

        $this->assertMatchesRegularExpression('#Suspended accounts</h2>\s*<div class="stat-value">2</div>#', $html);
        $suspended = route('owner.users.index', ['status' => 'suspended']);
        $this->assertStringContainsString('href="'.e($suspended).'"', $html);
        $this->assertStringContainsString('href="'.e(route('owner.users.index', ['role' => 'admin', 'status' => 'active'])).'"', $html);
        $this->assertStringContainsString('href="'.e(route('owner.users.index', ['role' => 'student', 'status' => 'active'])).'"', $html);

        $list = $this->get($suspended)->assertOk()->assertDontSee('Pentadbir')->getContent();
        $this->assertSame(2, $this->recordsLinked($list, '/owner/users/'));
    }

    /** How many different records of one kind a list page links to (e.g. "/admin/proposals/12"). */
    private function recordsLinked(string $html, string $path): int
    {
        preg_match_all('#'.preg_quote($path, '#').'(\d+)"#', $html, $m);

        return count(array_unique($m[1]));
    }

    public function test_owner_sees_a_clear_empty_state_when_no_one_is_waiting(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get(route('owner.dashboard'))->assertOk()
            ->assertSee('No registrations awaiting your decision.')
            ->assertDontSee('Review registration');
    }
}
