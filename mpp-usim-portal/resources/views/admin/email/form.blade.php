@extends('layouts.app')

@php
    $editing = $broadcast !== null;
    $isAnnouncement = $type === 'announcement';
    $defaultLater = old('send_at', $editing ? $broadcast->scheduled_at->local()->format('Y-m-d\TH:i') : now()->setTimezone(config('app.display_timezone'))->addHour()->startOfHour()->format('Y-m-d\TH:i'));
    $when = old('when', $editing ? 'later' : 'now');
@endphp

@section('title', $editing ? 'Change e-mail time' : 'E-mail to students')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.email.index') }}">E-mail to students</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $editing ? 'Change time' : 'New' }}</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-3">{{ $editing ? 'Change e-mail time' : 'E-mail to students' }}</h1>

    <div class="card card-body mb-4 max-w-48">
        <div class="small text-secondary">{{ $isAnnouncement ? 'Announcement' : 'Volunteer program' }}</div>
        <div class="h5 mb-1">{{ $item?->title ?? '(no longer available)' }}</div>
        @if ($item && ! $isAnnouncement)
            <div class="small text-secondary">{{ $item->event_date->format('j M Y') }} · {{ $item->venue }} · register by {{ $item->deadline->format('j M Y') }}</div>
        @elseif ($item?->event_date)
            <div class="small text-secondary">Event date {{ $item->event_date->format('j M Y') }}</div>
        @endif
    </div>

    @if (! $sendable)
        <div class="alert alert-warning max-w-48" role="status">
            {{ $isAnnouncement ? 'Only a published announcement that has not expired can be e-mailed.' : 'Only an open volunteer program whose registration deadline has not passed can be e-mailed.' }}
        </div>
    @else
        @if ($errors->any())
            <div class="alert alert-danger max-w-48" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $editing ? route('admin.email.update', $broadcast) : route('admin.email.store') }}" class="card card-body max-w-48" novalidate>
            @csrf
            @if ($editing) @method('PUT') @else
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="hidden" name="id" value="{{ $item->getKey() }}">
            @endif

            <p class="mb-3">
                Goes to the <strong>{{ $eligible }}</strong> {{ \Illuminate\Support\Str::plural('student', $eligible) }} who get MPP e-mails now
                (counted again when sending starts). Up to {{ $cap }} e-mails go out a day; the rest follow the next day.
            </p>

            <fieldset class="mb-3">
                <legend class="form-label fs-6">When</legend>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="when" id="when-now" value="now" @checked($when === 'now')>
                    <label class="form-check-label" for="when-now">Send now</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="when" id="when-later" value="later" @checked($when === 'later')>
                    <label class="form-check-label" for="when-later">Schedule for a date and time</label>
                </div>
            </fieldset>

            {{-- Shown only when "Schedule" is chosen (js/app.js); without JavaScript it stays visible (UI pass, 24 Nov 2026). --}}
            <div class="mb-4" data-reveal-when="when" data-reveal-value="later">
                <label for="send_at" class="form-label">Date and time (Malaysia time)</label>
                <input type="datetime-local" id="send_at" name="send_at" value="{{ $defaultLater }}" aria-describedby="send-at-help"
                       class="form-control max-w-20 @error('send_at') is-invalid @enderror">
                <div id="send-at-help" class="form-text">You can change or cancel a scheduled e-mail until it starts.</div>
                @error('send_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="d-flex flex-wrap gap-2">
                {{-- Always "Send" (decision 31): it follows the "When" choice — send now, or schedule for the date and time. --}}
                <button type="submit" class="btn btn-primary" data-loading-text="Starting to send…" data-loading-later="Scheduling email…">Send</button>
                <a href="{{ route('admin.email.index') }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </form>
    @endif
@endsection
