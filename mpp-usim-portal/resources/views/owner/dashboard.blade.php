@extends('layouts.app')

@section('title', 'Owner dashboard')

@section('content')
    @include('partials.mpp-banner')
    <h1 class="h3 page-title mb-1">System Owner dashboard</h1>
    <p class="text-secondary mb-4">Account governance: verify registrations, manage account access and review the audit log.</p>

    {{-- Verification comes first when anyone is waiting (UI pass, 24 Nov 2026). --}}
    @if ($pendingCount > 0)
        <section class="card verify-callout mb-4" aria-labelledby="verify-callout-title">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <span class="page-icon flex-none" aria-hidden="true">@include('partials.icon', ['name' => 'user-check', 'size' => 22])</span>
                <div class="flex-grow-1">
                    <h2 class="h5 mb-1" id="verify-callout-title">{{ $pendingCount }} {{ $pendingCount === 1 ? 'registration is' : 'registrations are' }} waiting for your decision</h2>
                    <p class="mb-0 text-secondary">The oldest was submitted {{ $oldestPending->created_at->local()->format('j M Y, g:i A') }} ({{ $oldestPending->created_at->diffForHumans() }}).</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('owner.verifications.show', $oldestPending) }}" class="btn btn-primary">Review the oldest</a>
                    @if ($pendingCount > 1)
                        <a href="{{ route('owner.verifications.index') }}" class="btn btn-outline-primary">See all {{ $pendingCount }}</a>
                    @endif
                </div>
            </div>
        </section>
    @endif

    @php
        $active = fn ($role) => (int) $counts->where('role', $role)->where('status', 'active')->sum('total');
        $students = $active('student');
        $admins = $active('admin');

        // The same cards as the student home and the MPP dashboard (22 Nov 2026): the number leads; a gold edge marks waiting work.
        $tiles = [
            ['icon' => 'user-check', 'label' => 'Pending registrations', 'value' => $pendingCount, 'note' => 'waiting for your decision',
                'action' => 'Verify new users', 'route' => 'owner.verifications.index', 'waiting' => $pendingCount > 0],
            ['icon' => 'users', 'label' => 'Active accounts', 'value' => $students + $admins,
                'note' => $students.' '.($students === 1 ? 'student' : 'students').' · '.$admins.' MPP '.($admins === 1 ? 'administrator' : 'administrators'),
                'action' => 'Manage users', 'route' => 'owner.users.index', 'waiting' => false],
            ['icon' => 'audit', 'label' => 'Audit log', 'value' => null, 'note' => 'Every account decision, with who made it and when',
                'action' => 'View audit log', 'route' => 'audit.index', 'waiting' => false],
        ];
    @endphp

    <div class="row g-3 mb-4">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile])
        @endforeach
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
                        <a href="{{ route('audit.show', $log) }}" class="small">{{ $log->timestamp->local()->format('j M Y, g:i A') }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
