<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\AuditLog;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 20 Nov 2026: proposal phases, the phase report, and the letterhead full report. */
class ProposalPhasesAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private function csvLines(string $csv): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        return array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)))));
    }

    public function test_phases_start_at_three_and_the_mpp_can_add_more(): void
    {
        $admin = User::factory()->admin()->create();
        $this->assertSame(['Phase 1', 'Phase 2', 'Phase 3'], ProposalPhase::orderBy('phase_id')->pluck('name')->all());

        $this->actingAs($admin)->post(route('admin.phases.store'), ['name' => 'Phase 4', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31'])->assertSessionHas('success');
        $this->post(route('admin.phases.store'), ['name' => 'Phase 4', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-28'])->assertSessionHasErrors('name');
        $this->post(route('admin.phases.store'), ['name' => 'Ramadan programmes', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31'])->assertSessionHas('success');
        $this->assertSame(5, ProposalPhase::count());
        $this->assertSame(2, AuditLog::where('action_performed', 'proposal_phase_created')->count());

        $student = User::factory()->create();
        $this->actingAs($student)->post(route('admin.phases.store'), ['name' => 'Phase 9', 'starts_on' => '2027-04-01', 'ends_on' => '2027-04-30'])->assertForbidden();
    }

    public function test_the_mpp_places_proposals_in_phases_and_filters_by_phase(): void
    {
        $admin = User::factory()->admin()->create();
        $phase1 = ProposalPhase::where('name', 'Phase 1')->first();
        $inPhase = Proposal::factory()->create(['title' => 'Karnival Sukan']);
        $outside = Proposal::factory()->create(['title' => 'Malam Kebudayaan']);

        $this->actingAs($admin)->post(route('admin.proposals.phase', $inPhase), ['phase_id' => $phase1->phase_id])
            ->assertRedirect(route('admin.proposals.show', $inPhase))->assertSessionHas('success', 'Phase saved.');
        $this->assertSame($phase1->phase_id, $inPhase->fresh()->phase_id);
        $this->assertSame(ProposalStatus::Pending, $inPhase->fresh()->status, 'placing in a phase is not a review decision');
        $log = AuditLog::where('action_performed', 'proposal_phase_changed')->sole();
        $this->assertSame(['from_phase' => 'none', 'to_phase' => 'Phase 1'], array_intersect_key($log->details, array_flip(['from_phase', 'to_phase'])));

        $this->get(route('admin.proposals.index', ['status' => 'all', 'phase' => $phase1->phase_id]))->assertOk()
            ->assertSee('Karnival Sukan')->assertDontSee('Malam Kebudayaan')->assertSee('Phase report');
        $this->get(route('admin.proposals.index', ['status' => 'all', 'phase' => 'none']))
            ->assertSee('Malam Kebudayaan')->assertDontSee('Karnival Sukan');
        $this->get(route('admin.proposals.index', ['phase' => '999']))->assertSessionHasErrors('phase');

        // Taking it out of the phase again, and an unknown phase is refused.
        $this->post(route('admin.proposals.phase', $inPhase), ['phase_id' => ''])->assertSessionHas('success');
        $this->assertNull($inPhase->fresh()->phase_id);
        $this->post(route('admin.proposals.phase', $outside), ['phase_id' => 999])->assertSessionHasErrors('phase_id');

        $student = User::factory()->create();
        $this->actingAs($student)->post(route('admin.proposals.phase', $outside), ['phase_id' => $phase1->phase_id])->assertForbidden();
    }

    public function test_phase_report_lists_events_and_budget_and_downloads(): void
    {
        $admin = User::factory()->admin()->create();
        $phase = ProposalPhase::where('name', 'Phase 2')->first();
        Proposal::factory()->create(['title' => 'Karnival Sukan', 'budget' => 1500.50, 'status' => ProposalStatus::Approved])->forceFill(['phase_id' => $phase->phase_id])->save();
        Proposal::factory()->create(['title' => '=SUM(1)', 'budget' => 499.50, 'status' => ProposalStatus::Pending])->forceFill(['phase_id' => $phase->phase_id])->save();
        Proposal::factory()->create(['title' => 'Other phase event', 'budget' => 9999]);

        $this->actingAs($admin)->get(route('admin.phases.report', $phase))->assertOk()
            ->assertSee('Phase 2: event proposals and budget')->assertSee('Karnival Sukan')->assertDontSee('Other phase event')
            ->assertSee('RM 2,000.00')->assertSee('RM 1,500.50')->assertSee('data-print', false);

        $response = $this->get(route('admin.phases.download', $phase))->assertOk();
        $this->assertStringContainsString('phase-report-phase-2-', $response->headers->get('Content-Disposition'));
        $lines = $this->csvLines($response->streamedContent());
        $this->assertSame(['No.', 'Event title', 'Applicant', 'Category', 'Event date', 'Venue', 'Status', 'Budget (RM)'], $lines[0]);
        $this->assertCount(5, $lines, 'header, two events, two totals');
        $this->assertContains("'=SUM(1)", array_column($lines, 1), 'formula text is neutralised');
        $this->assertSame('2000.00', end($lines[3]));
        $this->assertSame('1500.50', end($lines[4]));
        $this->assertSame(1, AuditLog::where('action_performed', 'proposal_phase_report_downloaded')->count());

        $this->actingAs(User::factory()->create())->get(route('admin.phases.report', $phase))->assertForbidden();
    }

    public function test_letterhead_full_report_downloads_every_request(): void
    {
        $admin = User::factory()->admin()->create();
        $alia = User::factory()->create(['first_name' => 'Alia', 'last_name' => 'Rahman', 'faculty' => 'FST']);
        LetterheadRequest::factory()->create(['user_id' => $alia->user_id, 'template_type' => 'sponsorship', 'purpose' => 'Sponsorship for Karnival Sukan']);
        LetterheadRequest::factory()->count(2)->create();

        $this->actingAs($admin)->get(route('admin.letterheads.index'))->assertSee('Download full report');
        $response = $this->get(route('admin.letterheads.report'))->assertOk();
        $this->assertStringContainsString('letterhead-report-', $response->headers->get('Content-Disposition'));
        $lines = $this->csvLines($response->streamedContent());
        $this->assertSame(['No.', 'Requested at', 'Student', 'Matric number', 'Faculty', 'Template', 'Purpose and recipient', 'Date needed', 'Status', 'Issued by', 'Issued at', 'Last updated'], $lines[0]);
        $this->assertCount(4, $lines);
        $this->assertSame(['Alia Rahman', $alia->matric_no, 'Faculty of Science and Technology (FST)', 'Sponsorship request', 'Sponsorship for Karnival Sukan'], array_slice($lines[1], 2, 5));
        $this->assertSame(1, AuditLog::where('action_performed', 'letterhead_report_downloaded')->count());

        $this->actingAs($alia)->get(route('admin.letterheads.report'))->assertForbidden();
    }
}
