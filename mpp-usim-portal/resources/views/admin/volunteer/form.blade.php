@extends('layouts.app')

@php $today = now()->setTimezone(config('app.display_timezone'))->toDateString(); @endphp

@section('title', 'Create volunteer program')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('admin.volunteer.index') }}">Volunteer programs</a></li>
            <li class="breadcrumb-item active" aria-current="page">New program</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-1">Create volunteer program</h1>
    <p class="text-secondary mb-4">The program opens for registration as soon as it is created.</p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Please correct the fields marked below. Nothing was saved.</div>
    @endif

    <form method="POST" action="{{ route('admin.volunteer.store') }}" class="card card-body max-w-48" enctype="multipart/form-data" novalidate>
        @csrf

        <div class="mb-3">
            <label for="title" class="form-label">Program title</label>
            <input type="text" id="title" name="title" maxlength="255" required value="{{ old('title') }}"
                   class="form-control @error('title') is-invalid @enderror">
            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="description" class="form-label">Description and volunteer duties</label>
            <textarea id="description" name="description" rows="6" maxlength="10000" required
                      class="form-control @error('description') is-invalid @enderror">{{ old('description') }}</textarea>
            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="venue" class="form-label">Venue</label>
            <input type="text" id="venue" name="venue" maxlength="255" required value="{{ old('venue') }}"
                   class="form-control @error('venue') is-invalid @enderror">
            @error('venue') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <label for="event_date" class="form-label">Event date</label>
                <input type="date" id="event_date" name="event_date" required min="{{ $today }}" value="{{ old('event_date') }}"
                       class="form-control @error('event_date') is-invalid @enderror">
                @error('event_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="deadline" class="form-label">Registration deadline</label>
                <input type="date" id="deadline" name="deadline" required min="{{ $today }}" value="{{ old('deadline') }}" aria-describedby="deadline-help"
                       class="form-control @error('deadline') is-invalid @enderror">
                <div id="deadline-help" class="form-text">Inclusive: open until 11:59 PM Malaysia time on this date.</div>
                @error('deadline') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="slots" class="form-label">Volunteer slots</label>
                <input type="number" id="slots" name="slots" required min="1" max="1000" value="{{ old('slots') }}"
                       class="form-control @error('slots') is-invalid @enderror">
                @error('slots') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        @include('admin.volunteer.partials.details-fields', ['program' => null])

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary" data-loading-text="Creating…">Open registration</button>
            <a href="{{ \App\Support\QueueReturn::url('admin.volunteer.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
