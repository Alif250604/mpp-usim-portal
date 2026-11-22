@extends('layouts.app')

@section('title', 'Volunteer programs')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'volunteer', 'size' => 22])</span>Volunteer programs</h1>
    <p class="text-secondary mb-4">MPP programs that need volunteers. Open a program to read the duties before registering.</p>

    @if ($programs->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No volunteer programs right now</h2>
            <p class="text-secondary mb-0">New opportunities will appear here when the MPP opens recruitment.</p>
        </div>
    @else
        <div class="row g-3">
            @foreach ($programs as $p)
                @php
                    $taken = $p->capacity_registrations_count;
                    $availability = $p->availabilityFor($taken);
                    $myStatus = $mine[$p->program_id] ?? null;
                    $myStatus = $myStatus instanceof \BackedEnum ? $myStatus->value : $myStatus;
                @endphp
                <div class="col-md-6 col-lg-4">
                    <article class="card h-100 {{ $availability === 'open' ? '' : 'module-tile is-unavailable' }}">
                        @include('partials.poster', ['attachmentId' => $p->poster_attachment_id, 'alt' => '', 'class' => 'poster-thumb'])
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <h2 class="h5 mb-0">{{ $p->title }}</h2>
                                @include('partials.program-availability', ['availability' => $availability])
                            </div>
                            <dl class="small mb-3">
                                <dt class="d-inline">Venue:</dt> <dd class="d-inline">{{ $p->venue }}</dd><br>
                                <dt class="d-inline">Event date:</dt> <dd class="d-inline">{{ $p->event_date->format('j M Y') }}</dd><br>
                                <dt class="d-inline">Register by:</dt> <dd class="d-inline">{{ $p->deadline->format('j M Y') }}</dd><br>
                                <dt class="d-inline">Places left:</dt> <dd class="d-inline">{{ $p->placesLeft($taken) }} of {{ $p->slots }}</dd>
                            </dl>
                            <div class="mt-auto d-flex justify-content-between align-items-center gap-2">
                                <a href="{{ route('volunteer.show', $p) }}" class="btn btn-outline-primary btn-sm">Open<span class="visually-hidden">: {{ $p->title }}</span></a>
                                @if (in_array($myStatus, ['registered', 'attended'], true))
                                    <span class="badge status-badge status-done d-inline-flex align-items-center gap-1">@include('partials.icon', ['name' => 'check', 'size' => 14])You are registered</span>
                                @endif
                            </div>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
        <div class="mt-3">{{ $programs->links() }}</div>
    @endif
@endsection
