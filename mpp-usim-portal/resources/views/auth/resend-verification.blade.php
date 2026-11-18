@extends('layouts.auth')

@section('title', 'New confirmation link')

@section('content')
    <h1 class="h4 page-title mb-1">Get a new confirmation link</h1>
    <p class="text-secondary mb-4">Enter the matric number or USIM email address you registered with. If the account is still waiting for e-mail confirmation, we will send a new link.</p>

    @include('partials.flash')
    @error('link')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('verification.resend') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label for="login" class="form-label">Matric number or email</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}"
                   class="form-control @error('login') is-invalid @enderror"
                   autocomplete="username" autocapitalize="none" required autofocus
                   @error('login') aria-describedby="login-error" @enderror>
            @error('login')
                <div id="login-error" class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <button type="submit" class="btn btn-primary w-100" data-loading-text="Sending…">Send a new link</button>
    </form>

    <hr class="my-4">
    <p class="mb-0 text-center"><a href="{{ route('login') }}" class="fw-semibold">Back to sign in</a></p>
@endsection
