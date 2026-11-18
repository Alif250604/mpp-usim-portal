@extends('layouts.auth')

@section('title', 'Choose a new password')

@section('content')
    <h1 class="h4 page-title mb-1">Choose a new password</h1>
    <p class="text-secondary mb-4">Confirm which account this is, then choose a new password. Every device signed in to this account will be signed out.</p>

    @include('partials.flash')

    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3">
            <label for="login" class="form-label">Matric number or email</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}"
                   class="form-control @error('login') is-invalid @enderror"
                   autocomplete="username" autocapitalize="none" required autofocus
                   @error('login') aria-describedby="login-error" @enderror>
            @error('login')
                <div id="login-error" class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <input type="password" id="password" name="password"
                   class="form-control @error('password') is-invalid @enderror"
                   autocomplete="new-password" required
                   aria-describedby="password-help @error('password') password-error @enderror">
            <div id="password-help" class="form-text">At least 8 characters, with letters and numbers.</div>
            @error('password')
                <div id="password-error" class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Type the new password again</label>
            <input type="password" id="password_confirmation" name="password_confirmation"
                   class="form-control" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary w-100" data-loading-text="Saving…">Save new password</button>
    </form>

    <hr class="my-4">
    <p class="mb-0 text-center">
        Link expired? <a href="{{ route('password.request') }}" class="fw-semibold">Ask for a new one</a>
    </p>
@endsection
