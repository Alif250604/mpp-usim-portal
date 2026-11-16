@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <h1 class="h3 page-title mb-1">MPP Administrator dashboard</h1>
    <p class="text-secondary mb-4">Signed in as {{ auth()->user()->fullName() }} ({{ auth()->user()->email }}).</p>

    @php
        $awaiting = \App\Models\Proposal::whereIn('status', ['pending', 'under_review'])->count();
        $activeReports = \App\Models\EAduan::whereIn('status', ['open', 'in_progress'])->count();
        $openPrograms = \App\Models\VolunteerProgram::where('status', 'open')->count();
        $pendingLetters = \App\Models\LetterheadRequest::where('status', 'pending')->count();
        $published = \App\Models\Announcement::query()->activeFeed()->count();
        $drafts = \App\Models\Announcement::where('status', 'draft')->count();
    @endphp

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4">
            <div class="card stat-card module-tile {{ $awaiting ? 'border-warning' : '' }}">
                <div class="card-body">
                    <h2 class="h6 mb-1">Event proposals</h2>
                    <div class="stat-value">{{ $awaiting }}</div>
                    <div class="small text-secondary mb-2">awaiting a decision</div>
                    <a href="{{ route('admin.proposals.index') }}" class="btn btn-primary btn-sm">Review proposals</a>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="card stat-card module-tile {{ $pendingLetters ? 'border-warning' : '' }}">
                <div class="card-body">
                    <h2 class="h6 mb-1">Letterhead requests</h2>
                    <div class="stat-value">{{ $pendingLetters }}</div>
                    <div class="small text-secondary mb-2">waiting to be processed</div>
                    <a href="{{ route('admin.letterheads.index') }}" class="btn btn-primary btn-sm">Process requests</a>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="card stat-card module-tile">
                <div class="card-body">
                    <h2 class="h6 mb-1">Announcements</h2>
                    <div class="stat-value">{{ $published }}</div>
                    <div class="small text-secondary mb-2">in the student feed · {{ $drafts }} draft{{ $drafts === 1 ? '' : 's' }}</div>
                    <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline-primary btn-sm">Manage announcements</a>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="card stat-card module-tile">
                <div class="card-body">
                    <h2 class="h6 mb-1">Volunteer programs</h2>
                    <div class="stat-value">{{ $openPrograms }}</div>
                    <div class="small text-secondary mb-2">open for registration</div>
                    <a href="{{ route('admin.volunteer.index') }}" class="btn btn-outline-primary btn-sm">Manage programs</a>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="card stat-card module-tile {{ $activeReports ? 'border-warning' : '' }}">
                <div class="card-body">
                    <h2 class="h6 mb-1">E-Aduan</h2>
                    <div class="stat-value">{{ $activeReports }}</div>
                    <div class="small text-secondary mb-2">open or in progress</div>
                    <a href="{{ route('admin.aduan.index') }}" class="btn btn-primary btn-sm">Review reports</a>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="card module-tile">
                <div class="card-body">
                    <h2 class="h6 mb-1">Audit log</h2>
                    <a href="{{ route('audit.index') }}" class="btn btn-outline-primary btn-sm mt-1">View audit log</a>
                </div>
            </div>
        </div>
    </div>
@endsection
