@extends('layouts.app')

@section('title', 'Manage users')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'users', 'size' => 22])</span>Manage users</h1>
    <p class="text-secondary mb-4">Find an account to check its role and access status.</p>
    @if (($filters['q'] ?? null) || ($filters['role'] ?? null) || ($filters['status'] ?? null))
        <p class="small mb-2" role="status">{{ $users->total() }} {{ $users->total() === 1 ? 'account matches' : 'accounts match' }} these filters.</p>
    @endif

    <form method="GET" action="{{ route('owner.users.index') }}" class="card card-body mb-3" role="search" aria-label="Search users">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label">Search users</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control"
                       placeholder="Name, email or matric number" maxlength="{{ \App\Support\ListSearch::MAX }}">
            </div>
            <div class="col-6 col-md-2">
                <label for="role" class="form-label">Role</label>
                <select id="role" name="role" class="form-select">
                    <option value="">All roles</option>
                    @foreach (\App\Models\User::ROLES as $role)
                        <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ \App\Models\User::roleLabel($role) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (\App\Models\User::STATUSES as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ \App\Models\User::statusLabel($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Apply</button>
                <a href="{{ route('owner.users.index') }}" class="btn btn-outline-secondary flex-fill">Clear</a>
            </div>
        </div>
    </form>

    @if ($users->isEmpty() && ($filters['q'] ?? '') !== '')
        @include('partials.search-empty', ['route' => 'owner.users.index', 'term' => $filters['q'], 'noun' => 'accounts', 'keep' => ['role' => $filters['role'] ?? null, 'status' => $filters['status'] ?? null]])
    @elseif ($users->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No accounts found</h2>
            <p class="text-secondary mb-0">Try a different filter, or <a href="{{ route('owner.users.index') }}">clear the filters</a>.</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Sign-in ID</th>
                        <th scope="col">Role</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td data-label="Name">
                                <span class="fw-semibold">{{ $user->fullName() }}</span>
                                <span class="d-block small text-secondary text-break">{{ $user->email }}</span>
                            </td>
                            <td data-label="Sign-in ID">{{ $user->loginIdentifier() ?? 'Not assigned' }}</td>
                            <td data-label="Role">{{ \App\Models\User::roleLabel($user->role) }}</td>
                            <td data-label="Status">@include('partials.status-badge', ['status' => $user->status])
                                @if ($user->isClosedByHolder())<span class="badge status-badge status-closed ms-1">Deleted by student</span>@endif
                                @if ($user->isLockedOut())<span class="badge status-badge status-action ms-1">Locked</span>@endif
                            </td>
                            <td class="cell-actions text-end">
                                @if ($user->status === 'pending')
                                    <a href="{{ route('owner.verifications.show', $user) }}" class="btn btn-primary btn-sm">Review<span class="visually-hidden">: {{ $user->fullName() }}</span></a>
                                @else
                                    <a href="{{ route('owner.users.show', $user) }}" class="btn btn-outline-primary btn-sm">Manage account<span class="visually-hidden">: {{ $user->fullName() }}</span></a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $users->links() }}</div>
    @endif
@endsection
