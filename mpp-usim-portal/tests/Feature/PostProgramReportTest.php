<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\ProposalReport;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\OpensProposalPhase;
use Tests\TestCase;

/** Decision 34: post-program report on an approved proposal after its event date. */
class PostProgramReportTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
        $this->student = User::factory()->create();
    }

    private function proposal(ProposalStatus $status = ProposalStatus::Approved, string $eventDate = '-3 days', ?User $owner = null): Proposal
    {
        return Proposal::factory()->create([
            'user_id' => ($owner ?? $this->student)->user_id,
            'title' => 'Karnival Sukan Siswa',
            'status' => $status,
            'event_date' => now()->setTimezone(config('app.display_timezone'))->modify($eventDate)->toDateString(),
        ]);
    }

    private function form(array $o = []): array
    {
        return $o + ['summary' => 'Three days of games at the stadium.', 'outcomes' => '200 students took part; ran on budget.', 'participants' => '200'];
    }

    public function test_organiser_submits_the_report_after_the_event_and_it_is_shown(): void
    {
        $proposal = $this->proposal();

        $this->actingAs($this->student)->get(route('proposals.show', $proposal))
            ->assertOk()->assertSee('Submit post-program report')->assertSee('Due');

        $this->post(route('proposals.report.store', $proposal), $this->form())
            ->assertRedirect(route('proposals.show', $proposal))->assertSessionHas('success');

        $report = ProposalReport::sole();
        $this->assertSame($proposal->proposal_id, $report->proposal_id);
        $this->assertSame($this->student->user_id, $report->submitted_by);
        $this->assertSame(200, $report->participants);
        $this->assertNotNull($report->submitted_at);
        $this->assertTrue(AuditLog::where('action_performed', 'proposal_report_submitted')->where('target_id', $proposal->proposal_id)->exists());

        $this->get(route('proposals.show', $proposal))->assertOk()
            ->assertSee('Post-program report')->assertSee('Submitted')
            ->assertSee('Three days of games at the stadium.')->assertSee('Participants:')
            ->assertDontSee('Submit post-program report');

        // MPP administrators read it on their proposal page, without a form.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.proposals.show', $proposal))->assertOk()
            ->assertSee('200 students took part; ran on budget.')->assertDontSee('Submit post-program report');
    }

    public function test_report_is_refused_before_the_event_has_finished(): void
    {
        foreach (['+5 days', 'today'] as $when) {
            $proposal = $this->proposal(eventDate: $when);

            $this->actingAs($this->student)->get(route('proposals.show', $proposal))
                ->assertOk()->assertSee('not yet due')->assertDontSee('Submit post-program report');
            $this->post(route('proposals.report.store', $proposal), $this->form())->assertForbidden();
        }

        $this->assertSame(0, ProposalReport::count());
    }

    public function test_report_is_refused_for_a_proposal_that_was_not_approved(): void
    {
        foreach ([ProposalStatus::Pending, ProposalStatus::UnderReview, ProposalStatus::RevisionRequested, ProposalStatus::Rejected] as $status) {
            $proposal = $this->proposal($status);
            $this->actingAs($this->student)->get(route('proposals.show', $proposal))->assertOk()->assertDontSee('Submit post-program report');
            $this->post(route('proposals.report.store', $proposal), $this->form())->assertForbidden();
        }

        $this->assertSame(0, ProposalReport::count());
    }

    public function test_other_students_administrators_and_the_owner_role_cannot_submit(): void
    {
        $proposal = $this->proposal();

        $this->actingAs(User::factory()->create())->post(route('proposals.report.store', $proposal), $this->form())->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post(route('proposals.report.store', $proposal), $this->form())->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->post(route('proposals.report.store', $proposal), $this->form())->assertForbidden();

        $this->assertSame(0, ProposalReport::count());
    }

    public function test_a_double_submit_or_retry_saves_one_report(): void
    {
        $proposal = $this->proposal();
        $this->actingAs($this->student);

        $this->post(route('proposals.report.store', $proposal), $this->form())->assertSessionHas('success');
        $this->post(route('proposals.report.store', $proposal), $this->form(['summary' => 'Second try']))
            ->assertRedirect(route('proposals.show', $proposal))->assertSessionHas('warning');

        $this->assertSame(1, ProposalReport::count());
        $this->assertSame('Three days of games at the stadium.', ProposalReport::sole()->summary);

        // The service refuses it too, and the database refuses a second row even if both were bypassed.
        try {
            app(ProposalService::class)->submitReport($this->student, $proposal->proposal_id, $this->form());
            $this->fail('A second report was accepted.');
        } catch (InvalidTransitionException) {
        }

        $this->expectException(UniqueConstraintViolationException::class);
        (new ProposalReport)->forceFill([
            'proposal_id' => $proposal->proposal_id, 'submitted_by' => $this->student->user_id,
            'summary' => 'x', 'outcomes' => 'y', 'submitted_at' => now(),
        ])->save();
    }

    public function test_service_checks_eligibility_even_when_called_directly(): void
    {
        $early = $this->proposal(eventDate: '+2 days');
        $this->expectException(InvalidTransitionException::class);
        app(ProposalService::class)->submitReport($this->student, $early->proposal_id, $this->form());
    }

    public function test_summary_and_outcomes_are_required(): void
    {
        $proposal = $this->proposal();

        $this->actingAs($this->student)->from(route('proposals.show', $proposal))
            ->post(route('proposals.report.store', $proposal), ['summary' => '  ', 'outcomes' => '', 'participants' => '-1'])
            ->assertRedirect(route('proposals.show', $proposal))
            ->assertSessionHasErrors(['summary', 'outcomes', 'participants']);

        $this->assertSame(0, ProposalReport::count());
    }

    public function test_existing_proposals_keep_working_without_a_report(): void
    {
        $proposal = $this->proposal(ProposalStatus::Pending, '+10 days');
        $this->assertNull($proposal->fresh()->report);
        $this->actingAs($this->student)->get(route('proposals.show', $proposal))->assertOk()->assertDontSee('Post-program report');
    }
}
