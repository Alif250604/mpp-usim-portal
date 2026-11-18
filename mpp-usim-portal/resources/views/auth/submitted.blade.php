@extends('layouts.auth')

@section('title', 'Registration received')

@section('content')
    <div class="text-center">
        <span class="badge status-badge text-bg-warning mb-3">Pending verification</span>
        <h1 class="h4 page-title">Registration received</h1>
    </div>

    <p>Thank you. Your {{ $role === 'admin' ? 'MPP administrator' : 'student' }} account request has been created.</p>

    <ol class="mb-4">
        <li class="mb-1"><strong>Confirm your e-mail</strong> — open the link we sent to your USIM email address (check the junk folder too). The link works for 24 hours.</li>
        <li class="mb-1"><strong>System Owner review</strong> — after you confirm, the System Owner checks your details and approves or rejects the request.</li>
        <li class="mb-1"><strong>Access is not active yet</strong> — you cannot sign in until the account is approved.</li>
        @if ($role === 'admin')
            <li><strong>After approval</strong> — sign in with your USIM email address and password.</li>
        @else
            <li><strong>After approval</strong> — sign in with your matric number and password.</li>
        @endif
    </ol>

    <a href="{{ route('login') }}" class="btn btn-primary w-100 mb-2">Back to sign in</a>
    <a href="{{ route('verification.resend-form') }}" class="btn btn-outline-secondary w-100">Did not get the e-mail?</a>
@endsection
