@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <h1 class="h4 page-title mb-1">Sign in</h1>
    <p class="text-secondary mb-4">Sign in with your matric number or your USIM email address.</p>

    @include('partials.flash')

    @switch(session('account_status'))
        @case('pending')
            <div class="alert alert-warning" role="alert">
                <strong>Your account is awaiting verification.</strong>
                The System Owner must approve your registration before you can sign in.
                Confirm your e-mail address first: the request can only be approved after that.
                <a href="{{ route('verification.resend-form') }}">Need a new confirmation link?</a>
            </div>
            @break
        @case('rejected')
            <div class="alert alert-danger" role="alert">
                <strong>Your registration was not approved.</strong>
                Contact the MPP office if you believe this is a mistake.
            </div>
            @break
        @case('suspended')
            <div class="alert alert-danger" role="alert">
                <strong>Your account has been suspended.</strong>
                Contact the MPP office to restore access.
            </div>
            @break
    @endswitch

    <form method="POST" action="{{ route('login.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="login" class="form-label">Matric number or email</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}"
                   class="form-control @error('login') is-invalid @enderror"
                   autocomplete="username" autocapitalize="none" required autofocus
                   aria-describedby="login-help @error('login') login-error @enderror">
            <div id="login-help" class="form-text">For example 1234567 or name@raudah.usim.edu.my. Administrators without a matric number use their email.</div>
            @error('login')
                <div id="login-error" class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <div class="mb-4">
            <div class="d-flex justify-content-between align-items-baseline">
                <label for="password" class="form-label">Password</label>
                <a href="{{ route('password.request') }}" class="small">Forgot password?</a>
            </div>
            <input type="password" id="password" name="password"
                   class="form-control @error('password') is-invalid @enderror"
                   autocomplete="current-password" required
                   @error('password') aria-describedby="password-error" @enderror>
            @error('password')
                <div id="password-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
            <div class="form-text">After 3 wrong passwords the account is locked until its password is reset.</div>
        </div>
        <button type="submit" class="btn btn-primary w-100" data-loading-text="Signing in…">Sign in</button>
    </form>

    <hr class="my-4">
    <p class="mb-0 text-center">
        New to the portal?
        <a href="{{ route('register') }}" class="fw-semibold">Register an account</a>
    </p>
    <p class="mb-0 mt-2 text-center small">
        <a href="{{ route('verification.resend-form') }}">Did not get the confirmation e-mail?</a>
    </p>
@endsection
