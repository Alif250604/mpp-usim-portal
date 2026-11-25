@extends('layouts.app')

@section('title', 'Audit log')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'audit', 'size' => 22])</span>Audit log</h1>
    <p class="text-secondary mb-4">Recorded actions with the user responsible and the time. Passwords and other secrets are never recorded.</p>

    <form method="GET" action="{{ route('audit.index') }}" class="card card-body mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="area" class="form-label">Area</label>
                <select id="area" name="area" class="form-select">
                    <option value="">All areas</option>
                    @foreach ($areas as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['area'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="action" class="form-label">Action</label>
                <select id="action" name="action" class="form-select">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ \App\Models\AuditLog::actionLabel($action) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                @if ($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
                <button type="submit" class="btn btn-primary flex-fill">Filter</button>
                <a href="{{ route('audit.index') }}" class="btn btn-outline-secondary flex-fill">Clear</a>
            </div>
        </div>
    </form>

    @if ($search === '' && (($filters['area'] ?? null) || ($filters['action'] ?? null)))
        <p class="small mb-2" role="status">{{ $logs->total() }} {{ $logs->total() === 1 ? 'entry matches' : 'entries match' }} these filters.</p>
    @endif

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'audit.index', 'label' => 'Search the audit log', 'placeholder' => 'Action, user, area or record number', 'term' => $search, 'keep' => ['area' => $filters['area'] ?? null, 'action' => $filters['action'] ?? null], 'results' => $logs])

    @if ($logs->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'audit.index', 'term' => $search, 'noun' => 'audit log entries', 'keep' => ['area' => $filters['area'] ?? null, 'action' => $filters['action'] ?? null]])
    @elseif ($logs->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No entries</h2>
            <p class="text-secondary mb-0">No recorded actions match this filter.</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Date and time</th>
                        <th scope="col">Action</th>
                        <th scope="col">User responsible</th>
                        <th scope="col">Target</th>
                        <th scope="col"><span class="visually-hidden">Details</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            {{-- Easier to scan (UI pass, 24 Nov 2026): the date leads with the time beneath; the action stands out;
                                 the role sits under the name. --}}
                            <td data-label="Date and time" class="text-nowrap">
                                <span class="d-block">{{ $log->timestamp->local()->format('j M Y') }}</span>
                                <span class="small text-secondary">{{ $log->timestamp->local()->format('g:i A') }}</span>
                            </td>
                            <td data-label="Action" class="fw-semibold">{{ \App\Models\AuditLog::actionLabel($log->action_performed) }}</td>
                            <td data-label="User responsible">
                                {{ $log->user?->fullName() ?? 'System' }}
                                @if ($log->user)<span class="d-block small text-secondary">{{ $log->user::roleLabel($log->user->role) }}</span>@endif
                            </td>
                            <td data-label="Target">{{ $log->target_entity ? ($areas[$log->target_entity] ?? $log->target_entity).' #'.$log->target_id : '—' }}</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('audit.show', $log) }}" class="btn btn-outline-primary btn-sm">View entry<span class="visually-hidden"> {{ $log->log_id }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $logs->links() }}</div>
    @endif
@endsection
