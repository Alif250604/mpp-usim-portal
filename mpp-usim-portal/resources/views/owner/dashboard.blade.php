@extends('layouts.app')

@section('title', 'Owner dashboard')

@section('content')
    <h1 class="h3 page-title mb-1">System Owner dashboard</h1>
    <p class="text-secondary mb-4">Account governance: verify registrations, manage account access and review the audit log.</p>

    @php
        $active = fn ($role) => (int) $counts->where('role', $role)->where('status', 'active')->sum('total');
    @endphp

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card stat-card h-100 {{ $pendingCount ? 'border-warning' : '' }}">
                <div class="card-body">
                    <div class="text-secondary">Pending registrations</div>
                    <div class="stat-value">{{ $pendingCount }}</div>
                    <a href="{{ route('owner.verifications.index') }}" class="btn btn-primary mt-2">Verify new users</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <div class="text-secondary">Active accounts</div>
                    <div class="mt-1">Students: <strong>{{ $active('student') }}</strong></div>
                    <div>MPP administrators: <strong>{{ $active('admin') }}</strong></div>
                    <a href="{{ route('owner.users.index') }}" class="btn btn-outline-primary mt-2">Manage users</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <div class="text-secondary">Accountability</div>
                    <p class="mb-1">Every account decision is recorded with who made it and when.</p>
                    <a href="{{ route('audit.index') }}" class="btn btn-outline-primary mt-2">Audit log</a>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Recent account activity</div>
        @if ($recentLogs->isEmpty())
            <div class="card-body text-secondary">No account activity has been recorded yet.</div>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($recentLogs as $log)
                    <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                        <span>
                            <strong>{{ \App\Models\AuditLog::actionLabel($log->action_performed) }}</strong>
                            by {{ $log->user?->fullName() ?? 'System' }}
                        </span>
                        <a href="{{ route('audit.show', $log) }}" class="small">{{ $log->timestamp->local()->format('d M Y, g:i A') }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
