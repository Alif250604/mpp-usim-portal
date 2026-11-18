@extends('layouts.auth')

@section('title', 'Forgot password')

@section('content')
    <h1 class="h4 page-title mb-1">Forgot your password?</h1>
    <p class="text-secondary mb-4">Enter your matric number or USIM email address. We will e-mail you a link to choose a new password.</p>

    @include('partials.flash')

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label for="login" class="form-label">Matric number or email</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}"
                   class="form-control @error('login') is-invalid @enderror"
                   autocomplete="username" autocapitalize="none" required autofocus
                   aria-describedby="login-help @error('login') login-error @enderror">
            <div id="login-help" class="form-text">The link is sent to the USIM email address of the account.</div>
            @error('login')
                <div id="login-error" class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <button type="submit" class="btn btn-primary w-100" data-loading-text="Sending…">Send reset link</button>
    </form>

    <hr class="my-4">
    <p class="mb-0 text-center"><a href="{{ route('login') }}" class="fw-semibold">Back to sign in</a></p>
@endsection
