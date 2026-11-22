@extends('layouts.app')

@section('title', 'Registration review')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('owner.verifications.index') }}">Verify new users</a></li>
            <li class="breadcrumb-item active" aria-current="page">Registration review</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
        <h1 class="h3 page-title mb-0">Registration review</h1>
        @include('partials.status-badge', ['status' => $user->status])
    </div>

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
            <div class="card">
                <div class="card-header">Decision</div>
                <div class="card-body">
                    <p class="text-secondary">
                        Approving gives this person access as <strong>{{ \App\Models\User::roleLabel($user->role) }}</strong>.
                        Rejecting blocks sign-in. The decision is recorded in the audit log.
                    </p>

                    <form method="POST" action="{{ route('owner.verifications.decide', $user) }}">
                        @csrf
                        <fieldset class="mb-3">
                            <legend class="visually-hidden">Approve or reject</legend>
                            <div class="form-check mb-2">
                                <input class="form-check-input @error('decision') is-invalid @enderror" type="radio" name="decision" id="decision_approve" value="approve" @checked(old('decision') === 'approve')>
                                <label class="form-check-label" for="decision_approve">Approve account</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input @error('decision') is-invalid @enderror" type="radio" name="decision" id="decision_reject" value="reject" @checked(old('decision') === 'reject')>
                                <label class="form-check-label" for="decision_reject">Reject registration</label>
                            </div>
                            @error('decision') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </fieldset>
                        <button type="submit" class="btn btn-primary w-100" data-loading-text="Saving decision…">Confirm decision</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
