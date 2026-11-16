@extends('layouts.app')

@php
    $upload = config('portal.uploads.e_aduan');
    $types = strtoupper(implode(', ', array_unique(array_values($upload['mimes']))));
@endphp

@section('title', 'Submit E-Aduan')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('aduan.index') }}">My E-Aduan reports</a></li>
            <li class="breadcrumb-item active" aria-current="page">New report</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-1">Submit new E-Aduan</h1>
    <p class="text-secondary mb-4">Describe the issue clearly. Your report is linked to your account and is visible only to you and MPP administrators.</p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            Please correct the fields marked below. Nothing was submitted.
            @if ($errors->has('attachments') || $errors->has('attachments.*'))
                <span class="d-block small mt-1">Browsers do not keep selected files after an error — please choose them again.</span>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('aduan.store') }}" enctype="multipart/form-data" class="card card-body" style="max-width: 48rem" novalidate>
        @csrf

        <div class="mb-3">
            <label for="title" class="form-label">Title</label>
            <input type="text" id="title" name="title" maxlength="255" required value="{{ old('title') }}"
                   placeholder="e.g. Broken street light near the library"
                   class="form-control @error('title') is-invalid @enderror">
            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="category" class="form-label">Category</label>
                <select id="category" name="category" required class="form-select @error('category') is-invalid @enderror">
                    <option value="">Choose a category</option>
                    @foreach (config('portal.e_aduan_categories') as $category)
                        <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
                @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="location" class="form-label">Location <span class="text-secondary fw-normal">(optional)</span></label>
                <input type="text" id="location" name="location" maxlength="255" value="{{ old('location') }}"
                       placeholder="Building, room or area"
                       class="form-control @error('location') is-invalid @enderror">
                @error('location') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea id="description" name="description" rows="6" maxlength="10000" required
                      class="form-control @error('description') is-invalid @enderror">{{ old('description') }}</textarea>
            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-4">
            <label for="attachments" class="form-label">Evidence <span class="text-secondary fw-normal">(optional)</span></label>
            <input type="file" id="attachments" name="attachments[]" multiple aria-describedby="attachments-help"
                   accept="{{ implode(',', array_map(fn ($e) => '.'.$e, array_unique(array_values($upload['mimes'])))) }}"
                   class="form-control @error('attachments') is-invalid @enderror @error('attachments.*') is-invalid @enderror">
            <div id="attachments-help" class="form-text">Up to {{ $upload['max_files'] }} files, {{ $types }}, {{ round($upload['max_kb'] / 1024) }} MB each — for example, a photo of the problem.</div>
            @error('attachments') <div class="invalid-feedback">{{ $message }}</div> @enderror
            @foreach ($errors->get('attachments.*') as $messages)
                <div class="invalid-feedback d-block">{{ $messages[0] }}</div>
            @endforeach
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary" data-loading-text="Submitting…">Submit E-Aduan</button>
            <a href="{{ route('aduan.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
