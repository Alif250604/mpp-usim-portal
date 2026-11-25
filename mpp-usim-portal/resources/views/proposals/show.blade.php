@extends('layouts.app')

@section('title', $proposal->title)

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('proposals.index') }}">My event proposals</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $proposal->title }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 page-title mb-0">{{ $proposal->title }}</h1>
        @include('partials.proposal-status', ['status' => $proposal->status])
    </div>

    {{-- Current-state explanation (PROP-04 / PROP-06). Always read from the stored record. --}}
    @switch($proposal->status)
        @case(\App\Enums\ProposalStatus::Pending)
            <div class="alert alert-secondary">Your proposal is waiting for an MPP administrator to review it. You cannot edit it while it is pending.</div>
            @break
        @case(\App\Enums\ProposalStatus::UnderReview)
            <div class="alert alert-info">An MPP administrator is reviewing your proposal.</div>
            @break
        @case(\App\Enums\ProposalStatus::RevisionRequested)
            <div class="alert alert-warning" role="alert">
                <h2 class="h5">Revision requested</h2>
                @if ($latestReview)
                    <p class="small text-secondary mb-2">Reviewed {{ $latestReview->reviewed_at->local()->format('j M Y, g:i A') }}</p>
                    <div class="mb-3 text-pre-line"><strong>Required corrections:</strong> {{ $latestReview->comments }}</div>
                @endif
                <a href="{{ route('proposals.edit', $proposal) }}" class="btn btn-primary">Edit and resubmit</a>
            </div>
            @break
        @case(\App\Enums\ProposalStatus::Approved)
            <div class="alert alert-success">
                <h2 class="h5 mb-1">Approved</h2>
                This is the decision recorded by the MPP USIM Portal{{ $latestReview ? ' on '.$latestReview->reviewed_at->local()->format('j M Y') : '' }}.
                @if ($latestReview && $latestReview->documents->isNotEmpty())
                    <div class="mt-3">
                        <a href="{{ route('files.download', $latestReview->documents->last()) }}" class="btn btn-success">Download approval document</a>
                    </div>
                @else
                    <div class="small mt-2">The MPP has not attached a signed approval document yet. You will be notified when it is added.</div>
                @endif
            </div>
            @break
        @case(\App\Enums\ProposalStatus::Rejected)
            <div class="alert alert-danger">
                <h2 class="h5 mb-1">Rejected</h2>
                @if ($latestReview?->comments)
                    <div class="text-pre-line"><strong>Reason:</strong> {{ $latestReview->comments }}</div>
                @endif
            </div>
            @break
    @endswitch

    @include('proposals.partials.report', ['canSubmitReport' => auth()->user()->can('submitReport', $proposal)])

    <div class="row g-4">
        <div class="col-lg-7">@include('proposals.partials.details')</div>
        <div class="col-lg-5">@include('proposals.partials.history')</div>
    </div>
@endsection
