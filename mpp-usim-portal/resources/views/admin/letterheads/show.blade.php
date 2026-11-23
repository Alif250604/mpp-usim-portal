@extends('layouts.app')

@section('title', 'Process letterhead')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('admin.letterheads.index') }}">Letterhead requests</a></li>
            <li class="breadcrumb-item active" aria-current="page">Request #{{ $letterhead->request_id }}</li>
        </ol>
    </nav>

    @php $pending = $letterhead->status === \App\Enums\LetterheadStatus::Pending; @endphp
    @include('partials.detail-head', [
        'title' => 'Process letterhead',
        'badges' => ['partials.letterhead-status' => ['status' => $letterhead->status]],
        'next' => $pending ? 'Issue the letterhead or reject the request' : null,
        'nextTarget' => $pending ? 'issue-panel' : null,
        'back' => \App\Support\QueueReturn::url('admin.letterheads.index'),
        'backLabel' => 'Back to letterhead requests',
    ])

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Student</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Name</dt>
                        <dd class="col-sm-8">{{ $letterhead->user->fullName() }}</dd>
                        <dt class="col-sm-4">Matric number</dt>
                        <dd class="col-sm-8">{{ $letterhead->user->matric_no ?? '—' }}</dd>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8 mb-0 text-break">{{ $letterhead->user->email }}</dd>
                    </dl>
                </div>
            </div>
            @include('letterheads.partials.details')
        </div>

        <div class="col-lg-5">
            @if ($letterhead->status === \App\Enums\LetterheadStatus::Pending)
                @php $max = round(config('portal.uploads.letterhead_issued.max_kb') / 1024); @endphp
                <div class="card mb-4 scroll-target" id="issue-panel">
                    <div class="card-header">Issue letterhead</div>
                    <div class="card-body">
                        <p class="small text-secondary">Prepare the official letter outside the portal, then upload it here as a PDF. The student can download it as soon as it is issued.</p>
                        <form method="POST" action="{{ route('admin.letterheads.issue', $letterhead) }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            <div class="mb-3">
                                <label for="letter_pdf" class="form-label">Official letter (PDF)</label>
                                <input type="file" id="letter_pdf" name="letter_pdf" accept=".pdf,application/pdf" required aria-describedby="pdf-help"
                                       class="form-control @error('letter_pdf') is-invalid @enderror">
                                <div id="pdf-help" class="form-text">One PDF, up to {{ $max }} MB.</div>
                                @error('letter_pdf') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" class="btn btn-primary w-100" data-loading-text="Issuing…"
                                    data-confirm="Issue this letterhead to the student? The uploaded PDF becomes the official document." data-confirm-title="Issue letterhead" data-confirm-ok="Issue letterhead" data-confirm-cancel="Go back">Issue letterhead</button>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">Reject request</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.letterheads.reject', $letterhead) }}" novalidate>
                            @csrf
                            <div class="mb-3">
                                <label for="reason_code" class="form-label">Reason</label>
                                <select id="reason_code" name="reason_code" aria-describedby="reason-help"
                                        class="form-select @error('reason_code') is-invalid @enderror">
                                    <option value="">Choose a reason</option>
                                    @foreach (config('portal.letterhead_reject_reasons') as $code => $label)
                                        <option value="{{ $code }}" @selected(old('reason_code') === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div id="reason-help" class="form-text">Recorded in the audit log for accountability. The student sees only that the request was rejected.</div>
                                @error('reason_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" class="btn btn-outline-danger w-100" data-loading-text="Rejecting…"
                                    data-confirm="Reject this letterhead request? The student is told the reason you gave." data-confirm-title="Reject request" data-confirm-ok="Reject request" data-confirm-cancel="Go back" data-confirm-danger>Reject request</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-header">Outcome</div>
                    <div class="card-body">
                        @if ($letterhead->isIssued())
                            <p>Issued by <strong>{{ $letterhead->issuer->fullName() }}</strong> on {{ $letterhead->issued_at->local()->format('j M Y, g:i A') }}.</p>
                            <a href="{{ route('letterheads.download', $letterhead) }}" class="btn btn-outline-primary">Download issued PDF</a>
                        @else
                            <p class="mb-0">This request was rejected. The reason is recorded in the audit log.</p>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
