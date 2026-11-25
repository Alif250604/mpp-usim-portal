@extends('layouts.app')

@section('title', 'Event proposals')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'proposal', 'size' => 22])</span>Event proposals</h1>
    <p class="text-secondary mb-3">Kertas Kerja submitted by students. Proposals waiting for a decision are listed oldest first.</p>

    @php
        $tabs = ['open' => 'Awaiting decision', 'revision_requested' => 'Revision requested', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'];
    @endphp
    {{-- Status tabs and the phase choice share one row (22 Nov 2026); the phase is a list, so phones see the proposals sooner. --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <ul class="nav nav-pills flex-wrap gap-1 me-auto" aria-label="Filter by status">
            @foreach ($tabs as $key => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $filter === $key ? 'active' : '' }}" @if ($filter === $key) aria-current="page" @endif
                       href="{{ route('admin.proposals.index', array_filter(['status' => $key, 'phase' => $phase, 'q' => $search])) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <form method="GET" action="{{ route('admin.proposals.index') }}" class="d-flex align-items-center gap-2">
            <input type="hidden" name="status" value="{{ $filter }}">
            @if ($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
            <label for="phase-filter" class="small fw-semibold text-secondary">Phase</label>
            <select id="phase-filter" name="phase" class="form-select form-select-sm w-auto">
                <option value="all" @selected($phase === 'all')>All phases</option>
                @foreach ($phases as $p)
                    <option value="{{ $p->phase_id }}" @selected((string) $phase === (string) $p->phase_id)>{{ $p->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-outline-primary btn-sm">Show</button>
        </form>
        @if ($phase !== 'all')
            <a href="{{ route('admin.phases.report', $phase) }}" class="btn btn-outline-primary btn-sm text-nowrap">Phase report</a>
        @endif
        <a href="{{ route('admin.phases.index') }}" class="btn btn-outline-primary btn-sm text-nowrap">Manage phases</a>
    </div>
    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'admin.proposals.index', 'label' => 'Search event proposals', 'placeholder' => 'Event title, applicant, matric number, phase or venue', 'term' => $search, 'keep' => ['status' => $filter, 'phase' => $phase], 'results' => $proposals])

    @if ($proposals->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'admin.proposals.index', 'term' => $search, 'noun' => 'event proposals', 'keep' => ['status' => $filter, 'phase' => $phase]])
    @elseif ($proposals->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No proposals here</h2>
            <p class="text-secondary mb-0">{{ $filter === 'open' ? 'There are no proposals waiting for a decision.' : 'No proposals match this filter.' }}</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Event title</th>
                        <th scope="col">Applicant</th>
                        <th scope="col">Phase</th>
                        <th scope="col">Event date</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($proposals as $proposal)
                        <tr>
                            <td data-label="Event title" class="fw-semibold">
                                {{ $proposal->title }}
                                @if ($proposal->submission_version > 1)
                                    <span class="badge status-badge status-closed ms-1">Resubmission v{{ $proposal->submission_version }}</span>
                                @endif
                            </td>
                            <td data-label="Applicant">{{ $proposal->user->fullName() }}</td>
                            <td data-label="Phase">{{ $proposal->phase->name }}</td>
                            <td data-label="Event date">{{ $proposal->event_date->format('j M Y') }}</td>
                            <td data-label="Submitted">{{ $proposal->last_submitted_at->local()->format('j M Y, g:i A') }}</td>
                            <td data-label="Status">@include('partials.proposal-status', ['status' => $proposal->status])</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('admin.proposals.show', $proposal) }}" class="btn btn-sm {{ $proposal->isReviewable() ? 'btn-primary' : 'btn-outline-primary' }}">
                                    {{ $proposal->isReviewable() ? 'Review' : 'Open' }}<span class="visually-hidden">: {{ $proposal->title }}</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $proposals->links() }}</div>
    @endif
    {{-- "Proposal forms and formats" panel removed from the administrator page (decision 31); still on the student pages. --}}
@endsection
