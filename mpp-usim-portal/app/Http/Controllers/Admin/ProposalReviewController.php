<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Services\ProposalService;
use App\Support\ListSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\View\View;
use InvalidArgumentException;

/** Journey 2, administrator side: PROP-03 Proposal review. */
class ProposalReviewController extends Controller
{
    public function __construct(private readonly ProposalService $proposals)
    {
    }

    /** Review queue: awaiting decision by default, oldest submission first. */
    public function index(Request $request): View
    {
        $phases = ProposalPhase::query()->orderBy('phase_id')->get();
        $valid = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['open', 'all'], ProposalStatus::values()))],
            // Phase filter (20 Nov 2026): all, or a phase id. Every proposal is in a phase.
            'phase' => ['nullable', Rule::in(array_merge(['all'], $phases->pluck('phase_id')->map(fn ($id) => (string) $id)->all()))],
        ]);
        $filter = $valid['status'] ?? 'open';
        $phase = $valid['phase'] ?? 'all';
        $search = ListSearch::term($request);

        $query = Proposal::query()->with(['user', 'phase']);
        match ($phase) {
            'all' => null,
            default => $query->where('phase_id', (int) $phase),
        };

        match ($filter) {
            'all' => $query->orderByDesc('last_submitted_at'),
            'open' => $query->whereIn('status', [ProposalStatus::Pending->value, ProposalStatus::UnderReview->value])->orderBy('last_submitted_at'),
            default => $query->where('status', $filter)->orderByDesc('last_submitted_at'),
        };

        // Search within the chosen status and phase, before pagination (decision 34).
        ListSearch::apply($query, $search, [
            'title', 'category', 'venue', 'user.@name', 'user.matric_no', 'phase.name',
            ListSearch::labelled('status', ProposalStatus::labels()),
        ]);

        \App\Support\QueueReturn::remember($request, 'admin.proposals.index');

        return view('admin.proposals.index', [
            'proposals' => ListSearch::paginate($query->orderBy('proposal_id'), 15),
            'search' => $search,
            'filter' => $filter,
            'phases' => $phases,
            'phase' => $phase,
        ]);
    }

    public function show(Proposal $proposal): View
    {
        $this->authorize('review', $proposal);

        $proposal->load(['user', 'phase', 'reviews' => fn ($q) => $q->orderByDesc('submission_version'), 'reviews.reviewer', 'reviews.documents', 'report.submitter']);

        return view('admin.proposals.show', [
            'proposal' => $proposal,
            'phases' => ProposalPhase::query()->orderBy('phase_id')->get(),
            'currentFiles' => $proposal->currentAttachments()->get(),
        ]);
    }

    /** Explicit "Start review" (pending -> under_review). Opening the page never changes status. */
    public function startReview(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('review', $proposal);
        $version = (int) $request->validate(['expected_version' => ['required', 'integer', 'min:1']])['expected_version'];

        try {
            $this->proposals->startReview($request->user(), $proposal->getKey(), $version);
        } catch (DomainException) {
            return back()->with('warning', 'This proposal changed after you opened it. Its latest status is shown below.');
        }

        return back()->with('success', 'Review started. The proposal is now under review.');
    }

    public function decide(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('review', $proposal);

        $data = $request->validate([
            'decision' => ['required', new Enum(ReviewDecision::class)],
            'comments' => [
                Rule::requiredIf(in_array($request->input('decision'), [ReviewDecision::RevisionRequested->value, ReviewDecision::Rejected->value], true)),
                'nullable', 'string', 'max:5000',
            ],
            'expected_status' => ['required', new Enum(ProposalStatus::class)],
            'expected_version' => ['required', 'integer', 'min:1'],
            // Type and size are checked from the file contents by AttachmentService::stage().
            'approval_document' => ['nullable', 'file', Rule::prohibitedIf($request->input('decision') !== ReviewDecision::Approved->value)],
        ], [
            'approval_document.prohibited' => 'An approval document can only be attached when you approve the proposal.',
            'decision.required' => 'Choose Approve, Request revision or Reject.',
            'comments.required' => 'A comment is required when you request a revision or reject a proposal.',
        ]);

        try {
            $review = $this->proposals->decide(
                $request->user(),
                $proposal->getKey(),
                ProposalStatus::from($data['expected_status']),
                (int) $data['expected_version'],
                ReviewDecision::from($data['decision']),
                $data['comments'] ?? null,
                $request->file('approval_document'),
            );
        } catch (InvalidUploadException $e) {
            return back()->withInput()->withErrors(['approval_document' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['comments' => $e->getMessage()]);
        } catch (StaleRecordException) {
            return redirect()->route('admin.proposals.show', $proposal)
                ->with('warning', 'This proposal was changed or decided by someone else after you opened it, so your decision was not saved. Review its latest state below.');
        } catch (DomainException $e) {
            return redirect()->route('admin.proposals.show', $proposal)->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.proposals.show', $proposal)
            ->with('success', 'Decision saved: '.$review->decision->label().'. The student has been notified.');
    }

    /** Attach the signed approval document to an approved proposal (decided by the researcher, 17 Nov 2026). */
    public function attachApprovalDocument(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('review', $proposal);
        $request->validate(['approval_document' => ['required', 'file']], ['approval_document.required' => 'Choose the approval document to upload.']);

        try {
            $this->proposals->attachApprovalDocument($request->user(), $proposal->getKey(), $request->file('approval_document'));
        } catch (InvalidUploadException $e) {
            return back()->withErrors(['approval_document' => $e->getMessage()]);
        } catch (DomainException $e) {
            return redirect()->route('admin.proposals.show', $proposal)->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.proposals.show', $proposal)
            ->with('success', 'Approval document attached. The student has been notified and can download it.');
    }
}
