@extends('layouts.app')

@section('title', 'Home')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1">Welcome, {{ auth()->user()->first_name }}</h1>
            <p class="text-secondary mb-0">Your student home. Only your own submissions and requests are shown to you.</p>
        </div>
        @include('partials.status-badge', ['status' => auth()->user()->status])
    </div>

    @php
        $proposalCounts = auth()->user()->proposals()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $needsAction = (int) ($proposalCounts['revision_requested'] ?? 0);

        // 'route' => null means the module is built in a later journey.
        $modules = [
            ['title' => 'Campus announcements', 'text' => 'Browse every current official MPP notice.', 'action' => 'View announcements', 'route' => 'announcements.index'],
            ['title' => 'My proposals', 'text' => 'Submit Kertas Kerja and track their review status.', 'action' => 'Open my proposals', 'route' => 'proposals.index'],
            ['title' => 'Letterhead requests', 'text' => 'Request an official MPP letterhead and download it once issued.', 'action' => 'Open letterhead', 'route' => 'letterheads.index'],
            ['title' => 'Volunteer programs', 'text' => 'Find MPP programs that need volunteers and register.', 'action' => 'Browse programs', 'route' => 'volunteer.index'],
            ['title' => 'My E-Aduan', 'text' => 'Submit a private complaint or feedback and follow its progress.', 'action' => 'Open E-Aduan', 'route' => 'aduan.index'],
        ];
    @endphp

    @if ($needsAction > 0)
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span><strong>{{ $needsAction }} proposal{{ $needsAction > 1 ? 's need' : ' needs' }} your attention:</strong> a revision was requested.</span>
            <a href="{{ route('proposals.index') }}" class="btn btn-sm btn-primary">View my proposals</a>
        </div>
    @endif

    @php $latest = \App\Models\Announcement::query()->activeFeed()->limit(3)->get(); @endphp
    <section class="card mb-4" aria-labelledby="latest-heading">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h2 id="latest-heading" class="h6 mb-0">Latest announcements</h2>
            <a href="{{ route('announcements.index') }}" class="small">View all</a>
        </div>
        @if ($latest->isEmpty())
            <div class="card-body text-secondary">No announcements right now.</div>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($latest as $a)
                    <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                        <a href="{{ route('announcements.show', $a) }}" class="fw-semibold">{{ $a->title }}</a>
                        <span class="small text-secondary">{{ $a->published_at->local()->format('d M Y') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="row g-3">
        @foreach ($modules as $module)
            <div class="col-md-6 col-lg-4">
                <div class="card module-tile {{ $module['route'] ? '' : 'is-unavailable' }}">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5">{{ $module['title'] }}</h2>
                        <p class="text-secondary flex-grow-1">{{ $module['text'] }}</p>
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            @if ($module['route'])
                                <a href="{{ route($module['route']) }}" class="btn btn-outline-primary btn-sm">{{ $module['action'] }}</a>
                                @if ($module['route'] === 'proposals.index')
                                    <span class="small text-secondary">{{ $proposalCounts->sum() }} submitted</span>
                                @endif
                            @else
                                <button type="button" class="btn btn-outline-primary btn-sm" disabled>{{ $module['action'] }}</button>
                                <span class="small text-secondary">Not available yet</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
