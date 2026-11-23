@extends('layouts.app')

@section('title', $announcement->title)

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('announcements.index') }}">Campus announcements</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($announcement->title, 60) }}</li>
        </ol>
    </nav>

    <article class="card max-w-52">
        <div class="card-body p-4">
            <h1 class="h3 page-title">{{ $announcement->title }}</h1>
            {{-- The event date stands apart from when the notice was published and how long it is shown (UI pass, 24 Nov 2026). --}}
            @if ($announcement->event_date)
                <p class="mb-2 d-flex align-items-center gap-2 fw-semibold">@include('partials.icon', ['name' => 'calendar', 'size' => 18])Event date: {{ $announcement->event_date->format('l, j M Y') }}</p>
            @endif
            <dl class="small text-secondary mb-3 notice-dates">
                <dt class="d-inline">Published</dt> <dd class="d-inline me-3">{{ $announcement->published_at->local()->format('j M Y, g:i A') }}</dd>
                @if ($announcement->expires_at)
                    <dt class="d-inline">Shown until</dt> <dd class="d-inline">{{ $announcement->expires_at->local()->format('j M Y, g:i A') }}</dd>
                @endif
            </dl>
            @if ($announcement->poster_attachment_id)
                <div class="mb-3">
                    @include('partials.poster', ['attachmentId' => $announcement->poster_attachment_id, 'alt' => 'Poster: '.$announcement->title])
                </div>
            @endif
            <div class="fs-6 text-pre-line">{{ $announcement->content }}</div>
        </div>
    </article>
@endsection
