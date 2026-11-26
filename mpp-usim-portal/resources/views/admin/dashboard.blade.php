@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        // Counts: HomeController::admin.
        $waiting = array_filter([
            $awaiting ? $awaiting.' '.($awaiting === 1 ? 'proposal' : 'proposals') : null,
            $pendingLetters ? $pendingLetters.' letterhead '.($pendingLetters === 1 ? 'request' : 'requests') : null,
            $activeReports ? $activeReports.' E-Aduan '.($activeReports === 1 ? 'report' : 'reports') : null,
        ]);
        $waitingText = $waiting === [] ? 'Nothing is waiting for a decision.'
            : 'Waiting for you: '.\Illuminate\Support\Arr::join($waiting, ', ', ' and ').'.';
    @endphp

    @include('partials.dash-hero', ['title' => 'MPP Administrator dashboard', 'lead' => $waitingText])

    {{-- Review queue (decision 36, 26 Nov 2026): "What needs my review?" leads the page. Each queue shows its first
         three items in the same scope and order as its own list; the count opens that list with the same filter. --}}
    @php
        $queues = [
            ['id' => 'queue-proposals', 'title' => 'Event proposals', 'icon' => 'proposal', 'count' => $awaiting,
                'noun' => [' proposal awaiting a decision', ' proposals awaiting a decision'],
                'list' => route('admin.proposals.index', ['status' => 'open']),
                'rows' => $proposalQueue->map(fn ($p) => [
                    'icon' => 'proposal', 'type' => 'Event proposal · '.$p->user->fullName(), 'title' => $p->title,
                    'url' => route('admin.proposals.show', $p),
                    'meta' => 'Received '.$p->last_submitted_at->local()->format('j M Y, g:i A'),
                    'status' => ['kind' => 'proposal', 'value' => $p->status],
                    'action' => ['Review proposal', route('admin.proposals.show', $p)],
                ])],
            ['id' => 'queue-letterheads', 'title' => 'Letterhead requests', 'icon' => 'letterhead', 'count' => $pendingLetters,
                'noun' => [' request waiting to be processed', ' requests waiting to be processed'],
                'list' => route('admin.letterheads.index', ['tab' => 'pending']),
                'rows' => $letterQueue->map(function ($r) use ($today) {
                    $days = $r->date_needed ? (int) \Carbon\CarbonImmutable::parse($today)->diffInDays(\Carbon\CarbonImmutable::parse($r->date_needed->toDateString()), false) : null;

                    return [
                        'icon' => 'letterhead', 'type' => 'Letterhead request #'.$r->request_id.' · '.$r->user->fullName(),
                        'title' => \Illuminate\Support\Str::limit($r->purpose, 70), 'url' => route('admin.letterheads.show', $r),
                        'meta' => 'Received '.$r->created_at->local()->format('j M Y').' · '.($r->date_needed ? 'needed by '.$r->date_needed->format('j M Y') : 'no date needed given'),
                        'status' => ['kind' => 'letterhead', 'value' => $r->status],
                        'badge' => $days !== null && $days < 0 ? ['Overdue', 'status-action'] : ($days !== null && $days <= 3 ? ['Due soon', 'status-action'] : null),
                        'action' => ['Process request', route('admin.letterheads.show', $r)],
                    ];
                })],
            ['id' => 'queue-aduan', 'title' => 'E-Aduan reports', 'icon' => 'aduan', 'count' => $activeReports,
                'noun' => [' report open or in progress', ' reports open or in progress'],
                'list' => route('admin.aduan.index', ['tab' => 'active']),
                'rows' => $aduanQueue->map(fn ($a) => [
                    'icon' => 'aduan', 'type' => 'E-Aduan report · '.$a->user->fullName(), 'title' => \Illuminate\Support\Str::limit($a->title, 70),
                    'url' => route('admin.aduan.show', $a),
                    'meta' => 'Received '.$a->created_at->local()->format('j M Y, g:i A'),
                    'priority' => $a->priority,
                    'status' => ['kind' => 'aduan', 'value' => $a->status],
                    'action' => ['Review report', route('admin.aduan.show', $a)],
                ])],
        ];
        $queueTotal = $awaiting + $pendingLetters + $activeReports;
    @endphp

    <section class="card dash-panel home-todo mb-4" aria-labelledby="queue-title">
        @include('partials.panel-head', ['id' => 'queue-title', 'title' => 'Review queue', 'icon' => 'bell'])
        <div class="card-body">
            @if ($queueTotal === 0)
                @include('partials.panel-empty', ['compact' => true, 'text' => 'No items awaiting review. New proposals, letterhead requests and E-Aduan reports will appear here.'])
            @else
                @foreach ($queues as $q)
                    @continue($q['count'] === 0)
                    <section class="queue-group" aria-labelledby="{{ $q['id'] }}">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                            <h3 class="h6 mb-0 d-flex align-items-center gap-2" id="{{ $q['id'] }}">{{ $q['title'] }}</h3>
                            <a href="{{ $q['list'] }}" class="small fw-semibold queue-count">{{ $q['count'] }}{{ $q['noun'][$q['count'] === 1 ? 0 : 1] }}@if ($q['count'] > $q['rows']->count()) · see all @endif</a>
                        </div>
                        <ul class="list-unstyled mb-0 action-list">
                            @foreach ($q['rows'] as $row)
                                @include('partials.action-row', ['row' => array_filter($row, fn ($v) => $v !== null)])
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            @endif
        </div>
    </section>

    {{-- Workload: every count opens its list with the same filter the count uses. --}}
    <h2 class="h5 mb-3">Workload</h2>

    @php
        // Option C, decided by the researcher (20 Nov 2026): the number leads; a gold edge marks waiting work.
        // Each count opens the queue already filtered to the items it counts (UI pass, 24 Nov 2026).
        $tiles = [
            ['icon' => 'proposal', 'label' => 'Event proposals', 'value' => $awaiting, 'note' => 'awaiting a decision', 'action' => 'Review proposals', 'route' => 'admin.proposals.index', 'href' => route('admin.proposals.index', ['status' => 'open']), 'queue' => true],
            ['icon' => 'letterhead', 'label' => 'Letterhead requests', 'value' => $pendingLetters, 'note' => 'waiting to be processed', 'action' => 'Process requests', 'route' => 'admin.letterheads.index', 'href' => route('admin.letterheads.index', ['tab' => 'pending']), 'queue' => true],
            ['icon' => 'announcement', 'label' => 'Announcements', 'value' => $published, 'note' => 'in the student feed · '.$drafts.' draft'.($drafts === 1 ? '' : 's'), 'action' => 'Manage announcements', 'route' => 'admin.announcements.index', 'href' => route('admin.announcements.index', ['tab' => 'published']), 'queue' => false],
            ['icon' => 'volunteer', 'label' => 'Volunteer programs', 'value' => $openPrograms, 'note' => 'open for registration', 'action' => 'Manage programs', 'route' => 'admin.volunteer.index', 'href' => route('admin.volunteer.index', ['tab' => 'open']), 'queue' => false],
            ['icon' => 'aduan', 'label' => 'E-Aduan', 'value' => $activeReports, 'note' => 'open or in progress', 'action' => 'Review reports', 'route' => 'admin.aduan.index', 'href' => route('admin.aduan.index', ['tab' => 'active']), 'queue' => true],
            ['icon' => 'audit', 'label' => 'Audit log', 'value' => null, 'note' => 'Every recorded action in the portal', 'action' => 'View audit log', 'route' => 'audit.index', 'queue' => false],
        ];
    @endphp

    <div class="row g-3 mb-4">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile + ['waiting' => $tile['queue'] && $tile['value'] > 0]])
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <section class="card dash-panel" aria-labelledby="week-title">
                @include('partials.panel-head', ['id' => 'week-title', 'title' => 'Events this week', 'icon' => 'calendar', 'all' => ['See all', route('calendar.index'), 'in the calendar']])
                <div class="card-body">
                    @include('partials.event-list', ['events' => $weekEvents, 'empty' => 'No events in the next seven days.', 'emptyLink' => ['Open the calendar', route('calendar.index')]])
                </div>
            </section>
        </div>
    </div>
@endsection
