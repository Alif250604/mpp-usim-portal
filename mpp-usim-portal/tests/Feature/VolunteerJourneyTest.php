<?php

namespace Tests\Feature;

use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Journey 5 through the real screens: VOL-01..06, TC-12 and the storyboard error paths. */
class VolunteerJourneyTest extends TestCase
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

    private function createAsAdmin(array $o = []): VolunteerProgram
    {
        $this->actingAs($this->admin)->post(route('admin.volunteer.store'), $o + [
            'title' => 'Hari Terbuka USIM — Usher Team', 'description' => "Guide visitors.\nShift 8 AM – 1 PM.",
            'venue' => 'Dataran Sample', 'event_date' => now()->addDays(20)->toDateString(),
            'deadline' => now()->addDays(10)->toDateString(), 'slots' => 2,
        ])->assertRedirect();

        return VolunteerProgram::latest('program_id')->firstOrFail();
    }

    /** VOL-01 */
    public function test_vol01_admin_creates_an_open_program(): void
    {
        $this->actingAs($this->admin)->get(route('admin.volunteer.create'))->assertOk()->assertSee('Volunteer slots');
        $program = $this->createAsAdmin();

        $this->assertSame(ProgramStatus::Open, $program->status);
        $this->assertSame($this->admin->user_id, $program->created_by);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'volunteer_program_created', 'target_id' => $program->program_id]);
        $this->get(route('admin.volunteer.index'))->assertSee('Hari Terbuka USIM')->assertSee('0 / 2');
    }

    public function test_program_validation_rejects_bad_dates_and_slots(): void
    {
        $this->actingAs($this->admin)->post(route('admin.volunteer.store'), [
            'title' => '', 'description' => '', 'venue' => 'V',
            'event_date' => now()->addDays(5)->toDateString(), 'deadline' => now()->addDays(6)->toDateString(), 'slots' => 0,
        ])->assertSessionHasErrors(['title', 'description', 'slots', 'deadline' => 'The registration deadline must be on or before the event date.']);

        $this->assertDatabaseCount('volunteer_programs', 0);
    }

    /** VOL-02/03/04 and TC-12 (first registration succeeds, the second is refused, a full program cannot be joined). */
    public function test_tc12_register_once_then_refused_and_full_program_blocks_new_students(): void
    {
        $program = $this->createAsAdmin(['slots' => 1]);

        $this->actingAs($this->student)->get(route('volunteer.index'))->assertOk()->assertSee('Hari Terbuka USIM')->assertSee('1 of 1');
        $this->get(route('volunteer.show', $program))->assertSee('Guide visitors.')->assertSee('Register as a volunteer');

        $this->post(route('volunteer.register', $program))->assertSessionHas('success');
        $this->assertSame(1, VolunteerRegistration::count());
        $this->assertSame(1, UserNotification::where('user_id', $this->student->user_id)->where('type', 'volunteer_registered')->count());

        // VOL-04: shows Registered, not another Register button.
        $this->get(route('volunteer.show', $program))->assertSee('Your place is confirmed.')->assertDontSee('Register as a volunteer');
        $this->get(route('volunteer.index'))->assertSee("You're registered");

        // Second attempt by the same student.
        $this->post(route('volunteer.register', $program))->assertSessionHas('warning', 'You are already registered for this program.');
        $this->assertSame(1, VolunteerRegistration::count());

        // VOL-06: another student sees Full and cannot register.
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('volunteer.show', $program))->assertSee('This program is full.')->assertDontSee('Register as a volunteer');
        $this->post(route('volunteer.register', $program))->assertSessionHas('warning', fn ($m) => str_contains($m, 'is full'));
        $this->assertSame(1, VolunteerRegistration::count());
    }

    public function test_deadline_passed_and_closed_programs_explain_why_and_refuse(): void
    {
        $program = $this->createAsAdmin(['deadline' => now()->addDay()->toDateString()]);

        $this->travel(3)->days();
        $this->actingAs($this->student)->get(route('volunteer.show', $program))->assertSee('Registration has closed.');
        $this->post(route('volunteer.register', $program))->assertSessionHas('warning', fn ($m) => str_contains($m, 'closed'));

        $this->travelBack();
        $this->actingAs($this->admin)->post(route('admin.volunteer.status', $program), ['expected_status' => 'open', 'status' => 'closed'])
            ->assertSessionHas('success');
        $this->actingAs($this->student)->get(route('volunteer.show', $program))->assertSee('Registration is closed');
        $this->post(route('volunteer.register', $program))->assertSessionHas('warning');

        $this->assertSame(0, VolunteerRegistration::count());
    }

    /** VOL-05 */
    public function test_vol05_admin_sees_registrations_and_capacity(): void
    {
        $program = $this->createAsAdmin(['slots' => 3]);
        $this->actingAs($this->student)->post(route('volunteer.register', $program));

        $this->actingAs($this->admin)->get(route('admin.volunteer.show', $program))
            ->assertOk()->assertSee($this->student->fullName())->assertSee($this->student->matric_no)->assertSee('1 of 3 places taken');
    }

    public function test_slots_cannot_drop_below_registrations_and_completion_rules(): void
    {
        $program = $this->createAsAdmin(['slots' => 3]);
        foreach (User::factory()->count(2)->create() as $s) {
            $this->actingAs($s)->post(route('volunteer.register', $program));
        }

        $this->actingAs($this->admin)->post(route('admin.volunteer.slots', $program), ['slots' => 1])
            ->assertSessionHasErrors('slots');
        $this->post(route('admin.volunteer.slots', $program), ['slots' => 2])->assertSessionHas('success');
        $this->assertSame(2, $program->fresh()->slots);

        // An open program can be completed only once its event date has come.
        $this->post(route('admin.volunteer.status', $program), ['expected_status' => 'open', 'status' => 'completed'])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'event date'));
        $this->travelTo(Carbon::parse($program->event_date->toDateString().' 01:00:00', 'Asia/Kuala_Lumpur'));
        $this->post(route('admin.volunteer.status', $program), ['expected_status' => 'open', 'status' => 'completed'])->assertSessionHas('success');
        $this->assertSame(ProgramStatus::Completed, $program->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'volunteer_program_completed', 'target_id' => $program->program_id]);
    }

    public function test_stale_status_change_is_refused(): void
    {
        $program = $this->createAsAdmin();
        $this->actingAs($this->admin)->post(route('admin.volunteer.status', $program), ['expected_status' => 'open', 'status' => 'closed']);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.volunteer.status', $program), ['expected_status' => 'open', 'status' => 'closed'])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'changed by someone else'));
    }

    public function test_completed_programs_are_hidden_from_students_who_did_not_take_part(): void
    {
        $program = $this->createAsAdmin();
        $this->actingAs($this->student)->post(route('volunteer.register', $program));
        $program->forceFill(['status' => ProgramStatus::Completed])->save();

        $this->get(route('volunteer.index', ['view' => 'all']))->assertSee('Hari Terbuka USIM');
        $this->get(route('volunteer.show', $program))->assertOk()->assertSee('Your place is confirmed.');

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('volunteer.index', ['view' => 'all']))->assertDontSee('Hari Terbuka USIM')->assertSee('No volunteer programs right now');
        $this->get(route('volunteer.show', $program))->assertNotFound();
    }

    public function test_role_boundaries(): void
    {
        $program = $this->createAsAdmin();
        $owner = User::factory()->owner()->create();

        $this->actingAs($this->student)->get(route('admin.volunteer.index'))->assertForbidden();
        $this->post(route('admin.volunteer.store'), ['title' => 'x'])->assertForbidden();
        $this->get(route('admin.volunteer.show', $program))->assertForbidden();

        $this->actingAs($this->admin)->post(route('volunteer.register', $program))->assertForbidden();
        $this->actingAs($owner)->get(route('volunteer.index'))->assertForbidden();
        $this->get(route('admin.volunteer.index'))->assertForbidden();

        $this->assertSame(0, VolunteerRegistration::count());
    }

    public function test_cancelled_row_reactivation_and_escaped_text(): void
    {
        $program = $this->createAsAdmin(['description' => '<script>alert(1)</script> duties']);
        $this->actingAs($this->student)->post(route('volunteer.register', $program));
        VolunteerRegistration::firstOrFail()->forceFill(['status' => RegistrationStatus::Cancelled])->save();

        $this->get(route('volunteer.show', $program))->assertSee('Register as a volunteer')
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->post(route('volunteer.register', $program))->assertSessionHas('success');
        $this->assertSame(1, VolunteerRegistration::count(), 'the same row is reused');
    }
}
