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
            <div class="small text-secondary mb-3">
                Published {{ $announcement->published_at->local()->format('j M Y, g:i A') }}
                @if ($announcement->event_date)
                    · <strong>Event date: {{ $announcement->event_date->format('j M Y') }}</strong>
                @endif
                @if ($announcement->expires_at)
                    · Shown until {{ $announcement->expires_at->local()->format('j M Y, g:i A') }}
                @endif
            </div>
            @if ($announcement->poster_attachment_id)
                <div class="mb-3">
                    @include('partials.poster', ['attachmentId' => $announcement->poster_attachment_id, 'alt' => 'Poster: '.$announcement->title])
                </div>
            @endif
            <div class="fs-6 text-pre-line">{{ $announcement->content }}</div>
        </div>
    </article>
@endsection
