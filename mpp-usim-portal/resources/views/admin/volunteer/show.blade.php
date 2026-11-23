@extends('layouts.app')

@section('title', 'Program registrations')

@php
    $status = $program->status;
    $availability = $program->availabilityFor($taken);
@endphp

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('admin.volunteer.index', ['tab' => $status->value]) }}">Volunteer programs</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($program->title, 60) }}</li>
        </ol>
    </nav>

    @include('partials.detail-head', [
        'title' => $program->title,
        'badges' => ['partials.program-availability' => ['availability' => $availability]],
        'next' => match (true) {
            $status === \App\Enums\ProgramStatus::Open => 'Follow registrations; close recruitment when ready',
            $status === \App\Enums\ProgramStatus::Closed || $program->eventDateReached() => 'Mark the program completed after the event',
            default => null,
        },
        'nextTarget' => $status !== \App\Enums\ProgramStatus::Completed ? 'recruitment-panel' : null,
        'back' => \App\Support\QueueReturn::url('admin.volunteer.index', ['tab' => $status->value]),
        'backLabel' => 'Back to volunteer programs',
    ])

    <div class="row g-4">
        <div class="col-xl-9 col-lg-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Registered students</span>
                    <span class="d-flex flex-wrap align-items-center gap-3">
                        <span class="small text-secondary">{{ $taken }} of {{ $program->slots }} {{ \Illuminate\Support\Str::plural('place', $program->slots) }} taken</span>
                        @if ($registrations->isNotEmpty())
                            {{-- Participant list download (decided by the researcher, 20 Nov 2026). --}}
                            <a href="{{ route('admin.volunteer.download', $program) }}" class="btn btn-outline-primary btn-sm">Download list (Excel/CSV)</a>
                        @endif
                    </span>
                </div>
                @if ($registrations->isEmpty())
                    <div class="card-body text-secondary">No students have registered yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-stack mb-0">
                            <thead class="table-light">
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Name</th>
                                <th scope="col">Matric number</th>
                                <th scope="col">Faculty</th>
                                <th scope="col">Phone</th>
                                <th scope="col">Email</th>
                                <th scope="col">Registered</th>
                                <th scope="col">Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($registrations as $i => $reg)
                                <tr>
                                    <td data-label="#">{{ $i + 1 }}</td>
                                    <td data-label="Name" class="fw-semibold"><span class="d-inline-flex align-items-center gap-2">@include('partials.avatar', ['person' => $reg->user, 'size' => 28]){{ $reg->user->fullName() }}</span></td>
                                    <td data-label="Matric number">{{ $reg->user->matric_no ?? '—' }}</td>
                                    <td data-label="Faculty">{{ $reg->user->faculty ?? '—' }}</td>
                                    <td data-label="Phone" class="text-nowrap">{{ $reg->user->phoneForDisplay() ?? '—' }}</td>
                                    <td data-label="Email" class="text-break">{{ $reg->user->email }}</td>
                                    <td data-label="Registered">{{ $reg->registered_at->local()->format('j M Y, g:i A') }}</td>
                                    <td data-label="Status">{{ $reg->status->label() }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-xl-3 col-lg-4">
            <div class="card mb-4">
                <div class="card-header">Program</div>
                <div class="card-body">
                    <dl class="mb-0">
                        <dt>Venue</dt><dd>{{ $program->venue }}</dd>
                        <dt>Event date</dt><dd>{{ $program->event_date->format('j M Y') }}</dd>
                        <dt>Registration deadline</dt><dd>{{ $program->deadline->format('j M Y') }}</dd>
                        <dt>Program status</dt><dd>{{ $status->label() }}</dd>
                        <dt>Created by</dt><dd>{{ $program->creator->fullName() }}</dd>
                        <dt>Poster</dt>
                        <dd>
                            @if ($program->poster_attachment_id)
                                @include('partials.poster', ['attachmentId' => $program->poster_attachment_id, 'alt' => 'Current poster'])
                            @else
                                <span class="text-secondary">None</span>
                            @endif
                        </dd>
                        <dt>WhatsApp group</dt>
                        <dd class="mb-0 text-break">{{ $program->group_link ?? 'None' }}</dd>
                    </dl>
                </div>
            </div>

            @if ($status !== \App\Enums\ProgramStatus::Completed)
                <div class="card mb-4">
                    <div class="card-header">Poster and volunteer group</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.volunteer.details', $program) }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            @include('admin.volunteer.partials.details-fields', ['program' => $program, 'hasPoster' => $program->poster_attachment_id !== null])
                            @if ($program->poster_attachment_id)
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="remove_poster" name="remove_poster" value="1">
                                    <label class="form-check-label" for="remove_poster">Remove the current poster</label>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-outline-primary w-100" data-loading-text="Saving…">Save poster and group details</button>
                        </form>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">Capacity</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.volunteer.slots', $program) }}" class="d-flex gap-2 align-items-start" novalidate>
                            @csrf
                            <div class="flex-grow-1">
                                <label for="slots" class="visually-hidden">Volunteer slots</label>
                                <input type="number" id="slots" name="slots" min="{{ max(1, $taken) }}" max="1000" value="{{ old('slots', $program->slots) }}"
                                       class="form-control @error('slots') is-invalid @enderror">
                                @error('slots') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" class="btn btn-outline-primary" data-loading-text="Saving…">Update slots</button>
                        </form>
                        <div class="form-text">Cannot be lower than the {{ $taken }} place{{ $taken === 1 ? '' : 's' }} already taken.</div>
                    </div>
                </div>

                <div class="card scroll-target" id="recruitment-panel">
                    <div class="card-header">Recruitment</div>
                    <div class="card-body d-grid gap-2">
                        @if (\App\Models\EmailBroadcast::itemIsSendable($program))
                            {{-- Decision 30: e-mail this program to students, now or later. --}}
                            <a href="{{ route('admin.email.create', ['type' => 'volunteer_program', 'id' => $program->program_id]) }}" class="btn btn-outline-primary w-100">E-mail to students</a>
                        @endif
                        @if ($status === \App\Enums\ProgramStatus::Open)
                            <form method="POST" action="{{ route('admin.volunteer.status', $program) }}">
                                @csrf
                                <input type="hidden" name="expected_status" value="open">
                                <input type="hidden" name="status" value="closed">
                                <button type="submit" class="btn btn-outline-danger w-100" data-loading-text="Closing…"
                                        data-confirm="Close registration? Students who already registered keep their confirmed places." data-confirm-title="Close registration" data-confirm-ok="Close registration" data-confirm-cancel="Keep it open" data-confirm-danger>Close registration</button>
                            </form>
                        @endif
                        @if ($status === \App\Enums\ProgramStatus::Closed || $program->eventDateReached())
                            <form method="POST" action="{{ route('admin.volunteer.status', $program) }}">
                                @csrf
                                <input type="hidden" name="expected_status" value="{{ $status->value }}">
                                <input type="hidden" name="status" value="completed">
                                <button type="submit" class="btn btn-outline-secondary w-100" data-loading-text="Saving…"
                                        data-confirm="Mark this program as completed? Students can no longer register or cancel." data-confirm-title="Complete program" data-confirm-ok="Mark completed" data-confirm-cancel="Not yet">Mark program completed</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
