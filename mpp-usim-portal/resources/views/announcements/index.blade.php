@extends('layouts.app')

@section('title', 'Campus announcements')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1">Campus announcements</h1>
            <p class="text-secondary mb-0">Official notices from the Majlis Perwakilan Pelajar, newest first.</p>
        </div>
        @can('manage', \App\Models\Announcement::class)
            <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline-primary">Manage announcements</a>
        @endcan
    </div>

    @if ($announcements->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No announcements right now</h2>
            <p class="text-secondary mb-0">New MPP notices will appear here. Check back later.</p>
        </div>
    @else
        <div class="d-flex flex-column gap-3">
            @foreach ($announcements as $a)
                <article class="card">
                    <div class="card-body">
                        <h2 class="h5 mb-1"><a href="{{ route('announcements.show', $a) }}" class="text-decoration-none">{{ $a->title }}</a></h2>
                        <div class="small text-secondary mb-2">
                            Published {{ $a->published_at->local()->format('d M Y, g:i A') }}
                        </div>
                        <p class="mb-2" style="white-space: pre-line">{{ \Illuminate\Support\Str::limit($a->content, 240) }}</p>
                        <a href="{{ route('announcements.show', $a) }}" class="btn btn-outline-primary btn-sm">
                            Read more<span class="visually-hidden">: {{ $a->title }}</span>
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-3">{{ $announcements->links() }}</div>
    @endif
@endsection
