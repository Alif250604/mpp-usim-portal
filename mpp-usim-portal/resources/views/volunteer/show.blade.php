@extends('layouts.app')

@section('title', $program->title)

@php
    $isRegistered = $registration && in_array($registration->status->value, ['registered', 'attended'], true);
@endphp

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('volunteer.index') }}">Volunteer programs</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($program->title, 60) }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
        <h1 class="h3 page-title mb-0">{{ $program->title }}</h1>
        @include('partials.program-availability', ['availability' => $availability])
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Program description and duties</div>
                <div class="card-body" style="white-space: pre-line">{{ $program->description }}</div>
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
                        <dd class="col-7">{{ $program->event_date->format('l, d M Y') }}</dd>
                        <dt class="col-5">Register by</dt>
                        <dd class="col-7">{{ $program->deadline->format('d M Y') }} <span class="small text-secondary d-block">(until 11:59 PM Malaysia time)</span></dd>
                        <dt class="col-5">Places</dt>
                        <dd class="col-7 mb-0">{{ $program->placesLeft($taken) }} left of {{ $program->slots }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    @if ($isRegistered)
                        {{-- VOL-04: the place is recorded; no second Register action. --}}
                        <div class="alert alert-success mb-0" role="status">
                            <strong>You are registered.</strong>
                            Registered on {{ $registration->registered_at->local()->format('d M Y, g:i A') }}.
                        </div>
                    @elseif ($availability === 'open')
                        <p class="small text-secondary">By registering you commit to the duties described. Places are confirmed only when your registration is saved.</p>
                        <form method="POST" action="{{ route('volunteer.register', $program) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary w-100" data-loading-text="Registering…">Register as a volunteer</button>
                        </form>
                    @else
                        {{-- VOL-06: explain why registration is unavailable. --}}
                        <div class="alert alert-secondary mb-2">
                            @switch($availability)
                                @case('full') <strong>This program is full.</strong> All {{ $program->slots }} {{ \Illuminate\Support\Str::plural('place', $program->slots) }} {{ $program->slots === 1 ? 'has' : 'have' }} been taken. @break
                                @case('deadline_passed') <strong>Registration has closed.</strong> The deadline was {{ $program->deadline->format('d M Y') }}. @break
                                @case('closed') <strong>Registration is closed</strong> by the MPP for this program. @break
                                @case('completed') <strong>This program has been completed.</strong> @break
                            @endswitch
                        </div>
                        <a href="{{ route('volunteer.index') }}" class="btn btn-outline-primary w-100">View another program</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <a href="{{ route('volunteer.index') }}" class="btn btn-outline-primary mt-4">Back to programs</a>
@endsection
