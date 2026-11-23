@extends('layouts.app')

@section('title', 'Forms and templates')

{{-- Official forms and templates that students download in Word format (decision 29, 23 Nov 2026). --}}
@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'word', 'size' => 22])</span>Forms and templates</h1>
    <p class="text-secondary mb-4">
        Students download these Word documents on their proposal and letterhead pages. Upload a new version when MPP or JkPA changes a form;
        the earlier version is kept on record and is no longer offered. Hide a document to withdraw it without replacing it.
    </p>

    @foreach ($groups as $key => $group)
        <section class="card mb-4" aria-labelledby="group-{{ $key }}">
            <div class="card-header bg-transparent"><h2 id="group-{{ $key }}" class="h5 mb-0">{{ $group['label'] }}</h2></div>
            @if ($group['current']->isEmpty())
                <div class="card-body text-secondary">No documents yet. Upload one below.</div>
            @else
                <table class="table table-stack mb-0">
                    <caption class="visually-hidden">{{ $group['label'] }}</caption>
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Document</th>
                        <th scope="col">Uploaded</th>
                        <th scope="col">Students</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($group['current'] as $doc)
                        <tr>
                            <td data-label="Document">
                                <a href="{{ route('documents.download', $doc) }}" class="fw-semibold">{{ $doc->title }}</a>
                                <span class="d-block text-secondary small">{{ $doc->file_name }} · {{ $doc->sizeLabel() }} · order {{ $doc->sort_order }}</span>
                                @error('replacement_'.$doc->document_id)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            </td>
                            <td data-label="Uploaded" class="text-nowrap">{{ $doc->created_at->local()->format('j M Y') }}<span class="d-block text-secondary small">{{ $doc->uploader?->fullName() }}</span></td>
                            <td data-label="Students">
                                @if ($doc->isActive())
                                    <span class="badge status-badge status-done">Offered</span>
                                @else
                                    <span class="badge status-badge status-closed">Hidden</span>
                                @endif
                            </td>
                            <td class="cell-actions text-end">
                                <div class="dropdown">
                                    <button type="button" class="btn btn-outline-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                        Manage<span class="visually-hidden"> {{ $doc->title }}</span>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end p-3 min-w-18">
                                        <form method="POST" action="{{ route('admin.documents.replace', $doc) }}" enctype="multipart/form-data">
                                            @csrf
                                            <label for="replacement-{{ $doc->document_id }}" class="form-label small fw-semibold">Upload a new version (.docx)</label>
                                            <input type="file" id="replacement-{{ $doc->document_id }}" name="replacement" accept=".docx" required class="form-control form-control-sm mb-2">
                                            <button type="submit" class="btn btn-primary btn-sm w-100" data-loading-text="Uploading…">Replace</button>
                                        </form>
                                        <hr class="my-2">
                                        <form method="POST" action="{{ route('admin.documents.visibility', $doc) }}">
                                            @csrf
                                            <input type="hidden" name="hidden" value="{{ $doc->isActive() ? 1 : 0 }}">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm w-100"
                                                    @if ($doc->isActive()) data-confirm="Hide {{ $doc->title }}? Students will no longer see it." @endif>
                                                {{ $doc->isActive() ? 'Hide from students' : 'Offer to students again' }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @if ($group['earlier']->isNotEmpty())
                <details class="card-footer bg-transparent small">
                    <summary class="text-secondary">Earlier versions ({{ $group['earlier']->count() }})</summary>
                    <ul class="list-unstyled mb-0 mt-2">
                        @foreach ($group['earlier'] as $old)
                            <li class="mb-1"><a href="{{ route('documents.download', $old) }}">{{ $old->title }}</a>
                                <span class="text-secondary">· {{ $old->file_name }} · uploaded {{ $old->created_at->local()->format('j M Y') }} by {{ $old->uploader?->fullName() }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endforeach

    <section class="card card-body max-w-48" aria-labelledby="upload-title">
        <h2 id="upload-title" class="h5">Upload a document</h2>
        @if ($errors->hasAny(['category', 'title', 'sort_order', 'document']))
            <div class="alert alert-danger" role="alert">Please correct the fields marked below. Nothing was uploaded.
                <span class="d-block small mt-1">Browsers do not keep a selected file after an error — please choose it again.</span></div>
        @endif
        <form method="POST" action="{{ route('admin.documents.store') }}" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="mb-3">
                <label for="category" class="form-label">Offered on</label>
                <select id="category" name="category" required class="form-select @error('category') is-invalid @enderror">
                    <option value="">Choose where students see it</option>
                    @foreach (\App\Models\TemplateDocument::CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-9">
                    <label for="title" class="form-label">Name students see</label>
                    <input type="text" id="title" name="title" maxlength="150" required value="{{ old('title') }}" placeholder="MPP01 Permohonan mengadakan program"
                           class="form-control @error('title') is-invalid @enderror">
                    @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label for="sort_order" class="form-label">Order</label>
                    <input type="number" id="sort_order" name="sort_order" min="0" max="999" value="{{ old('sort_order', 0) }}"
                           class="form-control @error('sort_order') is-invalid @enderror">
                    @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
            <div class="mb-4">
                <label for="document" class="form-label">Word file</label>
                <input type="file" id="document" name="document" accept=".docx" required aria-describedby="document-help"
                       class="form-control @error('document') is-invalid @enderror">
                <div id="document-help" class="form-text">Word (.docx) only, up to {{ round($upload['max_kb'] / 1024) }} MB.</div>
                @error('document') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div><button type="submit" class="btn btn-primary" data-loading-text="Uploading…">Upload</button></div>
        </form>
    </section>
@endsection
