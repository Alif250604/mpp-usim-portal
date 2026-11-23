<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** UI and responsiveness pass, phase 1 (shared parts and Student pages), 24 Nov 2026. */
class UiPassStudentTest extends TestCase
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

    private function program(string $title, int $days = 20): VolunteerProgram
    {
        $this->actingAs($this->admin)->post(route('admin.volunteer.store'), [
            'title' => $title, 'description' => 'Duties.', 'venue' => 'Dewan Utama',
            'event_date' => now()->addDays($days)->toDateString(),
            'deadline' => now()->addDays($days - 5)->toDateString(), 'slots' => 5,
        ])->assertRedirect();

        return VolunteerProgram::latest('program_id')->firstOrFail();
    }

    public function test_header_theme_toggle_saves_in_the_background_and_settings_still_redirects(): void
    {
        $this->actingAs($this->student)->get(route('student.home'))->assertOk()
            ->assertSee('data-theme-toggle', false)->assertSee('aria-pressed="false"', false)
            ->assertSee('name="csrf-token"', false);

        $this->putJson(route('account.appearance.update'), ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);
        $this->assertSame('dark', $this->student->fresh()->theme_preference);
        $this->get(route('student.home'))->assertSee('aria-pressed="true"', false);

        $this->putJson(route('account.appearance.update'), ['theme' => 'purple'])->assertStatus(422);
        $this->put(route('account.appearance.update'), ['theme' => 'light'])->assertRedirect(route('account.settings'));
    }

    public function test_signed_out_pages_have_no_theme_toggle(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('data-theme-toggle', false);
    }

    public function test_routine_success_is_a_toast_and_warnings_stay_inline(): void
    {
        $this->actingAs($this->student)->withSession(['success' => 'Your profile was updated.'])
            ->get(route('account.settings'))->assertOk()
            ->assertSee('data-toast', false)->assertSee('Your profile was updated.')
            ->assertDontSee('alert alert-success" role="status">', false);

        $this->withSession(['warning' => 'Check this.'])->get(route('account.settings'))
            ->assertSee('alert alert-warning', false)->assertSee('Check this.');
    }

    public function test_every_menu_item_has_an_icon(): void
    {
        foreach (['student.home' => $this->student, 'admin.dashboard' => $this->admin, 'owner.dashboard' => User::factory()->owner()->create()] as $page => $user) {
            $html = $this->actingAs($user)->get(route($page))->assertOk()->getContent();
            preg_match_all('/<a class="nav-link d-flex[^"]*"[^>]*>(.*?)<\/a>/s', $html, $m);
            $this->assertNotEmpty($m[1], $user->role);
            foreach ($m[1] as $inner) {
                $this->assertStringContainsString('<svg', $inner, $user->role);
            }
        }
    }

    public function test_confirmations_name_the_actions(): void
    {
        $program = $this->program('Usher Team');
        $this->actingAs($this->student)->post(route('volunteer.register', $program))->assertRedirect();

        $this->get(route('volunteer.show', $program))
            ->assertSee('data-confirm-ok="Cancel my registration"', false)
            ->assertSee('data-confirm-cancel="Keep my place"', false);
    }

    public function test_volunteer_views_and_registered_duty_first(): void
    {
        $joined = $this->program('Usher Team', 20);
        $other = $this->program('Logistics Crew', 25);
        $this->actingAs($this->student)->post(route('volunteer.register', $joined))->assertRedirect();

        $this->get(route('volunteer.index'))->assertOk()->assertSee('Open for registration')
            ->assertSee('Usher Team')->assertSee('Logistics Crew')->assertSee("You're registered");
        $this->get(route('volunteer.index', ['view' => 'mine']))->assertOk()
            ->assertSee('Usher Team')->assertDontSee('Logistics Crew');
        $this->get(route('volunteer.index', ['view' => 'nonsense']))->assertOk()->assertSee('Logistics Crew');

        $joined->forceFill(['registered_message' => 'Report to the main hall at 7:30 AM.'])->save();
        $this->get(route('volunteer.show', $joined))->assertOk()
            ->assertSeeInOrder(["You're registered", 'Your duty', 'Dewan Utama', 'Report to the main hall at 7:30 AM.'])
            ->assertSee('places already confirmed stay valid');
        $this->get(route('volunteer.show', $other))->assertDontSee('Your duty');
    }

    public function test_home_volunteer_tile_goes_to_the_one_duty_or_my_registrations(): void
    {
        $first = $this->program('Usher Team', 20);
        $this->actingAs($this->student)->get(route('student.home'))
            ->assertSee('Browse open programs')->assertSee('Open E-Aduan reports')->assertSee('View all my reports');

        $this->post(route('volunteer.register', $first));
        $this->get(route('student.home'))->assertSee('Next: Usher Team')
            ->assertSee(route('volunteer.show', $first), false)->assertSee('Open my duty');

        $second = $this->program('Logistics Crew', 10);
        $this->actingAs($this->student)->post(route('volunteer.register', $second));
        $this->get(route('student.home'))->assertSee('Next: Logistics Crew')
            ->assertSee(e(route('volunteer.index', ['view' => 'mine'])), false)->assertSee('View my registrations');
    }

    public function test_letterhead_empty_state_has_a_single_request_action(): void
    {
        $html = $this->actingAs($this->student)->get(route('letterheads.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'href="'.route('letterheads.create').'"'));
    }
}
