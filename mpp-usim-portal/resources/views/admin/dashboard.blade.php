@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <h1 class="h3 page-title mb-1">MPP Administrator dashboard</h1>
    <p class="text-secondary mb-4">Signed in as {{ auth()->user()->fullName() }} ({{ auth()->user()->portal_id }}).</p>

    @php
        $modules = ['Event proposals', 'Letterhead requests', 'Announcements', 'Volunteer programs', 'E-Aduan'];
    @endphp

    <div class="row g-3 mb-4">
        @foreach ($modules as $module)
            <div class="col-sm-6 col-lg-4">
                <div class="card module-tile is-unavailable">
                    <div class="card-body">
                        <h2 class="h6 mb-1">{{ $module }}</h2>
                        <span class="small text-secondary">Not available yet</span>
                    </div>
                </div>
            </div>
        @endforeach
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
