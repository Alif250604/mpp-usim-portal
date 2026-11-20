<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 20 Nov 2026: phases are submission windows that open and close by their dates, and by hand. */
class ProposalPhaseWindowTest extends TestCase
{
    use RefreshDatabase;

    private function phase(string $name, string $from, string $to, string $mode = 'auto'): ProposalPhase
    {
        $phase = new ProposalPhase(['name' => $name, 'starts_on' => $from, 'ends_on' => $to]);
        $phase->forceFill(['mode' => $mode])->save();

        return $phase->refresh();
    }

    /** A time in Malaysia, where the dates are written (UTC+8). */
    private function at(string $time): void
    {
        $this->travelTo(\Carbon\Carbon::parse($time, 'Asia/Kuala_Lumpur'));
    }

    private function form(array $o = []): array
    {
        return $o + [
            'title' => 'Program Ihya Ramadan', 'category' => 'Religious', 'budget' => '1,250.00',
            'event_date' => now()->addMonths(2)->toDateString(), 'venue' => 'Dewan Sample',
            'description' => 'Objectives', 'document' => $this->fakePdf(),
        ];
    }

    public function test_a_phase_opens_and_closes_by_its_dates_in_malaysia_time(): void
    {
        $dec = $this->phase('December', '2026-12-01', '2026-12-31');

        $this->at('2026-11-30 23:59');
        $this->assertNull(ProposalPhase::current());
        $this->assertStringContainsString('December opens on 01 Dec 2026', ProposalPhase::closedMessage());
        $this->assertSame('Opens on 01 Dec 2026', $dec->state()['label']);

        $this->at('2026-12-01 00:00');
        $this->assertTrue($dec->is(ProposalPhase::current()));
        $this->at('2026-12-31 23:59');
        $this->assertTrue($dec->is(ProposalPhase::current()), 'open until 11:59 PM on the closing date');

        $this->at('2027-01-01 00:00');
        $this->assertNull(ProposalPhase::current());
        $this->assertSame('Closed on 31 Dec 2026', $dec->fresh()->state()['label']);
    }

    public function test_the_mpp_can_open_and_close_a_phase_by_hand_whatever_the_dates_say(): void
    {
        $admin = User::factory()->admin()->create();
        $dec = $this->phase('December', '2026-12-01', '2026-12-31');

        $this->at('2027-01-15 10:00');
        $this->assertNull(ProposalPhase::current());
        $this->actingAs($admin)->post(route('admin.phases.mode', $dec), ['mode' => 'open'])->assertSessionHas('success');
        $this->assertTrue($dec->is(ProposalPhase::current()), 'opened by hand after its dates');

        $this->at('2026-12-15 10:00');
        $this->post(route('admin.phases.mode', $dec), ['mode' => 'closed'])->assertSessionHas('success');
        $this->assertNull(ProposalPhase::current(), 'closed by hand inside its dates');
        $this->assertSame('Closed (closed by the MPP)', $dec->fresh()->state()['label']);

        $this->post(route('admin.phases.mode', $dec), ['mode' => 'auto']);
        $this->assertTrue($dec->is(ProposalPhase::current()), 'follows the dates again');
        $this->post(route('admin.phases.mode', $dec), ['mode' => 'auto'])->assertSessionHas('success', 'Nothing was changed.');

        $this->post(route('admin.phases.mode', $dec), ['mode' => 'sideways'])->assertSessionHasErrors('mode');
        $this->assertSame(
            [['auto', 'open'], ['open', 'closed'], ['closed', 'auto']],
            AuditLog::where('action_performed', 'proposal_phase_mode_changed')->orderBy('log_id')->get()->map(fn ($l) => [$l->details['from_status'], $l->details['to_status']])->all(),
        );
    }

    public function test_only_one_phase_can_be_open_and_dates_cannot_overlap(): void
    {
        $admin = User::factory()->admin()->create();
        $this->at('2026-12-15 10:00');
        $dec = $this->phase('December', '2026-12-01', '2026-12-31');
        $jan = $this->phase('January', '2027-01-01', '2027-01-31');

        // Opening January by hand while December is open is refused until December is closed.
        $this->actingAs($admin)->post(route('admin.phases.mode', $jan), ['mode' => 'open'])->assertSessionHasErrors('mode');
        $this->assertSame('auto', $jan->fresh()->mode);
        $this->post(route('admin.phases.mode', $dec), ['mode' => 'closed']);
        $this->post(route('admin.phases.mode', $jan), ['mode' => 'open'])->assertSessionHasNoErrors();
        $this->assertTrue($jan->is(ProposalPhase::current()));
        $this->post(route('admin.phases.mode', $dec), ['mode' => 'auto'])->assertSessionHasErrors('mode');

        // New and edited dates may not overlap another phase.
        $this->post(route('admin.phases.store'), ['name' => 'Clash', 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-05'])->assertSessionHasErrors('starts_on');
        $this->post(route('admin.phases.store'), ['name' => 'Backwards', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-01'])->assertSessionHasErrors('ends_on');
        $this->put(route('admin.phases.update', $jan), ['name' => 'January', 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-31'])->assertSessionHasErrors('starts_on');
        $this->assertSame('2027-01-01', $jan->fresh()->starts_on->toDateString());
        $this->assertSame(0, ProposalPhase::where('name', 'Clash')->count());
    }

    public function test_the_mpp_edits_a_phase_name_and_dates(): void
    {
        $admin = User::factory()->admin()->create();
        $phase = ProposalPhase::where('name', 'Phase 1')->first();

        $this->actingAs($admin)->get(route('admin.phases.index'))->assertOk()->assertSee('Closed (no dates set)')->assertSee('Add phase');
        $this->get(route('admin.phases.edit', $phase))->assertOk()->assertSee('Save phase');

        $this->put(route('admin.phases.update', $phase), ['name' => 'Phase 1 (March)', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31'])
            ->assertRedirect(route('admin.phases.index'))->assertSessionHas('success');
        $this->assertSame('Phase 1 (March)', $phase->fresh()->name);
        $this->assertSame('2027-03-31', $phase->fresh()->ends_on->toDateString());
        $log = AuditLog::where('action_performed', 'proposal_phase_updated')->sole();
        $this->assertEqualsCanonicalizing(['name', 'dates'], $log->details['fields']);

        $this->put(route('admin.phases.update', $phase), ['name' => 'Phase 1 (March)', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31'])
            ->assertSessionHas('success', 'Nothing was changed.');
        $this->put(route('admin.phases.update', $phase), ['name' => 'Phase 2', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31'])->assertSessionHasErrors('name');
        $this->assertSame(1, AuditLog::where('action_performed', 'proposal_phase_updated')->count());
    }

    public function test_only_administrators_manage_phases(): void
    {
        $phase = ProposalPhase::first();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.phases.index'))->assertForbidden();
        $this->get(route('admin.phases.edit', $phase))->assertForbidden();
        $this->put(route('admin.phases.update', $phase), ['name' => 'X', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-02'])->assertForbidden();
        $this->post(route('admin.phases.mode', $phase), ['mode' => 'open'])->assertForbidden();
        $this->assertSame('auto', $phase->fresh()->mode);
    }

    public function test_students_cannot_submit_until_a_phase_is_open_and_the_proposal_goes_into_it(): void
    {
        Storage::fake('local');
        $student = User::factory()->create();
        $this->at('2026-12-15 10:00');
        $dec = $this->phase('December', '2026-12-01', '2026-12-31', 'closed');

        // Closed by the MPP: no button, a clear message, no form, nothing saved.
        $this->actingAs($student)->get(route('proposals.index'))->assertOk()
            ->assertSee('Proposal submissions are closed right now')
            ->assertSee('<button type="button" class="btn btn-primary" disabled', false)
            ->assertDontSee(route('proposals.create'), false);
        $this->get(route('proposals.create'))->assertRedirect(route('proposals.index'))->assertSessionHas('warning');
        $this->post(route('proposals.store'), $this->form())->assertRedirect(route('proposals.index'))->assertSessionHas('warning');
        $this->assertSame(0, Proposal::count());

        // Timeline not open yet.
        $this->phase('January', '2027-01-01', '2027-01-31');
        $dec->forceFill(['mode' => 'auto'])->save();
        $this->at('2027-02-01 09:00');
        $this->get(route('proposals.index'))->assertSee('The MPP has not opened a phase yet');
        $this->at('2026-11-20 09:00');
        $dec->forceFill(['mode' => 'auto'])->save();
        $this->get(route('proposals.index'))->assertSee('December opens on 01 Dec 2026');

        // Open: the page says which phase, and the proposal lands in it.
        $this->at('2026-12-15 10:00');
        $this->get(route('proposals.index'))->assertSee('Submissions are open.')->assertSee('December: open until 31 Dec 2026')
            ->assertSee(route('proposals.create'), false);
        $this->get(route('proposals.create'))->assertOk()->assertSee('You are submitting into')->assertSee('December');
        $this->post(route('proposals.store'), $this->form())->assertRedirect()->assertSessionHas('success');

        $proposal = Proposal::sole();
        $this->assertSame($dec->phase_id, $proposal->phase_id);
        $this->get(route('proposals.show', $proposal))->assertSee('December');
        $this->assertSame('December', AuditLog::where('action_performed', 'proposal_submitted')->sole()->details['phase']);
    }

    public function test_a_revision_stays_in_its_phase_after_the_phase_has_closed(): void
    {
        Storage::fake('local');
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->at('2026-12-15 10:00');
        $dec = $this->phase('December', '2026-12-01', '2026-12-31');
        $service = app(ProposalService::class);

        $data = ['title' => 'T', 'description' => 'D', 'category' => 'C', 'budget' => '10', 'event_date' => '2027-03-01', 'venue' => 'V'];
        $proposal = $service->submit($student, $data, $this->fakePdf());
        $service->startReview($admin, $proposal->getKey(), 1);
        $service->decide($admin, $proposal->getKey(), ProposalStatus::UnderReview, 1, \App\Enums\ReviewDecision::RevisionRequested, 'Add the budget breakdown.');

        $this->at('2027-02-01 10:00');
        $this->assertNull(ProposalPhase::current());
        $service->resubmit($student, $proposal->getKey(), 1, $data, $this->fakePdf());

        $fresh = $proposal->fresh();
        $this->assertSame(ProposalStatus::Pending, $fresh->status);
        $this->assertSame($dec->phase_id, $fresh->phase_id);
        $this->assertSame(2, $fresh->submission_version);
    }

    public function test_the_service_refuses_a_new_proposal_when_no_phase_is_open(): void
    {
        Storage::fake('local');
        $this->expectException(\App\Exceptions\Domain\InvalidTransitionException::class);
        $this->expectExceptionMessage('Proposal submissions are closed right now.');

        app(ProposalService::class)->submit(User::factory()->create(), ['title' => 'T', 'description' => 'D', 'category' => 'C', 'budget' => '10', 'event_date' => '2027-03-01', 'venue' => 'V'], $this->fakePdf());
    }
}
