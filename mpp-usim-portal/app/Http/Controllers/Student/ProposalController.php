<?php

namespace App\Http\Controllers\Student;

use App\Enums\ProposalStatus;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProposalFormRequest;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Services\ProposalService;
use App\Support\ListSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Journey 2, student side: PROP-01, 02, 04, 05, 06. */
class ProposalController extends Controller
{
    public function __construct(private readonly ProposalService $proposals)
    {
    }

    /** PROP-01 My event proposals (own records only). */
    public function index(Request $request): View
    {
        $this->authorize('create', Proposal::class);
        $search = ListSearch::term($request);

        // Own records only; the search narrows them before pagination (decision 34).
        $query = $request->user()->proposals()
            ->orderByDesc('last_submitted_at')->orderByDesc('proposal_id');
        ListSearch::apply($query, $search, ['title', 'category', 'venue', ListSearch::labelled('status', ProposalStatus::labels())]);

        return view('proposals.index', [
            'phase' => ProposalPhase::current(),
            'closedMessage' => ProposalPhase::closedMessage(),
            'proposals' => ListSearch::paginate($query, 10),
            'search' => $search,
        ]);
    }

    /** PROP-02 Submit event proposal. */
    public function create(): View|RedirectResponse
    {
        $this->authorize('create', Proposal::class);

        // A new proposal needs an open phase (20 Nov 2026); the form says which one it goes into.
        $phase = ProposalPhase::current();
        if ($phase === null) {
            return redirect()->route('proposals.index')->with('warning', ProposalPhase::closedMessage());
        }

        return view('proposals.form', ['proposal' => null, 'phase' => $phase]);
    }

    public function store(ProposalFormRequest $request): RedirectResponse
    {
        $this->authorize('create', Proposal::class);

        try {
            $proposal = $this->proposals->submit($request->user(), $request->proposalData(), $request->file('document'));
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['document' => $e->getMessage()]);
        } catch (DomainException $e) {
            // The phase closed while the form was open.
            return redirect()->route('proposals.index')->with('warning', $e->getMessage());
        }

        return redirect()->route('proposals.show', $proposal)
            ->with('success', 'Your proposal was submitted and is now Pending review. MPP administrators have been notified.');
    }

    /** PROP-04 / PROP-06 Proposal status and outcome. */
    public function show(Proposal $proposal): View
    {
        $this->authorize('view', $proposal);

        return view('proposals.show', $this->detail($proposal));
    }

    /** PROP-05 Revise proposal. */
    public function edit(Proposal $proposal): View|RedirectResponse
    {
        $this->authorize('view', $proposal);

        if (! request()->user()->can('resubmit', $proposal)) {
            return redirect()->route('proposals.show', $proposal)
                ->with('warning', 'This proposal can only be edited when a revision has been requested.');
        }

        return view('proposals.form', $this->detail($proposal));
    }

    public function resubmit(ProposalFormRequest $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('view', $proposal);

        $version = (int) $request->validate(['expected_version' => ['required', 'integer', 'min:1']])['expected_version'];

        try {
            $this->proposals->resubmit($request->user(), $proposal->getKey(), $version, $request->proposalData(), $request->file('document'));
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['document' => $e->getMessage()]);
        } catch (StaleRecordException) {
            return redirect()->route('proposals.show', $proposal)
                ->with('warning', 'This proposal changed after you opened the form, so nothing was saved. Its latest status is shown below.');
        } catch (DomainException $e) {
            return redirect()->route('proposals.show', $proposal)->with('warning', $e->getMessage());
        }

        return redirect()->route('proposals.show', $proposal)
            ->with('success', 'Your revised proposal was resubmitted and is Pending review again.');
    }

    /** Post-program report (decision 34). The form is on the proposal page; checks repeat in the service. */
    public function submitReport(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('view', $proposal);

        if ($proposal->report()->exists()) {
            return redirect()->route('proposals.show', $proposal)
                ->with('warning', 'The post-program report for this proposal has already been submitted. It is shown below.');
        }
        $this->authorize('submitReport', $proposal);

        $data = $request->validate([
            'summary' => ['required', 'string', 'max:5000'],
            'outcomes' => ['required', 'string', 'max:5000'],
            'participants' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'summary.required' => 'Describe what took place in the programme.',
            'outcomes.required' => 'Describe the outcomes of the programme.',
        ]);

        try {
            $this->proposals->submitReport($request->user(), $proposal->getKey(), $data);
        } catch (DomainException $e) {
            return redirect()->route('proposals.show', $proposal)->with('warning', $e->getMessage());
        }

        return redirect()->route('proposals.show', $proposal)
            ->with('success', 'Your post-program report was submitted. MPP administrators can now read it on this proposal.');
    }

    private function detail(Proposal $proposal): array
    {
        $proposal->load(['reviews' => fn ($q) => $q->orderByDesc('submission_version'), 'reviews.reviewer', 'reviews.documents', 'report.submitter']);

        return [
            'proposal' => $proposal,
            'currentFiles' => $proposal->currentAttachments()->get(),
            'latestReview' => $proposal->reviews->first(),
            'canResubmit' => $proposal->status === ProposalStatus::RevisionRequested,
        ];
    }
}
