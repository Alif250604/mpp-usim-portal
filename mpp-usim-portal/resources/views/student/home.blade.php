@extends('layouts.app')

@section('title', 'Home')

@section('content')
    {{-- Named for the page, not a greeting (22 Nov 2026). A signed-in student is always active, so no status badge. --}}
    <h1 class="h3 page-title mb-1">Home</h1>
    <p class="text-secondary mb-4">{{ auth()->user()->fullName() }} · only your own submissions and requests are shown here.</p>

    @php
        // Same lobby cards as the MPP Administrator dashboard (decided by the researcher, 20 Nov 2026):
        // the number leads, and a gold edge marks something the student must act on. Counts: HomeController::student.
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


    <div class="row g-3 mb-4">
        @foreach ($tiles as $tile)
            @include('partials.dash-tile', ['tile' => $tile])
        @endforeach
    </div>
    {{-- "Latest announcements" panel removed from the dashboard (decision 31, 24 Nov 2026); the Announcement menu and pages remain. --}}
@endsection
