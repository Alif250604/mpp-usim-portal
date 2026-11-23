@extends('layouts.app')

@section('title', 'Review E-Aduan')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('admin.aduan.index') }}">E-Aduan reports</a></li>
            <li class="breadcrumb-item active" aria-current="page">Report #{{ $report->complaint_id }}</li>
        </ol>
    </nav>

    @php $closed = $report->status === \App\Enums\AduanStatus::Closed; @endphp
    @include('partials.detail-head', [
        'title' => $report->title,
        'badges' => ['partials.aduan-status' => ['status' => $report->status], 'partials.aduan-priority' => ['priority' => $report->priority]],
        'next' => match ($report->status) {
            \App\Enums\AduanStatus::Open => 'Start handling the report',
            \App\Enums\AduanStatus::InProgress => 'Record the outcome',
            \App\Enums\AduanStatus::Resolved => 'Close the report when nothing more is needed',
            default => null,
        },
        'nextTarget' => $closed ? null : 'status-panel',
        'back' => \App\Support\QueueReturn::url('admin.aduan.index'),
        'backLabel' => 'Back to E-Aduan reports',
    ])

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Submitted by</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Student</dt>
                        <dd class="col-sm-8">{{ $report->user->fullName() }}</dd>
                        <dt class="col-sm-4">Matric number</dt>
                        <dd class="col-sm-8">{{ $report->user->matric_no ?? '—' }}</dd>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8 mb-0 text-break">{{ $report->user->email }}</dd>
                    </dl>
                </div>
            </div>
            @include('aduan.partials.details', ['heading' => 'Issue'])
        </div>

        <div class="col-lg-5">
            <div class="card scroll-target" id="status-panel">
                <div class="card-header">Update status</div>
                <div class="card-body">
                    @if ($report->status === \App\Enums\AduanStatus::Closed)
                        <p class="mb-0">This report is closed. Closed reports cannot be reopened in this version.</p>
                    @else
                        <form method="POST" action="{{ route('admin.aduan.update', $report) }}" novalidate>
                            @csrf
                            {{-- What this form is showing; after a validation error keep the ORIGINAL values, never the newer ones. --}}
                            <input type="hidden" name="expected_status" value="{{ old('expected_status', $report->status->value) }}">
                            <input type="hidden" name="expected_revision" value="{{ old('expected_revision', $report->revision) }}">

                            <div class="mb-3">
                                <label for="priority" class="form-label">Priority</label>
                                <select id="priority" name="priority" class="form-select">
                                    @foreach (\App\Enums\AduanPriority::cases() as $p)
                                        <option value="{{ $p->value }}" @selected(old('priority', $report->priority->value) === $p->value)>{{ $p->label() }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="status" class="form-label">Status</label>
                                <select id="status" name="status" class="form-select @error('status') is-invalid @enderror">
                                    <option value="{{ $report->status->value }}">Keep as {{ $report->status->label() }}</option>
                                    @foreach ($next as $s)
                                        <option value="{{ $s->value }}" @selected(old('status') === $s->value)>{{ $s->label() }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if (in_array(\App\Enums\AduanStatus::Closed, $next, true) && $report->status !== \App\Enums\AduanStatus::Resolved)
                                <div class="mb-3">
                                    <label for="reason_code" class="form-label">Reason for closing <span class="text-secondary fw-normal">(only when closing without resolving)</span></label>
                                    <select id="reason_code" name="reason_code" aria-describedby="reason-help" class="form-select @error('reason_code') is-invalid @enderror">
                                        <option value="">Choose a reason</option>
                                        @foreach (config('portal.e_aduan_close_reasons') as $code => $label)
                                            <option value="{{ $code }}" @selected(old('reason_code') === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <div id="reason-help" class="form-text">Recorded in the audit log for accountability.</div>
                                    @error('reason_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif

                            <button type="submit" class="btn btn-primary w-100" data-loading-text="Saving…">Update status</button>
                            <div class="form-text">The student sees the new status the next time they open the report.</div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
