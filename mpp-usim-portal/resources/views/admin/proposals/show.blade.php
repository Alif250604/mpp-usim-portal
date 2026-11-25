@extends('layouts.app')

@section('title', 'Proposal review')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('admin.proposals.index') }}">Event proposals</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $proposal->title }}</li>
        </ol>
    </nav>

    @include('partials.detail-head', [
        'title' => $proposal->title,
        'badges' => ['partials.proposal-status' => ['status' => $proposal->status]],
        'next' => match (true) {
            $proposal->isReviewable() => 'Record a decision',
            $proposal->status === \App\Enums\ProposalStatus::RevisionRequested => 'Waiting for the student to send a revision',
            default => null,
        },
        'nextTarget' => $proposal->isReviewable() ? 'decision-panel' : null,
        'back' => \App\Support\QueueReturn::url('admin.proposals.index'),
        'backLabel' => 'Back to proposals',
    ])

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Applicant</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Name</dt>
                        <dd class="col-sm-8">{{ $proposal->user->fullName() }}</dd>
                        <dt class="col-sm-4">Matric number</dt>
                        <dd class="col-sm-8">{{ $proposal->user->matric_no ?? '—' }}</dd>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8 mb-0 text-break">{{ $proposal->user->email }}</dd>
                    </dl>
                </div>
            </div>
            @include('proposals.partials.details')
            @include('proposals.partials.report', ['canSubmitReport' => false])
        </div>

        <div class="col-lg-5">
            {{-- Phase (decided by the researcher, 20 Nov 2026). Separate from the review decision. --}}
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Phase</span>
                    <a href="{{ route('admin.phases.report', $proposal->phase) }}" class="small">{{ $proposal->phase->name }} report</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.proposals.phase', $proposal) }}" class="d-flex flex-wrap gap-2 align-items-end">
                        @csrf
                        <div class="flex-grow-1">
                            <label for="phase_id" class="form-label small mb-1">Move this proposal to</label>
                            <select id="phase_id" name="phase_id" class="form-select @error('phase_id') is-invalid @enderror" required>
                                @foreach ($phases as $p)
                                    <option value="{{ $p->phase_id }}" @selected($proposal->phase_id === $p->phase_id)>{{ $p->name }}</option>
                                @endforeach
                            </select>
                            @error('phase_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <button type="submit" class="btn btn-outline-primary">Save phase</button>
                    </form>
                </div>
            </div>

            <div class="card mb-4 scroll-target" id="decision-panel">
                <div class="card-header">Decision</div>
                <div class="card-body">
                    @if (! $proposal->isReviewable())
                        <p class="mb-0">
                            @if ($proposal->status === \App\Enums\ProposalStatus::RevisionRequested)
                                Waiting for the student to resubmit a corrected version. No decision can be made until then.
                            @else
                                The final decision has been recorded. This workflow has ended.
                            @endif
                        </p>
                        @if ($proposal->status === \App\Enums\ProposalStatus::Approved)
                            <form method="POST" action="{{ route('admin.proposals.approval-document', $proposal) }}" enctype="multipart/form-data" class="mt-3" novalidate>
                                @csrf
                                <label for="approval_document" class="form-label">{{ $proposal->reviews->first()?->documents->isNotEmpty() ? 'Upload a newer approval document' : 'Upload the approval document' }}</label>
                                <input type="file" id="approval_document" name="approval_document" accept="application/pdf,image/jpeg,image/png" aria-describedby="approval-document-help"
                                       class="form-control @error('approval_document') is-invalid @enderror">
                                @error('approval_document') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div id="approval-document-help" class="form-text mb-2">The signed approval letter: PDF, JPG or PNG, up to 10 MB. The student is notified and can download it.</div>
                                <button type="submit" class="btn btn-outline-primary w-100" data-loading-text="Uploading…">Attach approval document</button>
                            </form>
                        @endif
                    @else
                        @if ($proposal->status === \App\Enums\ProposalStatus::Pending)
                            <form method="POST" action="{{ route('admin.proposals.start-review', $proposal) }}" class="mb-3">
                                @csrf
                                <input type="hidden" name="expected_version" value="{{ $proposal->submission_version }}">
                                <button type="submit" class="btn btn-outline-primary w-100" data-loading-text="Starting…">Start review</button>
                                <div class="form-text">Optional: marks the proposal "Under review" so the student sees it is being looked at.</div>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('admin.proposals.decide', $proposal) }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            {{-- The decision applies only to the status and version shown on this page. --}}
                            <input type="hidden" name="expected_status" value="{{ $proposal->status->value }}">
                            <input type="hidden" name="expected_version" value="{{ $proposal->submission_version }}">

                            <fieldset class="mb-3">
                                <legend class="form-label fs-6">Decision for version {{ $proposal->submission_version }}</legend>
                                @foreach (['approved' => 'Approve', 'revision_requested' => 'Request revision', 'rejected' => 'Reject'] as $value => $label)
                                    <div class="form-check mb-1">
                                        <input class="form-check-input @error('decision') is-invalid @enderror" type="radio" name="decision"
                                               id="decision_{{ $value }}" value="{{ $value }}" @checked(old('decision') === $value)>
                                        <label class="form-check-label" for="decision_{{ $value }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                                @error('decision') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </fieldset>

                            <div class="mb-3">
                                <label for="comments" class="form-label">Comment for the student</label>
                                <textarea id="comments" name="comments" rows="4" maxlength="5000"
                                          aria-describedby="comments-help"
                                          class="form-control @error('comments') is-invalid @enderror">{{ old('comments') }}</textarea>
                                <div id="comments-help" class="form-text">Required for Request revision and Reject. Optional for Approve.</div>
                                @error('comments') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="approval_document" class="form-label">Approval document <span class="text-secondary fw-normal">(optional, Approve only)</span></label>
                                <input type="file" id="approval_document" name="approval_document" accept="application/pdf,image/jpeg,image/png" aria-describedby="approval-document-help"
                                       class="form-control @error('approval_document') is-invalid @enderror">
                                <div id="approval-document-help" class="form-text">The signed approval letter: PDF, JPG or PNG, up to 10 MB. You can also add it after approving.</div>
                                @error('approval_document') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <button type="submit" class="btn btn-primary w-100" data-loading-text="Saving decision…"
                                    data-confirm="Save this decision? It is recorded permanently and the student is notified." data-confirm-title="Submit decision" data-confirm-ok="Submit decision" data-confirm-cancel="Review again">Submit decision</button>
                        </form>
                    @endif
                </div>
            </div>

            @include('proposals.partials.history', ['showReviewer' => true])
        </div>
    </div>
@endsection
