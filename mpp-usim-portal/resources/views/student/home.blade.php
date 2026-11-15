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
        $modules = [
            ['title' => 'Latest announcements', 'text' => 'Official MPP notices for the student body.', 'action' => 'View announcements'],
            ['title' => 'My proposals', 'text' => 'Submit Kertas Kerja and track their review status.', 'action' => 'Open my proposals'],
            ['title' => 'Letterhead requests', 'text' => 'Request an official MPP letterhead and download it once issued.', 'action' => 'Open letterhead'],
            ['title' => 'Volunteer programs', 'text' => 'Find MPP programs that need volunteers and register.', 'action' => 'Browse programs'],
            ['title' => 'My E-Aduan', 'text' => 'Submit a private complaint or feedback and follow its progress.', 'action' => 'Open E-Aduan'],
        ];
    @endphp

    <div class="row g-3">
        @foreach ($modules as $module)
            <div class="col-md-6 col-lg-4">
                <div class="card module-tile is-unavailable">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5">{{ $module['title'] }}</h2>
                        <p class="text-secondary flex-grow-1">{{ $module['text'] }}</p>
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm" disabled>{{ $module['action'] }}</button>
                            <span class="small text-secondary">Not available yet</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
