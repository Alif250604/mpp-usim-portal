@extends('layouts.app')

@section('title', 'Home')

@section('content')
    {{-- Interactive home (decision 35, 26 Nov 2026, from the researcher's example): a greeting, what needs the
         student now, their records with live statuses, upcoming events, the latest notices and quick links.
         Everything comes from the student's own records or what every student can see. Data: HomeController::student. --}}
    @include('partials.mpp-banner')

    @php
        $user = auth()->user();
        $todo = [];
        if ($needsAction === 1 && $revisionProposal) {
            $todo[] = ['text' => 'Revise and resubmit “'.$revisionProposal->title.'”', 'url' => route('proposals.edit', $revisionProposal)];
        } elseif ($needsAction > 1) {
            $todo[] = ['text' => $needsAction.' proposals need revision', 'url' => route('proposals.index', ['q' => 'revision requested'])];
        }
        foreach ($reportsDue->take(3) as $p) {
            $todo[] = ['text' => 'Submit the post-program report for “'.$p->title.'”', 'url' => route('proposals.show', $p).'#post-program-report'];
        }
        if ($reportsDue->count() > 3) {
            $todo[] = ['text' => ($reportsDue->count() - 3).' more post-program reports are due', 'url' => route('proposals.index', ['q' => 'approved'])];
        }
        if ($nextDuty && $nextDuty->event_date->toDateString() <= now()->setTimezone(config('app.display_timezone'))->addDays(7)->toDateString()) {
            $todo[] = ['text' => 'Your volunteer duty “'.$nextDuty->title.'” is on '.$nextDuty->event_date->format('l, j M'), 'url' => route('volunteer.show', $nextDuty)];
        }
        $chip = fn (int $n, string $label, string $class) => $n > 0 ? ['text' => $n.' '.$label, 'class' => $class] : null;
    @endphp

    <div class="home-greeting mb-4">
        <h1 class="h3 page-title mb-1">Selamat datang, {{ $user->fullName() }}</h1>
        <p class="text-secondary mb-0">
            {{ $todo ? 'Here is what needs you now.' : 'Nothing needs your attention right now.' }}
            Only your own submissions and requests are shown here.
            @if ($unread > 0)
                <a href="{{ route('notifications.index') }}" class="fw-semibold text-nowrap">{{ $unread }} unread {{ $unread === 1 ? 'notification' : 'notifications' }}</a>
            @endif
        </p>
    </div>

    @if ($todo)
        <section class="card home-todo mb-4" aria-labelledby="todo-title">
            <div class="card-body">
                <h2 class="h6 mb-2" id="todo-title">Needs your attention</h2>
                <ul class="list-unstyled mb-0 todo-list">
                    @foreach ($todo as $item)
                        <li><a href="{{ $item['url'] }}" class="d-inline-flex align-items-center gap-2">@include('partials.icon', ['name' => 'arrow', 'size' => 16]){{ $item['text'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @php
        // Same lobby cards as before (decided by the researcher, 20 Nov 2026), now with live status chips (decision 35).
        $inReview = (int) (($proposalCounts['pending'] ?? 0) + ($proposalCounts['under_review'] ?? 0));
        $tiles = [
            ['icon' => 'proposal', 'label' => 'My proposals', 'value' => $submitted,
                'note' => $needsAction > 0 ? 'submitted · '.$needsAction.' '.($needsAction === 1 ? 'needs' : 'need').' revision' : 'Kertas Kerja submitted',
                'action' => 'Open my proposals', 'route' => 'proposals.index', 'waiting' => $needsAction > 0 || $reportsDue->isNotEmpty(),
                'chips' => array_filter([
                    $chip($inReview, 'in review', 'status-progress'),
                    $chip((int) ($proposalCounts['approved'] ?? 0), 'approved', 'status-done'),
                    $chip($reportsDue->count(), $reportsDue->count() === 1 ? 'report due' : 'reports due', 'status-action'),
                    $chip((int) ($proposalCounts['rejected'] ?? 0), 'rejected', 'status-closed'),
                ])],
            ['icon' => 'letterhead', 'label' => 'Letterhead requests', 'value' => $lettersWaiting,
                'note' => 'waiting to be processed · '.$lettersIssued.' issued', 'action' => 'Open letterhead', 'route' => 'letterheads.index', 'waiting' => false,
                'chips' => array_filter([
                    $chip($lettersIssued, 'ready to download', 'status-done'),
                    $chip((int) ($letterCounts['rejected'] ?? 0), 'not issued', 'status-closed'),
                ])],
            ['icon' => 'announcement', 'label' => 'Campus announcements', 'value' => $feedCount,
                'note' => 'current official MPP notices', 'action' => 'View announcements', 'route' => 'announcements.index', 'waiting' => false],
            // One upcoming duty: the tile goes straight to it; otherwise to My registrations (UI pass, 24 Nov 2026).
            ['icon' => 'volunteer', 'label' => 'Volunteer duties', 'value' => $upcomingDuties,
                'note' => $nextDuty
                    ? 'Next: '.$nextDuty->title.' · '.$nextDuty->event_date->format('j M Y')
                    : 'no upcoming duties you registered for',
                'action' => $upcomingDuties === 1 ? 'Open my duty' : ($upcomingDuties > 1 ? 'View my registrations' : 'Browse open programs'),
                'href' => $upcomingDuties === 1 ? route('volunteer.show', $nextDuty) : route('volunteer.index', ['view' => $upcomingDuties > 1 ? 'mine' : 'open']),
                'route' => 'volunteer.index', 'waiting' => false],
            ['icon' => 'aduan', 'label' => 'Open E-Aduan reports', 'value' => $reportsOpen,
                'note' => 'open or in progress', 'action' => 'View all my reports', 'route' => 'aduan.index', 'waiting' => false,
                'chips' => array_filter([
                    $chip((int) ($aduanCounts['in_progress'] ?? 0), 'in progress', 'status-progress'),
                    $chip((int) ($aduanCounts['resolved'] ?? 0), 'resolved', 'status-done'),
                ])],
        ];
    @endphp

    <div class="row g-3 mb-4">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile])
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <section class="card dash-panel h-100" aria-labelledby="events-title">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h2 class="h6 mb-0 d-flex align-items-center gap-2" id="events-title">@include('partials.icon', ['name' => 'calendar', 'size' => 18])Upcoming events</h2>
                    <a href="{{ route('calendar.index') }}" class="small fw-semibold">See all<span class="visually-hidden"> in the calendar</span></a>
                </div>
                <div class="card-body">
                    @include('partials.event-list', ['events' => $upcoming, 'empty' => 'No events in the next two months.', 'emptyLink' => ['Browse volunteer programs', route('volunteer.index', ['view' => 'open'])]])
                </div>
            </section>
        </div>
        <div class="col-lg-5">
            {{-- Back on the home page at the researcher's request (decision 35 changes decision 31 (1)). --}}
            <section class="card dash-panel h-100" aria-labelledby="notices-title">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h2 class="h6 mb-0 d-flex align-items-center gap-2" id="notices-title">@include('partials.icon', ['name' => 'announcement', 'size' => 18])Latest announcements</h2>
                    <a href="{{ route('announcements.index') }}" class="small fw-semibold">See all<span class="visually-hidden"> announcements</span></a>
                </div>
                <div class="card-body">
                    @if ($latestNotices->isEmpty())
                        <div class="panel-empty text-center py-4"><p class="text-secondary mb-0">No announcements right now. New MPP notices will appear here.</p></div>
                    @else
                        <ul class="list-unstyled mb-0 notice-list">
                            @foreach ($latestNotices as $a)
                                <li class="notice-row is-link">
                                    <a href="{{ route('announcements.show', $a) }}" class="event-title stretched-link">{{ $a->title }}</a>
                                    <span class="d-block small text-secondary">
                                        Published {{ $a->published_at->local()->format('j M Y') }}@if ($a->event_date) · Event {{ $a->event_date->format('j M') }}@endif
                                    </span>
                                    <span class="d-block small notice-excerpt">{{ \Illuminate\Support\Str::limit($a->content, 90) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>
    </div>

    <section class="card dash-panel mb-4" aria-labelledby="quick-title">
        <div class="card-header"><h2 class="h6 mb-0" id="quick-title">Quick links</h2></div>
        <div class="card-body d-flex flex-wrap gap-2 quick-links">
            @if ($phase)
                <a href="{{ route('proposals.create') }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2">@include('partials.icon', ['name' => 'proposal', 'size' => 16])Submit event proposal</a>
            @else
                {{-- Closed between phases (20 Nov 2026): say why instead of leading to an error. --}}
                <span class="btn btn-outline-secondary btn-sm disabled d-inline-flex align-items-center gap-2" aria-disabled="true">@include('partials.icon', ['name' => 'proposal', 'size' => 16])Submit event proposal (submissions closed)</span>
            @endif
            <a href="{{ route('letterheads.create') }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2">@include('partials.icon', ['name' => 'letterhead', 'size' => 16])Request letterhead</a>
            <a href="{{ route('aduan.create') }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2">@include('partials.icon', ['name' => 'aduan', 'size' => 16])Submit E-Aduan</a>
            <a href="{{ route('volunteer.index', ['view' => 'open']) }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2">@include('partials.icon', ['name' => 'volunteer', 'size' => 16])Volunteer programs</a>
            <a href="{{ route('calendar.index') }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2">@include('partials.icon', ['name' => 'calendar', 'size' => 16])Calendar</a>
        </div>
    </section>
@endsection
