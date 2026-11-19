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
        $student = auth()->user();

        // Same lobby cards as the MPP Administrator dashboard (decided by the researcher, 20 Nov 2026):
        // the number leads, and a gold edge marks something the student must act on. Only the student's own records are counted.
        $feedCount = \App\Models\Announcement::query()->activeFeed()->count();
        $submitted = (int) $proposalCounts->sum();
        $lettersWaiting = $student->letterheadRequests()->where('status', 'pending')->count();
        $lettersIssued = $student->letterheadRequests()->where('status', 'issued')->count();
        $upcomingDuties = $student->volunteerRegistrations()->where('status', 'registered')
            ->whereHas('program', fn ($q) => $q->whereDate('event_date', '>=', now()->setTimezone(config('app.display_timezone'))->toDateString()))->count();
        $reportsOpen = $student->eAduanReports()->whereIn('status', ['open', 'in_progress'])->count();

        $tiles = [
            ['icon' => 'proposal', 'label' => 'My proposals', 'value' => $submitted,
                'note' => $needsAction > 0 ? 'submitted · '.$needsAction.' '.($needsAction === 1 ? 'needs' : 'need').' revision' : 'Kertas Kerja submitted',
                'action' => 'Open my proposals', 'route' => 'proposals.index', 'waiting' => $needsAction > 0],
            ['icon' => 'letterhead', 'label' => 'Letterhead requests', 'value' => $lettersWaiting,
                'note' => 'waiting to be processed · '.$lettersIssued.' issued', 'action' => 'Open letterhead', 'route' => 'letterheads.index', 'waiting' => false],
            ['icon' => 'announcement', 'label' => 'Campus announcements', 'value' => $feedCount,
                'note' => 'current official MPP notices', 'action' => 'View announcements', 'route' => 'announcements.index', 'waiting' => false],
            ['icon' => 'volunteer', 'label' => 'Volunteer programs', 'value' => $upcomingDuties,
                'note' => 'upcoming '.($upcomingDuties === 1 ? 'duty' : 'duties').' you registered for', 'action' => 'Browse programs', 'route' => 'volunteer.index', 'waiting' => false],
            ['icon' => 'aduan', 'label' => 'My E-Aduan', 'value' => $reportsOpen,
                'note' => 'open or in progress', 'action' => 'Open E-Aduan', 'route' => 'aduan.index', 'waiting' => false],
        ];
    @endphp

    @if ($needsAction > 0)
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span><strong>{{ $needsAction }} proposal{{ $needsAction > 1 ? 's need' : ' needs' }} your attention:</strong> a revision was requested.</span>
            <a href="{{ route('proposals.index') }}" class="btn btn-sm btn-primary">View my proposals</a>
        </div>
    @endif

    <div class="row g-3 mb-4">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile])
        @endforeach
    </div>

    @php $latest = \App\Models\Announcement::query()->activeFeed()->limit(3)->get(); @endphp
    <section class="card" aria-labelledby="latest-heading">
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
@endsection
