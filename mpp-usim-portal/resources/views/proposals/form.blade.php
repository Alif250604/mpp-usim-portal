@extends('layouts.app')

@php
    $revising = $proposal !== null;
    $upload = config('portal.uploads.proposal');
    $types = strtoupper(implode(', ', array_unique(array_values($upload['mimes']))));
    $maxMb = round($upload['max_kb'] / 1024);
    $value = fn (string $field, $fallback = null) => old($field, $revising ? $fallback : null);
@endphp

@section('title', $revising ? 'Revise proposal' : 'Submit event proposal')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('proposals.index') }}">My event proposals</a></li>
            @if ($revising)
                <li class="breadcrumb-item"><a href="{{ route('proposals.show', $proposal) }}">{{ $proposal->title }}</a></li>
            @endif
            <li class="breadcrumb-item active" aria-current="page">{{ $revising ? 'Revise' : 'New proposal' }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <h1 class="h3 page-title mb-0">{{ $revising ? 'Revise proposal' : 'Submit event proposal' }}</h1>
        @if ($revising) @include('partials.proposal-status', ['status' => $proposal->status]) @endif
    </div>
    @if (! $revising && isset($phase))
        <div class="alert alert-info" role="status">You are submitting into <strong>{{ $phase->name }}</strong> ({{ lcfirst($phase->state()['label']) }}).</div>
    @elseif ($revising)
        <div class="alert alert-info" role="status">This proposal is in <strong>{{ $proposal->phase->name }}</strong>. A revision stays in the same phase, even after the phase has closed.</div>
    @endif
    <p class="text-secondary mb-4">All fields are required. Your proposal is saved as <strong>Pending</strong> until an MPP administrator reviews it.</p>

    @if ($revising && $latestReview)
        <div class="alert alert-warning" role="note">
            <h2 class="h6 mb-1">Administrator comment (version {{ $latestReview->submission_version }})</h2>
            <div class="text-pre-line">{{ $latestReview->comments }}</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            Please correct the {{ $errors->count() === 1 ? 'field' : $errors->count().' fields' }} marked below. Nothing was submitted.
            @if ($errors->has('document') || old('title'))
                <span class="d-block small mt-1">For security, browsers do not keep a selected file after an error — please choose the file again.</span>
            @endif
        </div>
    @endif

    <form method="POST" enctype="multipart/form-data" class="card card-body"
          action="{{ $revising ? route('proposals.resubmit', $proposal) : route('proposals.store') }}" novalidate>
        @csrf
        @if ($revising)
            <input type="hidden" name="expected_version" value="{{ $proposal->submission_version }}">
        @endif

        <div class="mb-3">
            <label for="title" class="form-label">Event title</label>
            <input type="text" id="title" name="title" maxlength="255" required
                   value="{{ $value('title', $proposal?->title) }}"
                   class="form-control @error('title') is-invalid @enderror">
            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="category" class="form-label">Category</label>
                <select id="category" name="category" required class="form-select @error('category') is-invalid @enderror">
                    <option value="">Choose a category</option>
                    @foreach (config('portal.proposal_categories') as $category)
                        <option value="{{ $category }}" @selected($value('category', $proposal?->category) === $category)>{{ $category }}</option>
                    @endforeach
                </select>
                @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="budget" class="form-label">Estimated budget (RM)</label>
                <input type="text" id="budget" name="budget" inputmode="decimal" required placeholder="0.00"
                       value="{{ $value('budget', $proposal?->budget) }}"
                       class="form-control @error('budget') is-invalid @enderror">
                @error('budget') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="event_date" class="form-label">Event date</label>
                @php $earliest = \App\Http\Requests\ProposalFormRequest::earliestEventDate(); @endphp
                <input type="date" id="event_date" name="event_date" required min="{{ $earliest }}"
                       value="{{ $value('event_date', $proposal?->event_date?->toDateString()) }}"
                       aria-describedby="event-date-help"
                       class="form-control @error('event_date') is-invalid @enderror">
                <div id="event-date-help" class="form-text">
                    At least {{ config('portal.proposal_min_notice_days') }} days' notice: on or after {{ \Illuminate\Support\Carbon::parse($earliest)->format('j M Y') }}.
                </div>
                @error('event_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="venue" class="form-label">Venue</label>
                <input type="text" id="venue" name="venue" maxlength="255" required
                       value="{{ $value('venue', $proposal?->venue) }}"
                       class="form-control @error('venue') is-invalid @enderror">
                @error('venue') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="mb-3">
            <label for="description" class="form-label">Description and objectives</label>
            <textarea id="description" name="description" rows="5" maxlength="10000" required
                      class="form-control @error('description') is-invalid @enderror">{{ $value('description', $proposal?->description) }}</textarea>
            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-4">
            <label for="document" class="form-label">
                {{ $revising ? 'Corrected Kertas Kerja (optional)' : 'Kertas Kerja document' }}
            </label>
            <input type="file" id="document" name="document" {{ $revising ? '' : 'required' }}
                   accept="{{ implode(',', array_map(fn ($e) => '.'.$e, array_unique(array_values($upload['mimes'])))) }}"
                   aria-describedby="document-help"
                   class="form-control @error('document') is-invalid @enderror">
            <div id="document-help" class="form-text">
                One file, {{ $types }}, up to {{ $maxMb }} MB.
                @if ($revising)
                    Leave empty to keep your current file{{ $currentFiles->isNotEmpty() ? ' ('.$currentFiles->first()->file_name.')' : '' }}.
                @endif
            </div>
            @error('document') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary" data-loading-text="{{ $revising ? 'Resubmitting proposal…' : 'Submitting proposal…' }}">
                {{ $revising ? 'Resubmit proposal' : 'Submit proposal' }}
            </button>
            <a href="{{ $revising ? route('proposals.show', $proposal) : route('proposals.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>

    {{-- Reference files after the form: phase and required fields come first (UI pass, 24 Nov 2026). --}}
    <div class="mt-4">@include('partials.proposal-documents')</div>
@endsection
