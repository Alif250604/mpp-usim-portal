@extends('layouts.app')

@section('title', 'Registration review')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('owner.verifications.index') }}">Verify new users</a></li>
            <li class="breadcrumb-item active" aria-current="page">Registration review</li>
        </ol>
    </nav>

    @include('partials.detail-head', [
        'title' => $user->fullName(),
        'badges' => ['partials.status-badge' => ['status' => $user->status]],
        'next' => $user->hasVerifiedEmail() ? 'Approve or reject this registration' : 'Wait for the e-mail to be confirmed, or reject the registration',
        'nextTarget' => 'decision-panel',
        'back' => route('owner.verifications.index'),
        'backLabel' => 'Back to registrations',
    ])

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">Submitted identity details</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Name</dt>
                        <dd class="col-sm-8">{{ $user->fullName() }}</dd>
                        <dt class="col-sm-4">Requested role</dt>
                        <dd class="col-sm-8"><strong>{{ \App\Models\User::roleLabel($user->role) }}</strong></dd>
                        <dt class="col-sm-4">Matric number</dt>
                        <dd class="col-sm-8">{{ $user->matric_no ?? 'Not provided' }}</dd>
                        <dt class="col-sm-4">Faculty</dt>
                        <dd class="col-sm-8">{{ $user->facultyName() ?? 'Not provided' }}</dd>
                        <dt class="col-sm-4">Phone number</dt>
                        <dd class="col-sm-8">{{ $user->phoneForDisplay() ?? 'Not provided' }}</dd>
                        <dt class="col-sm-4">Profile picture</dt>
                        <dd class="col-sm-8">@include('partials.avatar', ['person' => $user, 'size' => 56])</dd>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8 text-break">{{ $user->email }}</dd>
                        <dt class="col-sm-4">E-mail confirmed</dt>
                        <dd class="col-sm-8">
                            @if ($user->hasVerifiedEmail())
                                <span class="badge status-badge status-done">Yes</span> {{ $user->email_verified_at->local()->format('j M Y, g:i A') }}
                            @else
                                <span class="badge status-badge status-action">Not yet</span>
                                <span class="d-block small text-secondary mt-1">The account can be approved only after the person opens the link sent to this address.</span>
                            @endif
                        </dd>
                        <dt class="col-sm-4">Registered</dt>
                        <dd class="col-sm-8 mb-0">{{ $user->created_at->local()->format('j M Y, g:i A') }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card scroll-target" id="decision-panel">
                <div class="card-header">Decision</div>
                <div class="card-body">
                    <p class="text-secondary">
                        Approving gives this person access as <strong>{{ \App\Models\User::roleLabel($user->role) }}</strong>.
                        Rejecting blocks sign-in. The decision is recorded in the audit log.
                    </p>

                    {{-- Two named actions, each confirmed in the portal's dialog (UI pass, 24 Nov 2026). --}}
                    @error('decision') <div class="alert alert-danger py-2" role="alert">{{ $message }}</div> @enderror
                    <form method="POST" action="{{ route('owner.verifications.decide', $user) }}" class="d-grid gap-2">
                        @csrf
                        <button type="submit" name="decision" value="approve" class="btn btn-primary"
                                @unless ($user->hasVerifiedEmail()) disabled aria-describedby="approve-help" @endunless
                                data-loading-text="Approving…"
                                data-confirm="Approve {{ $user->fullName() }} as {{ $user::roleLabel($user->role) }}? They can sign in straight away."
                                data-confirm-title="Approve account" data-confirm-ok="Approve account" data-confirm-cancel="Go back">Approve account</button>
                        @unless ($user->hasVerifiedEmail())
                            <p id="approve-help" class="small text-secondary mb-1">Approve becomes available once the e-mail address is confirmed.</p>
                        @endunless
                        <button type="submit" name="decision" value="reject" class="btn btn-outline-danger"
                                data-loading-text="Rejecting…"
                                data-confirm="Reject the registration of {{ $user->fullName() }}? They will not be able to sign in."
                                data-confirm-title="Reject registration" data-confirm-ok="Reject registration" data-confirm-cancel="Go back" data-confirm-danger>Reject registration</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
