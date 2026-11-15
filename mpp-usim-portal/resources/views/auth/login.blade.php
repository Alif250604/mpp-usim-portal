@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <h1 class="h4 page-title mb-1">Sign in</h1>
    <p class="text-secondary mb-4">Students sign in with their matric number. MPP administrators and the System Owner sign in with their portal ID.</p>

    @include('partials.flash')

    @switch(session('account_status'))
        @case('pending')
            <div class="alert alert-warning" role="alert">
                <strong>Your account is awaiting verification.</strong>
                The System Owner must approve your registration before you can sign in.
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
            <label for="login" class="form-label">Matric number / Portal ID</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}"
                   class="form-control @error('login') is-invalid @enderror"
                   autocomplete="username" autocapitalize="characters" required autofocus
                   aria-describedby="login-help @error('login') login-error @enderror">
            <div id="login-help" class="form-text">For example 1234567, or ADM0001 for administrators.</div>
            @error('login')
                <div id="login-error" class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <div class="mb-4">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password"
                   class="form-control @error('password') is-invalid @enderror"
                   autocomplete="current-password" required
                   @error('password') aria-describedby="password-error" @enderror>
            @error('password')
                <div id="password-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <button type="submit" class="btn btn-primary w-100" data-loading-text="Signing in…">Sign in</button>
    </form>

    <hr class="my-4">
    <p class="mb-0 text-center">
        New to the portal?
        <a href="{{ route('register') }}" class="fw-semibold">Register an account</a>
    </p>
@endsection
