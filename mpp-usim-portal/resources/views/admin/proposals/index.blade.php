@extends('layouts.app')

@section('title', 'Event proposals')

@section('content')
    <h1 class="h3 page-title mb-1">Event proposals</h1>
    <p class="text-secondary mb-3">Kertas Kerja submitted by students. Proposals waiting for a decision are listed oldest first.</p>

    @php
        $tabs = ['open' => 'Awaiting decision', 'revision_requested' => 'Revision requested', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'];
    @endphp
    <ul class="nav nav-pills mb-3 flex-wrap gap-1" aria-label="Filter by status">
        @foreach ($tabs as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $filter === $key ? 'active' : '' }}" @if ($filter === $key) aria-current="page" @endif
                   href="{{ route('admin.proposals.index', ['status' => $key, 'phase' => $phase]) }}">{{ $label }}</a>
            </li>
        @endforeach
    </ul>

    {{-- Phases (decided by the researcher, 20 Nov 2026): filter, add a phase, open a phase report. --}}
    @php $phaseTabs = ['all' => 'All phases'] + $phases->pluck('name', 'phase_id')->all() + ['none' => 'Not in a phase']; @endphp
    <div class="card card-body py-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small fw-semibold text-secondary me-1" id="phase-filter-label">Phase</span>
            <ul class="nav nav-pills flex-wrap gap-1 me-auto" aria-labelledby="phase-filter-label">
                @foreach ($phaseTabs as $key => $label)
                    <li class="nav-item">
                        <a class="nav-link py-1 {{ (string) $phase === (string) $key ? 'active' : '' }}" @if ((string) $phase === (string) $key) aria-current="page" @endif
                           href="{{ route('admin.proposals.index', ['status' => $filter, 'phase' => $key]) }}">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
            @if (! in_array($phase, ['all', 'none'], true))
                <a href="{{ route('admin.phases.report', $phase) }}" class="btn btn-primary btn-sm">Phase report</a>
            @endif
            <form method="POST" action="{{ route('admin.phases.store') }}" class="d-flex gap-1">
                @csrf
                <label for="new-phase" class="visually-hidden">New phase name</label>
                <input type="text" id="new-phase" name="name" maxlength="100" class="form-control form-control-sm @error('name') is-invalid @enderror" placeholder="{{ \App\Models\ProposalPhase::nextName() }}">
                <button type="submit" class="btn btn-outline-primary btn-sm text-nowrap">Add phase</button>
            </form>
        </div>
        @error('name') <div class="small text-danger mt-1">{{ $message }}</div> @enderror
    </div>

    @if ($proposals->isEmpty())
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
                                    <span class="badge text-bg-light border ms-1">Resubmission v{{ $proposal->submission_version }}</span>
                                @endif
                            </td>
                            <td data-label="Applicant">{{ $proposal->user->fullName() }}</td>
                            <td data-label="Phase">{{ $proposal->phase?->name ?? '—' }}</td>
                            <td data-label="Event date">{{ $proposal->event_date->format('d M Y') }}</td>
                            <td data-label="Submitted">{{ $proposal->last_submitted_at->local()->format('d M Y, g:i A') }}</td>
                            <td data-label="Status">@include('partials.proposal-status', ['status' => $proposal->status])</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('admin.proposals.show', $proposal) }}" class="btn btn-sm {{ $proposal->isReviewable() ? 'btn-primary' : 'btn-outline-primary' }}">
                                    {{ $proposal->isReviewable() ? 'Review' : 'View' }}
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
@endsection
