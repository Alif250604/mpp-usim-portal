@extends('layouts.app')

@section('title', 'Volunteer programs')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'volunteer', 'size' => 22])</span>Volunteer programs</h1>
    <p class="text-secondary mb-3">MPP programs that need volunteers. Open a program to read the duties before registering.</p>

    {{-- Three views (UI pass, 24 Nov 2026): what can be joined now, what I joined, and everything. --}}
    <nav aria-label="Volunteer program views" class="mb-4">
        <ul class="nav nav-pills view-tabs flex-wrap">
            @foreach ($views as $key => $label)
                <li class="nav-item">
                    <a class="nav-link text-nowrap {{ $view === $key ? 'active' : '' }}" @if ($view === $key) aria-current="page" @endif
                       href="{{ route('volunteer.index', array_filter(['view' => $key, 'q' => $search])) }}">{{ $label }}@if ($key === 'mine') <span class="badge rounded-pill text-bg-light ms-1">{{ $myCount }}</span>@endif</a>
                </li>
            @endforeach
        </ul>
    </nav>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'volunteer.index', 'label' => 'Search volunteer programs', 'placeholder' => 'Program title, venue or description', 'term' => $search, 'keep' => ['view' => $view], 'results' => $programs])

    @if ($programs->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'volunteer.index', 'term' => $search, 'noun' => 'volunteer programs', 'keep' => ['view' => $view]])
    @elseif ($programs->isEmpty())
        <div class="card card-body text-center py-5">
            @if ($view === 'mine')
                <h2 class="h5">You have not registered for a program yet</h2>
                <p class="text-secondary mb-3">Programs you register for appear here with their date and venue.</p>
                <div><a href="{{ route('volunteer.index', ['view' => 'open']) }}" class="btn btn-primary">See programs open for registration</a></div>
            @elseif ($view === 'open')
                <h2 class="h5">No program is open for registration right now</h2>
                <p class="text-secondary mb-0">New opportunities will appear here when the MPP opens recruitment.</p>
            @else
                <h2 class="h5">No volunteer programs right now</h2>
                <p class="text-secondary mb-0">New opportunities will appear here when the MPP opens recruitment.</p>
            @endif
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
                            @if (in_array($myStatus, ['registered', 'attended'], true))
                                <p class="mb-2"><span class="badge status-badge status-done d-inline-flex align-items-center gap-1">@include('partials.icon', ['name' => 'check', 'size' => 14]){{ $myStatus === 'attended' ? 'You attended' : "You're registered" }}</span></p>
                            @endif
                            <dl class="small mb-3">
                                <dt class="d-inline">Venue:</dt> <dd class="d-inline">{{ $p->venue }}</dd><br>
                                <dt class="d-inline">Event date:</dt> <dd class="d-inline">{{ $p->event_date->format('j M Y') }}</dd><br>
                                <dt class="d-inline">Register by:</dt> <dd class="d-inline">{{ $p->deadline->format('j M Y') }}</dd><br>
                                <dt class="d-inline">Places left:</dt> <dd class="d-inline">{{ $p->placesLeft($taken) }} of {{ $p->slots }}</dd>
                            </dl>
                            <div class="mt-auto">
                                <a href="{{ route('volunteer.show', $p) }}" class="btn btn-outline-primary btn-sm">{{ in_array($myStatus, ['registered', 'attended'], true) ? 'View my duty' : 'View program' }}<span class="visually-hidden">: {{ $p->title }}</span></a>
                            </div>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
        <div class="mt-3">{{ $programs->links() }}</div>
    @endif
@endsection
