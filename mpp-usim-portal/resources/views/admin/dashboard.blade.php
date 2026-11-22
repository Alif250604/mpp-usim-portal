@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        $awaiting = \App\Models\Proposal::whereIn('status', ['pending', 'under_review'])->count();
        $activeReports = \App\Models\EAduan::whereIn('status', ['open', 'in_progress'])->count();
        $openPrograms = \App\Models\VolunteerProgram::where('status', 'open')->count();
        $pendingLetters = \App\Models\LetterheadRequest::where('status', 'pending')->count();
        $published = \App\Models\Announcement::query()->activeFeed()->count();
        $drafts = \App\Models\Announcement::where('status', 'draft')->count();

        $waiting = array_filter([
            $awaiting ? $awaiting.' '.($awaiting === 1 ? 'proposal' : 'proposals') : null,
            $pendingLetters ? $pendingLetters.' letterhead '.($pendingLetters === 1 ? 'request' : 'requests') : null,
            $activeReports ? $activeReports.' E-Aduan '.($activeReports === 1 ? 'report' : 'reports') : null,
        ]);
        $waitingText = $waiting === [] ? 'Nothing is waiting for a decision.'
            : 'Waiting for you: '.\Illuminate\Support\Arr::join($waiting, ', ', ' and ').'.';
    @endphp

    <h1 class="h3 page-title mb-1">MPP Administrator dashboard</h1>
    <p class="text-secondary mb-4">{{ $waitingText }}</p>

    @php
        // Option C, decided by the researcher (20 Nov 2026): the number leads; a gold edge marks waiting work.
        $tiles = [
            ['icon' => 'proposal', 'label' => 'Event proposals', 'value' => $awaiting, 'note' => 'awaiting a decision', 'action' => 'Review proposals', 'route' => 'admin.proposals.index', 'queue' => true],
            ['icon' => 'letterhead', 'label' => 'Letterhead requests', 'value' => $pendingLetters, 'note' => 'waiting to be processed', 'action' => 'Process requests', 'route' => 'admin.letterheads.index', 'queue' => true],
            ['icon' => 'announcement', 'label' => 'Announcements', 'value' => $published, 'note' => 'in the student feed · '.$drafts.' draft'.($drafts === 1 ? '' : 's'), 'action' => 'Manage announcements', 'route' => 'admin.announcements.index', 'queue' => false],
            ['icon' => 'volunteer', 'label' => 'Volunteer programs', 'value' => $openPrograms, 'note' => 'open for registration', 'action' => 'Manage programs', 'route' => 'admin.volunteer.index', 'queue' => false],
            ['icon' => 'aduan', 'label' => 'E-Aduan', 'value' => $activeReports, 'note' => 'open or in progress', 'action' => 'Review reports', 'route' => 'admin.aduan.index', 'queue' => true],
            ['icon' => 'audit', 'label' => 'Audit log', 'value' => null, 'note' => 'Every recorded action in the portal', 'action' => 'View audit log', 'route' => 'audit.index', 'queue' => false],
        ];
    @endphp

    <div class="row g-3 mb-4">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile + ['waiting' => $tile['queue'] && $tile['value'] > 0]])
        @endforeach
    </div>
@endsection
