@extends('layouts.app')

@section('title', 'My event proposals')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'proposal', 'size' => 22])</span>My event proposals</h1>
            <p class="text-secondary mb-0">Your Kertas Kerja submissions and their review status.</p>
        </div>
        @if ($phase)
            <a href="{{ route('proposals.create') }}" class="btn btn-primary">Submit event proposal</a>
        @else
            {{-- Not available while no phase is open (decided by the researcher, 20 Nov 2026). --}}
            <button type="button" class="btn btn-primary" disabled aria-describedby="phase-notice">Submit event proposal</button>
        @endif
    </div>

    @if ($phase)
        <div id="phase-notice" class="alert alert-info" role="status">
            <strong>Submissions are open for {{ $phase->name }}.</strong> {{ $phase->state()['label'] }}. A proposal you submit now goes into this phase.
        </div>
    @else
        <div id="phase-notice" class="alert alert-warning" role="status">{{ $closedMessage }}</div>
    @endif

    @include('partials.proposal-documents')

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'proposals.index', 'label' => 'Search my event proposals', 'placeholder' => 'Event title, category, venue or status', 'term' => $search, 'keep' => [], 'results' => $proposals])

    @if ($proposals->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'proposals.index', 'term' => $search, 'noun' => 'event proposals', 'keep' => []])
    @elseif ($proposals->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No proposals yet</h2>
            <p class="text-secondary">When you submit a Kertas Kerja, it will appear here with its current status.</p>
            @if ($phase)
                <div><a href="{{ route('proposals.create') }}" class="btn btn-primary">Submit event proposal</a></div>
            @endif
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Event title</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($proposals as $proposal)
                        <tr>
                            <td data-label="Event title" class="fw-semibold">{{ $proposal->title }}</td>
                            <td data-label="Submitted">{{ $proposal->last_submitted_at->local()->format('j M Y') }}</td>
                            <td data-label="Status">@include('partials.proposal-status', ['status' => $proposal->status])</td>
                            <td class="cell-actions text-end">
                                {{-- Filled when the student must act (a revision was requested), 22 Nov 2026. --}}
                                <a href="{{ route('proposals.show', $proposal) }}" class="btn btn-sm {{ $proposal->status === \App\Enums\ProposalStatus::RevisionRequested ? 'btn-primary' : 'btn-outline-primary' }}">Open<span class="visually-hidden">: {{ $proposal->title }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $proposals->links() }}</div>
    @endif
@endsection
