<?php

namespace Tests\Feature;

use App\Models\EAduan;
use App\Models\Proposal;
use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** UI and responsiveness pass, phase 2 (MPP Administrator pages), 24 Nov 2026. */
class UiPassAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_dashboard_counts_open_filtered_queues(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(e(route('admin.proposals.index', ['status' => 'open'])), false)
            ->assertSee(e(route('admin.letterheads.index', ['tab' => 'pending'])), false)
            ->assertSee(e(route('admin.aduan.index', ['tab' => 'active'])), false)
            ->assertSee(e(route('admin.volunteer.index', ['tab' => 'open'])), false)
            ->assertSee(e(route('admin.announcements.index', ['tab' => 'published'])), false);
    }

    public function test_detail_page_returns_to_the_queue_with_its_filter_and_page(): void
    {
        $proposal = Proposal::factory()->create();

        // Never visited the queue: the plain queue.
        $this->actingAs($this->admin)->get(route('admin.proposals.show', $proposal))->assertOk()
            ->assertSee('href="'.route('admin.proposals.index').'"', false)->assertSee('Back to proposals');

        $this->get(route('admin.proposals.index', ['status' => 'all', 'page' => 2]))->assertOk();
        $this->get(route('admin.proposals.show', $proposal))
            ->assertSee(e(route('admin.proposals.index', ['status' => 'all', 'page' => 2])), false);

        $report = EAduan::factory()->create();
        $this->get(route('admin.aduan.index', ['tab' => 'resolved']))->assertOk();
        $this->get(route('admin.aduan.show', $report))->assertSee(e(route('admin.aduan.index', ['tab' => 'resolved'])), false)
            ->assertSee('Next step:')->assertSee('href="#status-panel"', false)->assertSee('id="status-panel"', false);
    }

    public function test_a_saved_address_from_elsewhere_is_never_used(): void
    {
        $proposal = Proposal::factory()->create();

        $this->actingAs($this->admin)->withSession(['queue_return.admin.proposals.index' => '//evil.example/admin/proposals'])
            ->get(route('admin.proposals.show', $proposal))->assertOk()
            ->assertDontSee('evil.example')->assertSee('href="'.route('admin.proposals.index').'"', false);

        $this->withSession(['queue_return.admin.proposals.index' => '/admin/proposals-other?x=1'])
            ->get(route('admin.proposals.show', $proposal))->assertDontSee('proposals-other');
    }

    public function test_reviewable_proposal_points_to_the_decision_panel(): void
    {
        $proposal = Proposal::factory()->create();
        $this->actingAs($this->admin)->get(route('admin.proposals.show', $proposal))
            ->assertSee('Record a decision')->assertSee('href="#decision-panel"', false)->assertSee('id="decision-panel"', false);
    }

    public function test_email_form_reveals_the_date_only_for_schedule_and_confirms_clearly(): void
    {
        User::factory()->create();
        $p = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id]);

        $this->actingAs($this->admin)->get(route('admin.email.create', ['type' => 'volunteer_program', 'id' => $p->program_id]))->assertOk()
            ->assertSee('data-reveal-when="when" data-reveal-value="later"', false)
            ->assertSee('data-loading-later="Scheduling email…"', false);

        $at = now()->setTimezone(config('app.display_timezone'))->addDays(2)->setTime(9, 30);
        $this->post(route('admin.email.store'), [
            'type' => 'volunteer_program', 'id' => $p->program_id, 'when' => 'later', 'send_at' => $at->format('Y-m-d\TH:i'),
        ])->assertSessionHas('success', 'Email scheduled for '.$at->format('j M Y, g:i A').'.');

        $p2 = VolunteerProgram::factory()->create(['created_by' => $this->admin->user_id]);
        $this->post(route('admin.email.store'), ['type' => 'volunteer_program', 'id' => $p2->program_id, 'when' => 'now'])
            ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Sending started.'));
    }
}
