@extends('layouts.app')

@section('title', 'Account settings')

@section('content')
    <h1 class="h3 page-title mb-4">Account settings</h1>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Your account</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Name</dt>
                        <dd class="col-sm-8">{{ $user->fullName() }}</dd>
                        <dt class="col-sm-4">Account type</dt>
                        <dd class="col-sm-8">{{ \App\Models\User::roleLabel($user->role) }}</dd>
                        @if ($user->matric_no)
                            <dt class="col-sm-4">Matric number</dt>
                            <dd class="col-sm-8">{{ $user->matric_no }}</dd>
                        @endif
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8 text-break">{{ $user->email }}</dd>
                        <dt class="col-sm-4">Member since</dt>
                        <dd class="col-sm-8 mb-0">{{ $user->created_at->local()->format('d M Y') }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">Password</div>
                <div class="card-body">
                    <p class="mb-0">To change your password, sign out and use <strong>Forgot password?</strong> on the sign-in page. A link is sent to your USIM email.</p>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            @if ($user->role === \App\Models\User::ROLE_STUDENT)
                <div class="card border-danger">
                    <div class="card-header text-danger fw-semibold">Delete my account</div>
                    <div class="card-body">
                        <p>Deleting your account:</p>
                        <ul>
                            <li>stops you signing in, straight away and on every device;</li>
                            <li>removes your name, matric number and email from the portal;</li>
                            <li>cancels your upcoming volunteer registrations, so the places go to others.</li>
                        </ul>
                        <p>
                            The MPP must keep its records, so proposals, letterhead requests, E-Aduan reports and their history
                            <strong>stay in the portal without your details</strong>, shown as "Deleted student".
                            You can register again later with the same matric number and email, but you will start with a new, empty account.
                        </p>

                        @php $openTotal = array_sum($openItems ?? []); @endphp
                        @if ($openTotal > 0)
                            <div class="alert alert-warning" role="status">
                                <strong>You still have work in progress:</strong>
                                <ul class="mb-0 mt-1">
                                    @if ($openItems['proposals']) <li>{{ $openItems['proposals'] }} event {{ Str::plural('proposal', $openItems['proposals']) }} not yet decided</li> @endif
                                    @if ($openItems['letterheads']) <li>{{ $openItems['letterheads'] }} letterhead {{ Str::plural('request', $openItems['letterheads']) }} waiting to be processed</li> @endif
                                    @if ($openItems['reports']) <li>{{ $openItems['reports'] }} open E-Aduan {{ Str::plural('report', $openItems['reports']) }}</li> @endif
                                    @if ($openItems['volunteer']) <li>{{ $openItems['volunteer'] }} upcoming volunteer {{ Str::plural('registration', $openItems['volunteer']) }} (will be cancelled)</li> @endif
                                </ul>
                                <span class="d-block mt-1 small">You can still delete your account; the MPP will see these without your details and cannot contact you about them.</span>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('account.destroy') }}" novalidate>
                            @csrf
                            <div class="mb-3">
                                <label for="password" class="form-label">Enter your password to confirm</label>
                                <input type="password" id="password" name="password"
                                       class="form-control @error('password') is-invalid @enderror"
                                       autocomplete="current-password" required
                                       @error('password') aria-describedby="password-error" @enderror>
                                @error('password')
                                    <div id="password-error" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="form-check mb-3">
                                <input class="form-check-input @error('confirm_delete') is-invalid @enderror" type="checkbox" value="1"
                                       id="confirm_delete" name="confirm_delete"
                                       @error('confirm_delete') aria-describedby="confirm-error" @enderror>
                                <label class="form-check-label" for="confirm_delete">I understand that this cannot be undone.</label>
                                @error('confirm_delete')
                                    <div id="confirm-error" class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-danger w-100"
                                    data-confirm="Delete your account now? You will be signed out and this cannot be undone."
                                    data-loading-text="Deleting…">Delete my account</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-header">Closing this account</div>
                    <div class="card-body">
                        <p class="mb-0">
                            @if ($user->role === \App\Models\User::ROLE_OWNER)
                                The System Owner account cannot be closed from the portal; it is managed on the server.
                            @else
                                MPP Administrator accounts are managed by the System Owner. Ask the System Owner if this account should be suspended.
                            @endif
                        </p>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
