@extends('layouts.app')

@section('title', 'Home')

@section('content')
    @php
        $user = auth()->user();
        $tz = config('app.display_timezone');
        $today = now()->setTimezone($tz)->toDateString();

        // "Needs your attention" (decision 36): the record, what to do, and a button straight to that step.
        $todo = [];
        foreach ($revisions as $p) {
            $todo[] = ['icon' => 'proposal', 'type' => 'Event proposal', 'title' => $p->title, 'url' => route('proposals.show', $p),
                'meta' => 'Sent back for revision on '.$p->updated_at->local()->format('j M Y').'. Revise it and send it again.',
                'status' => ['kind' => 'proposal', 'value' => $p->status], 'action' => ['Revise proposal', route('proposals.edit', $p)]];
        }
        foreach ($reportsDue->take(3) as $p) {
            $todo[] = ['icon' => 'proposal', 'type' => 'Post-program report', 'title' => $p->title, 'url' => route('proposals.show', $p),
                'meta' => 'Your programme took place on '.$p->event_date->format('j M Y').'. Tell the MPP how it went.',
                'badge' => ['Report due', 'status-action'], 'action' => ['Submit program report', route('proposals.show', $p).'#post-program-report']];
        }
        if ($nextDuty && $nextDuty->event_date->toDateString() <= now()->setTimezone($tz)->addDays(7)->toDateString()) {
            $isToday = $nextDuty->event_date->toDateString() === $today;
            $todo[] = ['icon' => 'volunteer', 'type' => 'Volunteer duty', 'title' => $nextDuty->title, 'url' => route('volunteer.show', $nextDuty),
                'meta' => $nextDuty->event_date->format('l, j M Y').' · '.$nextDuty->venue,
                'badge' => $isToday ? ['Today', 'status-action'] : ['This week', 'status-progress'], 'action' => ['View duty', route('volunteer.show', $nextDuty), false]];
        }
        $moreRevisions = $needsAction - $revisions->count();
        $moreReports = $reportsDue->count() - min(3, $reportsDue->count());
        $chip = fn (int $n, string $label, string $class) => $n > 0 ? ['text' => $n.' '.$label, 'class' => $class] : null;
    @endphp

    {{-- Interactive home (decisions 35-36, 26 Nov 2026): "What do I need to do next?" first, then the student's
         recent submissions, upcoming events, the latest notices, quick links and the record cards.
         Everything comes from the student's own records or what every student can see. Data: HomeController::student. --}}
    @include('partials.dash-hero', [
        'title' => 'Selamat datang, '.$user->fullName(),
        'lead' => ($todo ? 'Here is what needs you now.' : 'Nothing needs your attention right now.').' Only your own submissions and requests are shown here.',
        'leadLink' => $unread > 0 ? [$unread.' unread '.($unread === 1 ? 'notification' : 'notifications'), route('notifications.index')] : null,
    ])

    <section class="card dash-panel home-todo mb-4" aria-labelledby="todo-title">
        @include('partials.panel-head', ['id' => 'todo-title', 'title' => 'Needs your attention', 'icon' => 'bell'])
        <div class="card-body">
            @if ($todo)
                <ul class="list-unstyled mb-0 action-list">
                    @foreach ($todo as $row)
                        @include('partials.action-row', ['row' => $row])
                    @endforeach
                </ul>
                @if ($moreRevisions > 0 || $moreReports > 0)
                    <p class="small mb-0 mt-2 d-flex flex-wrap gap-3">
                        @if ($moreRevisions > 0)
                            <a href="{{ route('proposals.index', ['q' => 'revision requested']) }}" class="fw-semibold">{{ $moreRevisions }} more {{ $moreRevisions === 1 ? 'proposal needs' : 'proposals need' }} revision</a>
                        @endif
                        @if ($moreReports > 0)
                            <a href="{{ route('proposals.index', ['q' => 'approved']) }}" class="fw-semibold">{{ $moreReports }} more post-program {{ $moreReports === 1 ? 'report is' : 'reports are' }} due</a>
                        @endif
                    </p>
                @endif
            @else
                @include('partials.panel-empty', ['compact' => true, 'text' => 'You are all caught up. Nothing needs action from you right now.'])
            @endif
        </div>
    </section>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <section class="card dash-panel h-100" aria-labelledby="recent-title">
                @include('partials.panel-head', ['id' => 'recent-title', 'title' => 'My recent submissions', 'icon' => 'proposal'])
                <div class="card-body">
                    @if ($recent->isEmpty())
                        @include('partials.panel-empty', ['text' => 'You have not submitted anything yet. Your proposals, letterhead requests and E-Aduan reports will appear here with their status.'])
                    @else
                        <ul class="list-unstyled mb-0 action-list">
                            @foreach ($recent as $r)
                                @include('partials.action-row', ['row' => [
                                    'icon' => $r['icon'], 'type' => $r['type'], 'title' => $r['title'], 'url' => $r['url'],
                                    'meta' => 'Submitted '.$r['at']->local()->format('j M Y'),
                                    'status' => ['kind' => $r['kind'], 'value' => $r['status']],
                                ]])
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="card dash-panel h-100" aria-labelledby="events-title">
                @include('partials.panel-head', ['id' => 'events-title', 'title' => 'Upcoming events', 'icon' => 'calendar', 'all' => ['See all', route('calendar.index'), 'in the calendar']])
                <div class="card-body">
                    @include('partials.event-list', ['events' => $upcoming, 'empty' => 'No events in the next two months.', 'emptyLink' => ['Browse volunteer programs', route('volunteer.index', ['view' => 'open'])]])
                </div>
            </section>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            {{-- Back on the home page at the researcher's request (decision 35 changes decision 31 (1)). --}}
            <section class="card dash-panel h-100" aria-labelledby="notices-title">
                @include('partials.panel-head', ['id' => 'notices-title', 'title' => 'Latest announcements', 'icon' => 'announcement', 'all' => ['See all', route('announcements.index'), 'announcements']])
                <div class="card-body">
                    @if ($latestNotices->isEmpty())
                        @include('partials.panel-empty', ['text' => 'No announcements right now. New MPP notices will appear here.'])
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
        <div class="col-lg-5">
            <section class="card dash-panel h-100" aria-labelledby="quick-title">
                @include('partials.panel-head', ['id' => 'quick-title', 'title' => 'Quick links'])
                <div class="card-body d-flex flex-wrap gap-2 align-content-start quick-links">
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
        </div>
    </div>

    {{-- The record cards (20 Nov 2026, chips from decision 35) close the page: counts with a link to each list. --}}
    <h2 class="h5 mb-3">My records at a glance</h2>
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

@endsection
