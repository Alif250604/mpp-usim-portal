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

    @include('partials.mpp-banner')
    <h1 class="h3 page-title mb-1">MPP Administrator dashboard</h1>
    <p class="text-secondary mb-4">{{ $waitingText }}</p>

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

    {{-- Decision 35 (26 Nov 2026): what to open first in each queue, and the week's events. --}}
    @php
        $urgentDays = $urgentLetter?->date_needed
            ? (int) \Carbon\CarbonImmutable::parse($today)->diffInDays(\Carbon\CarbonImmutable::parse($urgentLetter->date_needed->toDateString()), false)
            : null;
        $items = array_filter([
            $oldestProposal ? [
                'icon' => 'proposal', 'label' => 'Oldest proposal waiting',
                'title' => $oldestProposal->title, 'url' => route('admin.proposals.show', $oldestProposal),
                'meta' => $oldestProposal->user->fullName().' · submitted '.$oldestProposal->last_submitted_at->local()->format('j M Y'),
                'badge' => $oldestProposal->status === \App\Enums\ProposalStatus::UnderReview ? ['Under review', 'status-progress'] : ['Pending', 'status-action'],
            ] : null,
            $urgentLetter ? [
                'icon' => 'letterhead', 'label' => 'Most urgent letterhead request',
                'title' => 'Request from '.$urgentLetter->user->fullName(), 'url' => route('admin.letterheads.show', $urgentLetter),
                'meta' => $urgentLetter->date_needed ? 'Needed by '.$urgentLetter->date_needed->format('j M Y') : 'No date needed given',
                'badge' => $urgentDays !== null && $urgentDays < 0 ? ['Overdue', 'status-action'] : ($urgentDays !== null && $urgentDays <= 3 ? ['Due soon', 'status-action'] : null),
            ] : null,
            $urgentReport ? [
                'icon' => 'aduan', 'label' => 'E-Aduan to handle first',
                'title' => \Illuminate\Support\Str::limit($urgentReport->title, 60), 'url' => route('admin.aduan.show', $urgentReport),
                'meta' => $urgentReport->user->fullName().' · submitted '.$urgentReport->created_at->local()->format('j M Y'),
                'priority' => $urgentReport->priority,
            ] : null,
        ]);
    @endphp
    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <section class="card dash-panel" aria-labelledby="waiting-title">
                <div class="card-header"><h2 class="h6 mb-0" id="waiting-title">Waiting for you</h2></div>
                <div class="card-body">
                    @if ($items === [])
                        <div class="panel-empty text-center py-4"><p class="text-secondary mb-0">Nothing is waiting. New proposals, requests and reports will appear here.</p></div>
                    @else
                        <ul class="list-unstyled mb-0 event-list">
                            @foreach ($items as $item)
                                <li class="event-row is-link">
                                    <div class="event-icon" aria-hidden="true">@include('partials.icon', ['name' => $item['icon'], 'size' => 20])</div>
                                    <div class="flex-grow-1 min-w-0">
                                        <span class="d-block small text-secondary">{{ $item['label'] }}</span>
                                        <a href="{{ $item['url'] }}" class="event-title stretched-link">{{ $item['title'] }}</a>
                                        <span class="d-block small text-secondary">{{ $item['meta'] }}</span>
                                    </div>
                                    <div class="flex-shrink-0">
                                        @isset($item['priority'])
                                            @include('partials.aduan-priority', ['priority' => $item['priority']])
                                        @elseif (! empty($item['badge']))
                                            <span class="badge status-badge {{ $item['badge'][1] }}">{{ $item['badge'][0] }}</span>
                                        @endisset
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="card dash-panel" aria-labelledby="week-title">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h2 class="h6 mb-0 d-flex align-items-center gap-2" id="week-title">@include('partials.icon', ['name' => 'calendar', 'size' => 18])Events this week</h2>
                    <a href="{{ route('calendar.index') }}" class="small fw-semibold">See all<span class="visually-hidden"> in the calendar</span></a>
                </div>
                <div class="card-body">
                    @include('partials.event-list', ['events' => $weekEvents, 'empty' => 'No events in the next seven days.', 'emptyLink' => ['Open the calendar', route('calendar.index')]])
                </div>
            </section>
        </div>
    </div>
@endsection
