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
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Event proposal phases and the per-phase report (decided by the researcher, 20 Nov 2026). Admin routes only. */
class ProposalPhaseController extends Controller
{
    /** Add a phase; the name defaults to the next "Phase N". */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name')) ?: ProposalPhase::nextName()]);
        $name = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('proposal_phases', 'name')]])['name'];

        $phase = new ProposalPhase(['name' => $name]);
        $phase->forceFill(['created_by' => $request->user()->getKey()])->save();
        AuditLogger::log($request->user(), 'proposal_phase_created', $phase, ['phase' => $name]);

        return redirect()->route('admin.proposals.index', ['status' => 'all', 'phase' => $phase->getKey()])->with('success', "{$name} added.");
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
