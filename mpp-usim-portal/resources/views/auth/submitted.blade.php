@extends('layouts.auth')

@section('title', 'Registration received')

@section('content')
    <div class="text-center">
        <span class="badge status-badge text-bg-warning mb-3">Pending verification</span>
        <h1 class="h4 page-title">Registration received</h1>
    </div>

    <p>Thank you. Your {{ $role === 'admin' ? 'MPP administrator' : 'student' }} account has been created and is waiting for review.</p>

    <ol class="mb-4">
        <li class="mb-1"><strong>System Owner review</strong> — the System Owner checks your details and approves or rejects the registration.</li>
        <li class="mb-1"><strong>Access is not active yet</strong> — you cannot sign in until the account is approved.</li>
        @if ($role === 'admin')
            <li><strong>Portal ID</strong> — once approved, you will be given a portal ID (for example ADM0001) to sign in with.</li>
        @else
            <li><strong>After approval</strong> — sign in with your matric number and password.</li>
        @endif
    </ol>

    <a href="{{ route('login') }}" class="btn btn-primary w-100">Back to sign in</a>
@endsection
