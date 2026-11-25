@extends('layouts.app')

@section('title', 'Campus announcements')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'announcement', 'size' => 22])</span>Campus announcements</h1>
            <p class="text-secondary mb-0">Official notices from the Majlis Perwakilan Pelajar, newest first.</p>
        </div>
        @can('manage', \App\Models\Announcement::class)
            <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline-primary">Manage announcements</a>
        @endcan
    </div>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'announcements.index', 'label' => 'Search announcements', 'placeholder' => 'Title or text of the notice', 'term' => $search, 'keep' => [], 'results' => $announcements])

    @if ($announcements->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'announcements.index', 'term' => $search, 'noun' => 'announcements', 'keep' => []])
    @elseif ($announcements->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No announcements right now</h2>
            <p class="text-secondary mb-0">New MPP notices will appear here. Check back later.</p>
        </div>
    @else
        <div class="d-flex flex-column gap-3">
            @foreach ($announcements as $a)
                {{-- One route to the details: the title link covers the card (UI pass, 24 Nov 2026).
                     The event date leads; when it was published is secondary. --}}
                <article class="card module-tile notice-card">
                    <div class="card-body d-flex gap-3 align-items-start">
                        @include('partials.poster', ['attachmentId' => $a->poster_attachment_id, 'alt' => '', 'class' => 'poster-side'])
                        <div class="flex-grow-1 min-w-0">
                        <h2 class="h5 mb-1"><a href="{{ route('announcements.show', $a) }}" class="stretched-link text-decoration-none">{{ $a->title }}</a></h2>
                        @if ($a->event_date)
                            <div class="mb-1 d-flex align-items-center gap-1 fw-semibold">@include('partials.icon', ['name' => 'calendar', 'size' => 16])Event date: {{ $a->event_date->format('l, j M Y') }}</div>
                        @endif
                        <div class="small text-secondary mb-2">
                            Published {{ $a->published_at->local()->format('j M Y') }}
                        </div>
                        <p class="mb-0 text-pre-line">{{ \Illuminate\Support\Str::limit($a->content, 240) }}</p>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-3">{{ $announcements->links() }}</div>
    @endif
@endsection
