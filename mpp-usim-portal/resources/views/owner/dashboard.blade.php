@extends('layouts.app')

@section('title', 'Owner dashboard')

@section('content')
    @include('partials.dash-hero', ['title' => 'System Owner dashboard', 'lead' => 'Account governance: verify registrations, manage account access and review the audit log.'])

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

        // Decision 36 (26 Nov 2026): four account metrics, the only records the System Owner governs. Each opens the
        // owner list with exactly the filter the number counts, so the list's total matches the number.
        $tiles = [
            ['icon' => 'user-check', 'label' => 'Pending registrations', 'value' => $pendingCount, 'note' => 'waiting for your decision',
                'action' => 'Verify new users', 'route' => 'owner.verifications.index', 'waiting' => $pendingCount > 0],
            ['icon' => 'users', 'label' => 'Active students', 'value' => $students, 'note' => 'student accounts that can sign in',
                'action' => 'View active students', 'route' => 'owner.users.index', 'href' => route('owner.users.index', ['role' => 'student', 'status' => 'active']), 'waiting' => false],
            ['icon' => 'dashboard', 'label' => 'Active MPP administrators', 'value' => $admins, 'note' => 'administrator accounts that can sign in',
                'action' => 'View administrators', 'route' => 'owner.users.index', 'href' => route('owner.users.index', ['role' => 'admin', 'status' => 'active']), 'waiting' => false],
            ['icon' => 'audit', 'label' => 'Suspended accounts', 'value' => $suspendedCount, 'note' => 'cannot sign in until reactivated',
                'action' => 'View suspended accounts', 'route' => 'owner.users.index', 'href' => route('owner.users.index', ['status' => 'suspended']), 'waiting' => false],
        ];
    @endphp

    <h2 class="h5 mb-3">Account overview</h2>
    <div class="row g-3 mb-4 owner-metrics">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile, 'cols' => 'col-sm-6 col-xl-3'])
        @endforeach
    </div>

    {{-- The records behind the main metric, in the verification list's order (oldest first). --}}
    <section class="card dash-panel mb-4" aria-labelledby="pending-title">
        @include('partials.panel-head', ['id' => 'pending-title', 'title' => 'Registrations waiting longest', 'icon' => 'user-check',
            'all' => $pendingCount > 0 ? ['All '.$pendingCount.' pending', route('owner.verifications.index'), 'registrations'] : null])
        <div class="card-body">
            @if ($pendingList->isEmpty())
                @include('partials.panel-empty', ['compact' => true, 'text' => 'No registrations awaiting your decision.', 'link' => ['Manage users', route('owner.users.index')]])
            @else
                <ul class="list-unstyled mb-0 action-list">
                    @foreach ($pendingList as $u)
                        @include('partials.action-row', ['row' => [
                            'icon' => 'user-check', 'type' => \App\Models\User::roleLabel($u->role).' registration · '.$u->loginIdentifier(),
                            'title' => $u->fullName(), 'url' => route('owner.verifications.show', $u),
                            'meta' => 'Registered '.$u->created_at->local()->format('j M Y, g:i A').' ('.$u->created_at->diffForHumans().')'
                                .($u->email_verified_at ? '' : ' · e-mail not yet confirmed'),
                            'badge' => ['Pending', 'status-action'],
                            'action' => ['Review registration', route('owner.verifications.show', $u)],
                        ]])
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="card dash-panel" aria-labelledby="activity-title">
        @include('partials.panel-head', ['id' => 'activity-title', 'title' => 'Recent account activity', 'icon' => 'audit', 'all' => ['View audit log', route('audit.index', ['area' => 'user'])]])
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
    </section>
@endsection
