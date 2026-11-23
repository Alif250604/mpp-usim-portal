@extends('layouts.app')

@php
    $editing = $announcement !== null;
    $isDraft = ! $editing || $announcement->status === \App\Enums\AnnouncementStatus::Draft;
    $expiryValue = old('expires_at', $announcement?->expires_at?->local()->format('Y-m-d\TH:i'));
@endphp

@section('title', $editing ? 'Edit announcement' : 'Create announcement')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('admin.announcements.index') }}">Manage announcements</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $editing ? 'Edit' : 'New announcement' }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <h1 class="h3 page-title mb-0">{{ $editing ? 'Edit announcement' : 'Announcement editor' }}</h1>
        @if ($editing)
            <span class="badge status-badge {{ \App\Support\StatusTone::css('announcement', $announcement->status) }}">{{ $announcement->status->label() }}</span>
        @endif
    </div>
    <p class="text-secondary mb-4">
        @if ($isDraft)
            Students see this notice only after you publish it. Publishing puts it at the top of the campus feed.
        @else
            This notice is published. Your changes appear in the feed on the next page load; its publication time stays the same.
        @endif
    </p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Please correct the fields marked below. Nothing was saved.</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <form method="POST" class="card card-body" enctype="multipart/form-data" novalidate
                  action="{{ $editing ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}">
                @csrf
                @if ($editing)
                    @method('PUT')
                    {{-- The revision this editor loaded; after a validation error keep the ORIGINAL one. --}}
                    <input type="hidden" name="expected_revision" value="{{ old('expected_revision', $announcement->revision) }}">
                @endif

                <div class="mb-3">
                    <label for="title" class="form-label">Title</label>
                    <input type="text" id="title" name="title" maxlength="255" required
                           value="{{ old('title', $announcement?->title) }}"
                           class="form-control @error('title') is-invalid @enderror">
                    @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="mb-3">
                    <label for="content" class="form-label">Announcement content</label>
                    <textarea id="content" name="content" rows="8" maxlength="20000" required aria-describedby="content-help"
                              class="form-control @error('content') is-invalid @enderror">{{ old('content', $announcement?->content) }}</textarea>
                    <div id="content-help" class="form-text">Plain text. Line breaks are kept; links and formatting code are shown as typed.</div>
                    @error('content') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="mb-3">
                    <label for="poster" class="form-label">{{ $announcement?->poster_attachment_id ? 'Replace poster' : 'Poster image' }} <span class="text-secondary fw-normal">(optional)</span></label>
                    @if ($announcement?->poster_attachment_id)
                        <div class="mb-2">
                            @include('partials.poster', ['attachmentId' => $announcement->poster_attachment_id, 'alt' => 'Current poster', 'class' => 'poster-preview rounded border'])
                        </div>
                    @endif
                    <input type="file" id="poster" name="poster" accept="image/jpeg,image/png,image/webp" aria-describedby="poster-help"
                           class="form-control @error('poster') is-invalid @enderror">
                    <div id="poster-help" class="form-text">JPG, PNG or WebP, up to 5 MB. Shown above the announcement text.</div>
                    @error('poster') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    @if ($announcement?->poster_attachment_id)
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="remove_poster" name="remove_poster" value="1" @checked(old('remove_poster'))>
                            <label class="form-check-label" for="remove_poster">Remove the current poster</label>
                        </div>
                    @endif
                </div>

                <div class="mb-3">
                    <label for="event_date" class="form-label">Event date <span class="text-secondary fw-normal">(optional)</span></label>
                    <input type="date" id="event_date" name="event_date" value="{{ old('event_date', $announcement?->event_date?->toDateString()) }}" aria-describedby="event-date-help"
                           class="form-control @error('event_date') is-invalid @enderror max-w-20">
                    <div id="event-date-help" class="form-text">If this notice is about an event, its day. The announcement then appears on the calendar on that day.</div>
                    @error('event_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="mb-4">
                    <label for="expires_at" class="form-label">Expiry date <span class="text-secondary fw-normal">(optional)</span></label>
                    <input type="datetime-local" id="expires_at" name="expires_at" value="{{ $expiryValue }}" aria-describedby="expiry-help"
                           class="form-control @error('expires_at') is-invalid @enderror max-w-20">
                    <div id="expiry-help" class="form-text">Malaysia time. After this moment the notice is hidden from the feed automatically. Leave empty for no expiry.</div>
                    @error('expires_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="d-flex flex-wrap gap-2">
                    @if ($isDraft)
                        <button type="submit" name="action" value="publish" class="btn btn-primary" data-loading-text="Publishing…"
                                data-confirm="Publish this announcement to all students now?" data-confirm-title="Publish announcement" data-confirm-ok="Publish now" data-confirm-cancel="Keep editing">Publish announcement</button>
                        <button type="submit" name="action" value="draft" class="btn btn-outline-primary" data-loading-text="Saving…">Save draft</button>
                    @else
                        <button type="submit" name="action" value="save" class="btn btn-primary" data-loading-text="Saving…">Save changes</button>
                    @endif
                    <a href="{{ \App\Support\QueueReturn::url('admin.announcements.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>

        @if ($editing)
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">Publication</div>
                    <div class="card-body">
                        <dl class="mb-0">
                            <dt>Status</dt>
                            <dd>{{ $announcement->status->label() }}</dd>
                            <dt>Published</dt>
                            <dd>{{ $announcement->published_at?->local()->format('j M Y, g:i A') ?? 'Not yet' }}</dd>
                            <dt>Author</dt>
                            <dd class="mb-0">{{ $announcement->author->fullName() }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
