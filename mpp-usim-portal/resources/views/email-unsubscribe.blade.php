@extends('layouts.auth')

@section('title', 'MPP e-mails')

{{-- Opened from the "Stop these e-mails" link in an MPP e-mail (decision 30). Signed link; no sign-in needed. --}}
@section('content')
    @if ($done)
        <h1 class="h4 mb-3">MPP e-mails turned off</h1>
        <p>You will no longer get the announcements and volunteer programs the MPP e-mails to students.</p>
        <p class="text-secondary small">E-mails about your own proposals, letterhead requests and E-Aduan reports still come. You can turn MPP e-mails back on in Settings at any time.</p>
        <a href="{{ route('login') }}" class="btn btn-outline-primary">Go to the portal</a>
    @else
        <h1 class="h4 mb-3">Stop MPP e-mails?</h1>
        <p>Hello {{ $user->first_name }}. Stop getting the announcements and volunteer programs the MPP e-mails to students?</p>
        <p class="text-secondary small">E-mails about your own proposals, letterhead requests and E-Aduan reports will still come.</p>
        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <button type="submit" class="btn btn-primary">Stop MPP e-mails</button>
        </form>
    @endif
@endsection
