<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Services\AuditLogger;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Proposal phases (decided by the researcher, 20 Nov 2026): the MPP adds a phase with a name and a
 * timeline, the phase opens and closes by itself on those dates, and the MPP can open or close it by
 * hand at any time. Students submit into the phase that is open. Admin routes only.
 */
class ProposalPhaseController extends Controller
{
    public function index(): View
    {
        $phases = ProposalPhase::query()->withCount('proposals')->orderBy('phase_id')->get();

        return view('admin.phases.index', ['phases' => $phases, 'openCount' => ProposalPhase::openNow()->count()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        $phase = DB::transaction(function () use ($request, $data) {
            ProposalPhase::query()->lockForUpdate()->get();  // one change at a time
            $this->assertNoOverlap($data['starts_on'], $data['ends_on'], null);

            $phase = new ProposalPhase($data);
            $phase->forceFill(['created_by' => $request->user()->getKey()])->save();
            $phase->refresh();
            $this->assertSingleOpen($phase);
            AuditLogger::log($request->user(), 'proposal_phase_created', $phase, ['phase' => $phase->name]);

            return $phase;
        });

        return redirect()->route('admin.phases.index')->with('success', "{$phase->name} added. It {$this->whenOpens($phase)}.");
    }

    public function edit(ProposalPhase $phase): View
    {
        return view('admin.phases.edit', ['phase' => $phase]);
    }

    /** Change the name and the timeline. Proposals already in the phase stay in it. */
    public function update(Request $request, ProposalPhase $phase): RedirectResponse
    {
        $data = $this->validated($request, $phase);

        $changed = DB::transaction(function () use ($request, $phase, $data) {
            ProposalPhase::query()->lockForUpdate()->get();
            $locked = ProposalPhase::query()->findOrFail($phase->getKey());
            $this->assertNoOverlap($data['starts_on'], $data['ends_on'], $locked->getKey());

            $locked->fill($data);
            $fields = array_values(array_unique(array_map(
                fn ($key) => $key === 'name' ? 'name' : 'dates',
                array_keys($locked->getDirty()),
            )));
            if ($fields === []) {
                return null;
            }

            $locked->save();
            $this->assertSingleOpen($locked);
            AuditLogger::log($request->user(), 'proposal_phase_updated', $locked, ['phase' => $locked->name, 'fields' => $fields]);

            return $locked;
        });

        return redirect()->route('admin.phases.index')->with(
            'success',
            $changed ? "{$changed->name} saved. It {$this->whenOpens($changed)}." : 'Nothing was changed.',
        );
    }

    /** Open now, close now, or follow the dates again, whatever the dates say. */
    public function mode(Request $request, ProposalPhase $phase): RedirectResponse
    {
        $mode = $request->validate(['mode' => ['required', Rule::in(ProposalPhase::MODES)]])['mode'];

        $changed = DB::transaction(function () use ($request, $phase, $mode) {
            ProposalPhase::query()->lockForUpdate()->get();
            $locked = ProposalPhase::query()->findOrFail($phase->getKey());
            $from = $locked->mode;
            if ($from === $mode) {
                return null;
            }

            $locked->forceFill(['mode' => $mode])->save();
            $this->assertSingleOpen($locked);
            AuditLogger::log($request->user(), 'proposal_phase_mode_changed', $locked, ['phase' => $locked->name, 'from_status' => $from, 'to_status' => $mode]);

            return $locked;
        });

        return redirect()->route('admin.phases.index')->with('success', $changed
            ? "{$changed->name}: ".match ($mode) {
                'open' => 'opened now. Students can submit proposals into it.',
                'closed' => 'closed now. Students cannot submit into it until you open it again.',
                default => 'now follows its dates. It '.$this->whenOpens($changed).'.',
            }
            : 'Nothing was changed.');
    }

    /** Place a proposal in a phase, or take it out of one. Does not change its review status. */
    public function assign(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('review', $proposal);
        $phaseId = $request->validate(['phase_id' => ['nullable', 'integer', Rule::exists('proposal_phases', 'phase_id')]])['phase_id'] ?? null;

        $changed = DB::transaction(function () use ($request, $proposal, $phaseId) {
            $locked = Proposal::query()->with('phase')->lockForUpdate()->findOrFail($proposal->getKey());
            if ((int) $locked->phase_id === (int) $phaseId) {
                return false;
            }
            $from = $locked->phase?->name;
            $locked->forceFill(['phase_id' => $phaseId])->save();
            AuditLogger::log($request->user(), 'proposal_phase_changed', $locked, [
                'from_phase' => $from ?? 'none',
                'to_phase' => $locked->fresh('phase')->phase?->name ?? 'none',
            ]);

            return true;
        });

        return redirect()->route('admin.proposals.show', $proposal)
            ->with('success', $changed ? 'Phase saved.' : 'The proposal was already in that phase.');
    }

    /** Summary of a phase: its events and their budget, ready to print. */
    public function report(ProposalPhase $phase): View
    {
        $proposals = $this->proposalsIn($phase);

        return view('admin.proposals.phase-report', [
            'phase' => $phase,
            'proposals' => $proposals,
            'totals' => $this->totals($proposals),
        ]);
    }

    public function download(Request $request, ProposalPhase $phase): StreamedResponse
    {
        $proposals = $this->proposalsIn($phase);
        AuditLogger::log($request->user(), 'proposal_phase_report_downloaded', $phase, ['phase' => $phase->name]);
        $totals = $this->totals($proposals);

        $rows = $proposals->values()->map(fn (Proposal $p, $i) => [
            $i + 1, $p->title, $p->user->fullName(), $p->category, $p->event_date->format('d M Y'), $p->venue, $p->status->label(), number_format((float) $p->budget, 2, '.', ''),
        ])->push([])
            ->push(['', 'Total budget (all proposals in this phase)', '', '', '', '', '', number_format($totals['all'], 2, '.', '')])
            ->push(['', 'Approved budget', '', '', '', '', '', number_format($totals['approved'], 2, '.', '')]);

        return CsvExport::download(
            CsvExport::filename('phase-report', $phase->name),
            ['No.', 'Event title', 'Applicant', 'Category', 'Event date', 'Venue', 'Status', 'Budget (RM)'],
            $rows,
        );
    }

    /** @return array{name: string, starts_on: string, ends_on: string} */
    private function validated(Request $request, ?ProposalPhase $phase): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('proposal_phases', 'name')->ignore($phase?->getKey(), 'phase_id')],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'name.unique' => 'A phase with this name already exists.',
            'starts_on.required' => 'Enter the opening date.',
            'ends_on.required' => 'Enter the closing date.',
            'ends_on.after_or_equal' => 'The closing date must be on or after the opening date.',
        ]);
    }

    /** Timelines may not overlap, so a student always submits into exactly one phase. */
    private function assertNoOverlap(string $start, string $end, ?int $ignoreId): void
    {
        $clash = ProposalPhase::query()
            ->when($ignoreId, fn ($q) => $q->where('phase_id', '!=', $ignoreId))
            ->whereNotNull('starts_on')->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)
            ->orderBy('starts_on')->first();

        if ($clash) {
            throw ValidationException::withMessages(['starts_on' => "These dates overlap {$clash->name} ({$clash->timeline()}). Only one phase can be open at a time."]);
        }
    }

    /** After a change, the changed phase may not be open together with another one. */
    private function assertSingleOpen(ProposalPhase $changed): void
    {
        if (! $changed->isOpen()) {
            return;
        }

        $other = ProposalPhase::openNow()->first(fn (ProposalPhase $p) => ! $p->is($changed));
        if ($other) {
            throw ValidationException::withMessages(['mode' => "{$other->name} is open right now, and only one phase can be open at a time. Close {$other->name} first."]);
        }
    }

    private function whenOpens(ProposalPhase $phase): string
    {
        return lcfirst($phase->state()['label']);
    }

    private function proposalsIn(ProposalPhase $phase): Collection
    {
        return $phase->proposals()->with('user')->orderBy('event_date')->orderBy('proposal_id')->get();
    }

    /** @return array{all: float, approved: float, count: int, approved_count: int} */
    private function totals(Collection $proposals): array
    {
        $approved = $proposals->filter(fn (Proposal $p) => $p->status === ProposalStatus::Approved);

        return [
            'all' => (float) $proposals->sum('budget'),
            'approved' => (float) $approved->sum('budget'),
            'count' => $proposals->count(),
            'approved_count' => $approved->count(),
        ];
    }
}
