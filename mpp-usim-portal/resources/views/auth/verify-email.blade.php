@extends('layouts.auth')

@section('title', 'Confirm your e-mail')

@section('content')
    <div class="text-center">
        <span class="badge status-badge text-bg-warning mb-3">E-mail not confirmed yet</span>
        <h1 class="h4 page-title">Check your e-mail</h1>
    </div>

    @include('partials.flash')
    @error('link')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror

    <p>We sent a confirmation link to <strong class="text-break">{{ $email }}</strong>. Open it to start using the MPP USIM Portal.</p>

    <ol class="mb-4">
        <li class="mb-1">Open your USIM mailbox and look for <strong>"MPP USIM Portal: confirm your e-mail address"</strong>. Check the junk folder too.</li>
        <li class="mb-1">Select <strong>Confirm my e-mail</strong>. The link works for 24 hours.</li>
        <li>Come back here, or sign in again, and the portal opens.</li>
    </ol>

    <form method="POST" action="{{ route('verification.resend') }}" class="mb-2">
        @csrf
        <button type="submit" class="btn btn-primary w-100" data-loading-text="Sending…">Send the link again</button>
    </form>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary w-100">Sign out</button>
    </form>
@endsection
