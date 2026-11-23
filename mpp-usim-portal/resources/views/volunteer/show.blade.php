@extends('layouts.app')

@section('title', $program->title)

@php
    $isRegistered = $registration && in_array($registration->status->value, ['registered', 'attended'], true);
@endphp

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('volunteer.index', ['view' => $isRegistered ? 'mine' : 'open']) }}">{{ $isRegistered ? 'My registrations' : 'Volunteer programs' }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($program->title, 60) }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
        <h1 class="h3 page-title mb-0">{{ $program->title }}</h1>
        @if ($isRegistered)
            <span class="badge status-badge status-done d-inline-flex align-items-center gap-1">@include('partials.icon', ['name' => 'check', 'size' => 14]){{ $registration->status->value === 'attended' ? 'You attended' : "You're registered" }}</span>
        @else
            @include('partials.program-availability', ['availability' => $availability])
        @endif
    </div>

    @if ($isRegistered)
        {{-- What a registered volunteer needs first: when, where and what to do (UI pass, 24 Nov 2026). --}}
        <section class="card duty-card mb-4" aria-labelledby="duty-heading">
            <div class="card-body">
                <h2 class="h5 mb-3" id="duty-heading">Your duty</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-3">Date</dt>
                    <dd class="col-sm-9">{{ $program->event_date->format('l, j M Y') }}</dd>
                    <dt class="col-sm-3">Venue</dt>
                    <dd class="col-sm-9">{{ $program->venue }}</dd>
                    <dt class="col-sm-3">Attendance</dt>
                    <dd class="col-sm-9 mb-0">
                        @if ($program->registered_message)
                            <span class="text-pre-line">{{ $program->registered_message }}</span>
                        @else
                            <span class="text-secondary">The MPP has not added instructions yet. You will be notified when they do.</span>
                        @endif
                        @if ($program->group_link)
                            <div class="mt-2"><a href="{{ $program->group_link }}" class="btn btn-success" target="_blank" rel="noopener noreferrer">Join the WhatsApp group<span class="visually-hidden"> (opens WhatsApp)</span></a></div>
                        @endif
                    </dd>
                </dl>
            </div>
        </section>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            @if ($program->poster_attachment_id)
                <div class="mb-4">
                    @include('partials.poster', ['attachmentId' => $program->poster_attachment_id, 'alt' => 'Poster: '.$program->title])
                </div>
            @endif
            <div class="card mb-4">
                <div class="card-header">Program description and duties</div>
                <div class="card-body text-pre-line">{{ $program->description }}</div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-4">
                <div class="card-header">Schedule and capacity</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Venue</dt>
                        <dd class="col-7">{{ $program->venue }}</dd>
                        <dt class="col-5">Event date</dt>
                        <dd class="col-7">{{ $program->event_date->format('j M Y') }}</dd>
                        <dt class="col-5">Register by</dt>
                        <dd class="col-7">{{ $program->deadline->format('j M Y') }} <span class="small text-secondary d-block">(until 11:59 PM Malaysia time)</span></dd>
                        <dt class="col-5">Places</dt>
                        <dd class="col-7 mb-0">{{ $program->placesLeft($taken) }} left of {{ $program->slots }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    @if ($isRegistered)
                        {{-- VOL-04: the place is recorded; no second Register action. --}}
                        {{-- The MPP message and group link are in "Your duty" above, shown only to registered volunteers (17 Nov 2026). --}}
                        <div class="alert alert-success mb-3" role="status">
                            <strong>Your place is confirmed.</strong>
                            Registered on {{ $registration->registered_at->local()->format('j M Y, g:i A') }}.
                            <span class="d-block small mt-1">If the MPP closes registration, places already confirmed stay valid.</span>
                        </div>
                        @if ($registration->status === \App\Enums\RegistrationStatus::Registered && $program->status !== \App\Enums\ProgramStatus::Completed && ! $program->eventDateReached())
                            <form method="POST" action="{{ route('volunteer.cancel', $program) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger w-100" data-loading-text="Cancelling…"
                                        data-confirm="Cancel your registration? Your place will be released to other students." data-confirm-title="Cancel registration" data-confirm-ok="Cancel my registration" data-confirm-cancel="Keep my place" data-confirm-danger>Cancel my registration</button>
                            </form>
                            <p class="small text-secondary mt-2 mb-0">You can cancel until the day before the event.{{ $availability === 'open' ? ' You can register again while registration is open and places remain.' : '' }}</p>
                        @endif
                    @elseif ($availability === 'open')
                        @if ($registration && $registration->status === \App\Enums\RegistrationStatus::Cancelled)
                            <div class="alert alert-secondary" role="status">You cancelled your registration on {{ $registration->updated_at->local()->format('j M Y, g:i A') }}. You can register again below.</div>
                        @endif
                        <dl class="small border rounded p-2 mb-3 volunteer-registrant">
                            <dt>You are registering as</dt>
                            <dd class="mb-1">{{ auth()->user()->fullName() }} · {{ auth()->user()->matric_no }}</dd>
                            <dt>Faculty</dt>
                            <dd class="mb-1">{{ auth()->user()->facultyName() }}</dd>
                            <dt>Phone number</dt>
                            <dd class="mb-1">{{ auth()->user()->phoneForDisplay() }}</dd>
                            <dd class="mb-0"><a href="{{ route('account.settings') }}">Wrong? Edit your profile</a></dd>
                        </dl>
                        <p class="small text-secondary">By registering you commit to the duties described. Places are confirmed only when your registration is saved. The MPP sees your name, matric number, faculty, email, phone number and picture.</p>
                        <form method="POST" action="{{ route('volunteer.register', $program) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary w-100" data-loading-text="Registering…">Register as a volunteer</button>
                        </form>
                    @else
                        {{-- VOL-06: explain why registration is unavailable. --}}
                        @if ($registration && $registration->status === \App\Enums\RegistrationStatus::Cancelled)
                            <p class="small text-secondary">You cancelled your registration on {{ $registration->updated_at->local()->format('j M Y, g:i A') }}.</p>
                        @endif
                        <div class="alert alert-secondary mb-2">
                            @switch($availability)
                                @case('full') <strong>This program is full.</strong> All {{ $program->slots }} {{ \Illuminate\Support\Str::plural('place', $program->slots) }} {{ $program->slots === 1 ? 'has' : 'have' }} been taken. @break
                                @case('deadline_passed') <strong>Registration has closed.</strong> The deadline was {{ $program->deadline->format('j M Y') }}. @break
                                @case('closed') <strong>Registration is closed</strong> by the MPP for this program. @break
                                @case('completed') <strong>This program has been completed.</strong> @break
                            @endswitch
                        </div>
                        <a href="{{ route('volunteer.index', ['view' => 'open']) }}" class="btn btn-outline-primary w-100">See programs open for registration</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
