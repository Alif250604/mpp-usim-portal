{{-- Post-program report (decision 34, 26 Nov 2026), on the student's and the administrator's proposal page.
     Needs $proposal (with report.submitter loaded) and $canSubmitReport (policy submitReport; false for administrators).
     Shown only for approved proposals. The server checks everything again when the form is sent. --}}
@php $report = $proposal->report; @endphp
@if ($report)
    <section class="card mb-4" id="post-program-report" aria-labelledby="post-program-report-title">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h6 mb-0" id="post-program-report-title">Post-program report</h2>
            <span class="badge status-badge status-done">Submitted</span>
        </div>
        <div class="card-body">
            <p class="small text-secondary mb-3">
                Submitted by {{ $report->submitter?->fullName() ?? 'the organiser' }} on {{ $report->submitted_at->local()->format('j M Y, g:i A') }}
            </p>
            <h3 class="h6">Programme summary</h3>
            <p class="text-pre-line">{{ $report->summary }}</p>
            <h3 class="h6">Outcomes</h3>
            <p class="text-pre-line @if ($report->participants === null) mb-0 @endif">{{ $report->outcomes }}</p>
            @if ($report->participants !== null)
                <p class="mb-0"><span class="fw-semibold">Participants:</span> {{ number_format($report->participants) }}</p>
            @endif
        </div>
    </section>
@elseif ($proposal->status === \App\Enums\ProposalStatus::Approved)
    @if (! $proposal->eventHasEnded())
        <div class="alert alert-secondary" role="status" id="post-program-report">
            <strong class="d-block">Post-program report: not yet due</strong>
            {{ $canSubmitReport || auth()->user()->isActiveStudent() ? 'You can submit it' : 'The organiser can submit it' }}
            from the day after the event ({{ $proposal->event_date->format('j M Y') }}).
        </div>
    @elseif ($canSubmitReport)
        <section class="card mb-4 border-primary" id="post-program-report" aria-labelledby="post-program-report-title">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="h6 mb-0" id="post-program-report-title">Post-program report</h2>
                <span class="badge status-badge status-action">Due</span>
            </div>
            <div class="card-body">
                <p class="text-secondary">Your programme on {{ $proposal->event_date->format('j M Y') }} has taken place. Tell the MPP how it went. You can submit the report once; it cannot be edited afterwards.</p>
                <form method="POST" action="{{ route('proposals.report.store', $proposal) }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label for="report-summary" class="form-label">Programme summary <span class="text-danger" aria-hidden="true">*</span></label>
                        <textarea id="report-summary" name="summary" rows="5" maxlength="5000" required
                                  class="form-control @error('summary') is-invalid @enderror"
                                  aria-describedby="report-summary-hint @error('summary') report-summary-error @enderror">{{ old('summary') }}</textarea>
                        <div id="report-summary-hint" class="form-text">What took place: activities, date and venue, who attended.</div>
                        @error('summary')<div id="report-summary-error" class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="report-outcomes" class="form-label">Outcomes <span class="text-danger" aria-hidden="true">*</span></label>
                        <textarea id="report-outcomes" name="outcomes" rows="5" maxlength="5000" required
                                  class="form-control @error('outcomes') is-invalid @enderror"
                                  aria-describedby="report-outcomes-hint @error('outcomes') report-outcomes-error @enderror">{{ old('outcomes') }}</textarea>
                        <div id="report-outcomes-hint" class="form-text">What the programme achieved, and anything to improve next time.</div>
                        @error('outcomes')<div id="report-outcomes-error" class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="report-participants" class="form-label">Number of participants <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="number" id="report-participants" name="participants" min="0" max="100000" inputmode="numeric"
                               value="{{ old('participants') }}" class="form-control report-participants @error('participants') is-invalid @enderror"
                               @error('participants') aria-describedby="report-participants-error" @enderror>
                        @error('participants')<div id="report-participants-error" class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn-primary" data-loading-text="Submitting…"
                            data-confirm="Submit the post-program report for “{{ $proposal->title }}”? It cannot be edited after it is sent."
                            data-confirm-title="Submit post-program report" data-confirm-ok="Submit report" data-confirm-cancel="Keep editing">Submit post-program report</button>
                </form>
            </div>
        </section>
    @else
        <div class="alert alert-warning" role="status" id="post-program-report">
            <strong class="d-block">Post-program report: awaiting the organiser</strong>
            The programme took place on {{ $proposal->event_date->format('j M Y') }}. The organiser has not submitted the report yet.
        </div>
    @endif
@endif
