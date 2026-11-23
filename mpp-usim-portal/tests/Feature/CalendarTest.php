<?php

namespace Tests\Feature;

use App\Enums\ProgramStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Models\VolunteerProgram;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 20 Nov 2026: calendar of announcements (by their event date) and volunteer programs, for every role. */
class CalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 10:00', 'Asia/Kuala_Lumpur'));
    }

    private function announcement(string $title, ?string $eventDate, array $o = []): Announcement
    {
        return Announcement::factory()->published()->create(['title' => $title, 'event_date' => $eventDate] + $o);
    }

    private function program(string $title, string $eventDate, ProgramStatus $status = ProgramStatus::Open): VolunteerProgram
    {
        return VolunteerProgram::factory()->create(['title' => $title, 'event_date' => $eventDate, 'deadline' => $eventDate, 'status' => $status]);
    }

    public function test_students_see_announcement_events_and_their_programs_in_two_colours(): void
    {
        $student = User::factory()->create();
        $talk = $this->announcement('Ceramah Perdana', '2026-12-18');
        $this->announcement('No date notice', null);
        Announcement::factory()->create(['title' => 'Draft event', 'event_date' => '2026-12-19']);
        $this->announcement('Expired event', '2026-12-20', ['published_at' => now()->subDays(2), 'expires_at' => now()->subHour()]);
        $gotong = $this->program('Gotong-Royong Kolej', '2026-12-12');
        $this->program('Finished program', '2026-12-05', ProgramStatus::Completed);
        $this->program('January program', '2027-01-15');

        $this->actingAs($student)->get(route('calendar.index'))->assertOk()
            ->assertSee('December 2026')
            ->assertSee('Ceramah Perdana')->assertSee(route('announcements.show', $talk), false)
            ->assertSee('Gotong-Royong Kolej')->assertSee(route('volunteer.show', $gotong), false)
            ->assertSee('cal-tag is-announcement', false)->assertSee('cal-tag is-volunteer', false)
            ->assertDontSee('No date notice')->assertDontSee('Draft event')->assertDontSee('Expired event')
            ->assertDontSee('Finished program')->assertDontSee('January program')
            ->assertSee('aria-current="date"', false);
    }

    public function test_filter_buttons_show_one_kind_and_the_months_move(): void
    {
        $this->actingAs(User::factory()->create());
        $this->announcement('Ceramah Perdana', '2026-12-18');
        $this->program('Gotong-Royong Kolej', '2026-12-12');
        $this->program('January program', '2027-01-15');

        $this->get(route('calendar.index', ['type' => 'announcement']))
            ->assertSee('Ceramah Perdana')->assertDontSee('Gotong-Royong Kolej')->assertSee('aria-current="page"', false);
        $this->get(route('calendar.index', ['type' => 'volunteer']))
            ->assertSee('Gotong-Royong Kolej')->assertDontSee('Ceramah Perdana');
        $this->get(route('calendar.index', ['month' => '2027-01']))
            ->assertSee('January 2027')->assertSee('January program')->assertDontSee('Gotong-Royong Kolej')
            ->assertSee('month=2027-02', false)->assertSee('month=2026-12', false);

        $this->get(route('calendar.index', ['month' => '2027-13']))->assertSessionHasErrors('month');
        $this->get(route('calendar.index', ['type' => 'party']))->assertSessionHasErrors('type');
    }

    public function test_administrators_and_the_owner_see_the_calendar_with_the_right_links(): void
    {
        $finished = $this->program('Finished program', '2026-12-05', ProgramStatus::Completed);
        $this->announcement('Ceramah Perdana', '2026-12-18');

        $this->actingAs(User::factory()->admin()->create())->get(route('calendar.index'))->assertOk()
            ->assertSee('Finished program')->assertSee(route('admin.volunteer.show', $finished), false)
            ->assertSee('<span>Calendar</span></a>', false);

        $this->actingAs(User::factory()->owner()->create())->get(route('calendar.index'))->assertOk()
            ->assertSee('Finished program')->assertDontSee(route('admin.volunteer.show', $finished), false)
            ->assertSee('Ceramah Perdana')->assertSee('<span>Calendar</span></a>', false);
    }

    public function test_the_mpp_sets_an_event_date_on_an_announcement(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.announcements.create'))->assertSee('Event date');

        $this->post(route('admin.announcements.store'), [
            'title' => 'Ceramah Perdana', 'content' => 'Join us.', 'event_date' => '2026-12-18', 'action' => 'publish',
        ])->assertSessionHasNoErrors();
        $announcement = Announcement::sole();
        $this->assertSame('2026-12-18', $announcement->event_date->toDateString());
        $this->get(route('announcements.show', $announcement))->assertSee('Event date: Friday, 18 Dec 2026');

        $this->post(route('admin.announcements.store'), ['title' => 'T', 'content' => 'C', 'event_date' => '18/12/2026', 'action' => 'publish'])
            ->assertSessionHasErrors('event_date');
    }
}
