@extends('layouts.app')

@section('title', 'Verify new users')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'user-check', 'size' => 22])</span>Verify new users</h1>
    <p class="text-secondary mb-4">Registrations awaiting verification, oldest first. Review each one before approving or rejecting it.</p>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'owner.verifications.index', 'label' => 'Search pending registrations', 'placeholder' => 'Name, matric number or email', 'term' => $search, 'keep' => [], 'results' => $pending])

    @if ($pending->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'owner.verifications.index', 'term' => $search, 'noun' => 'pending registrations', 'keep' => []])
    @elseif ($pending->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <h2 class="h5">No pending registrations</h2>
                <p class="text-secondary mb-3">There are no accounts waiting for verification right now.</p>
                <a href="{{ route('owner.users.index') }}" class="btn btn-outline-primary">Manage existing users</a>
            </div>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Matric number</th>
                        <th scope="col">Email</th>
                        <th scope="col">Requested role</th>
                        <th scope="col">Registered</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($pending as $user)
                        <tr>
                            <td data-label="Name" class="fw-semibold">{{ $user->fullName() }}</td>
                            <td data-label="Matric number">{{ $user->matric_no ?? '—' }}</td>
                            <td data-label="Email" class="text-break">{{ $user->email }}
                                @unless ($user->hasVerifiedEmail())<span class="badge status-badge status-action ms-1">Not confirmed</span>@endunless
                            </td>
                            <td data-label="Requested role">{{ \App\Models\User::roleLabel($user->role) }}</td>
                            <td data-label="Registered">{{ $user->created_at->local()->format('j M Y, g:i A') }}</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('owner.verifications.show', $user) }}" class="btn btn-primary btn-sm">Review<span class="visually-hidden">: {{ $user->fullName() }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $pending->links() }}</div>
    @endif
@endsection
