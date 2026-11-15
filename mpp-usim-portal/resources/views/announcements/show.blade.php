@extends('layouts.app')

@section('title', $announcement->title)

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('announcements.index') }}">Campus announcements</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($announcement->title, 60) }}</li>
        </ol>
    </nav>

    <article class="card" style="max-width: 52rem">
        <div class="card-body p-4">
            <h1 class="h3 page-title">{{ $announcement->title }}</h1>
            <div class="small text-secondary mb-3">
                Published {{ $announcement->published_at->local()->format('l, d M Y, g:i A') }}
                @if ($announcement->expires_at)
                    · Shown until {{ $announcement->expires_at->local()->format('d M Y, g:i A') }}
                @endif
            </div>
            <div class="fs-6" style="white-space: pre-line">{{ $announcement->content }}</div>
        </div>
    </article>

    <a href="{{ route('announcements.index') }}" class="btn btn-outline-primary mt-4">Back to announcements</a>
@endsection
