@extends('layouts.app')

@php
    $upload = config('portal.uploads.letterhead_request');
    $types = strtoupper(implode(', ', array_unique(array_values($upload['mimes']))));
    $earliest = \App\Http\Requests\LetterheadRequestForm::earliestDateNeeded();
@endphp

@section('title', 'Request MPP letterhead')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('letterheads.index') }}">My letterhead requests</a></li>
            <li class="breadcrumb-item active" aria-current="page">New request</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-1">Request MPP letterhead</h1>
    <p class="text-secondary mb-4">An MPP administrator prepares and issues the official letter. You will be able to download it here once it is issued.</p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            Please correct the fields marked below. Nothing was submitted.
            @if ($errors->has('attachments') || $errors->has('attachments.*'))
                <span class="d-block small mt-1">Browsers do not keep selected files after an error — please choose them again.</span>
            @endif
        </div>
    @endif

    @include('partials.letterhead-templates')

    <form method="POST" action="{{ route('letterheads.store') }}" enctype="multipart/form-data" class="card card-body max-w-48" novalidate>
        @csrf

        <div class="row g-3 mb-3">
            <div class="col-md-7">
                <label for="template_type" class="form-label">Template type</label>
                <select id="template_type" name="template_type" required class="form-select @error('template_type') is-invalid @enderror">
                    <option value="">Choose the type of letter</option>
                    @foreach (config('portal.letterhead_templates') as $key => $label)
                        <option value="{{ $key }}" @selected(old('template_type') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('template_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-5">
                <label for="date_needed" class="form-label">Date needed</label>
                <input type="date" id="date_needed" name="date_needed" required min="{{ $earliest }}" value="{{ old('date_needed') }}"
                       aria-describedby="date-needed-help"
                       class="form-control @error('date_needed') is-invalid @enderror">
                <div id="date-needed-help" class="form-text">
                    At least {{ config('portal.letterhead_min_notice_working_days') }} working days: on or after {{ \Illuminate\Support\Carbon::parse($earliest)->format('j M Y') }}.
                </div>
                @error('date_needed') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="mb-3">
            <label for="purpose" class="form-label">Purpose and recipient</label>
            <textarea id="purpose" name="purpose" rows="5" maxlength="5000" required aria-describedby="purpose-help"
                      class="form-control @error('purpose') is-invalid @enderror">{{ old('purpose') }}</textarea>
            <div id="purpose-help" class="form-text">What the letter is for and who it is addressed to (organisation, name/position, address if known).</div>
            @error('purpose') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-4">
            <label for="attachments" class="form-label">Supporting documents <span class="text-secondary fw-normal">(optional)</span></label>
            <input type="file" id="attachments" name="attachments[]" multiple aria-describedby="attachments-help"
                   accept="{{ implode(',', array_map(fn ($e) => '.'.$e, array_unique(array_values($upload['mimes'])))) }}"
                   class="form-control @error('attachments') is-invalid @enderror @error('attachments.*') is-invalid @enderror">
            <div id="attachments-help" class="form-text">Up to {{ $upload['max_files'] }} files, {{ $types }}, {{ round($upload['max_kb'] / 1024) }} MB each. For example, an approved Kertas Kerja.</div>
            @error('attachments') <div class="invalid-feedback">{{ $message }}</div> @enderror
            @foreach ($errors->get('attachments.*') as $messages)
                <div class="invalid-feedback d-block">{{ $messages[0] }}</div>
            @endforeach
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary" data-loading-text="Sending request…">Submit request</button>
            <a href="{{ route('letterheads.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
