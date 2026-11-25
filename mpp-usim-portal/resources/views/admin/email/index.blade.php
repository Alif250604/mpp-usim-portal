@extends('layouts.app')

@section('title', 'E-mail to students')

{{-- MPP e-mails about announcements and volunteer programs (decision 30, 24 Nov 2026). --}}
@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'letterhead', 'size' => 22])</span>E-mail to students</h1>
    <p class="text-secondary mb-3">
        E-mail a published announcement or an open volunteer program to students, now or at a time you choose.
        To start, open the announcement list or a volunteer program and choose <strong>E-mail to students</strong>.
    </p>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4"><div class="card card-body h-100">
            <div class="small text-secondary">Students who get MPP e-mails</div>
            <div class="h4 mb-0">{{ $eligible }}</div>
            <div class="small text-secondary">Active, e-mail confirmed, not turned off in Settings.</div>
        </div></div>
        <div class="col-sm-6 col-lg-4"><div class="card card-body h-100">
            <div class="small text-secondary">Sent today (Malaysia time)</div>
            <div class="h4 mb-0">{{ $queuedToday }} <span class="fs-6 text-secondary">of {{ $cap }} a day</span></div>
            <div class="small text-secondary">Over the limit, the rest goes out the next day by itself.</div>
        </div></div>
    </div>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'admin.email.index', 'label' => 'Search e-mails to students', 'placeholder' => 'Announcement or program title, or who sent it', 'term' => $search, 'keep' => [], 'results' => $broadcasts])

    @if ($broadcasts->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'admin.email.index', 'term' => $search, 'noun' => 'e-mails', 'keep' => []])
    @elseif ($broadcasts->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No e-mails yet</h2>
            <p class="text-secondary mb-0">E-mails you send or schedule appear here with their progress.</p>
        </div>
    @else
        <div class="card">
            <table class="table table-stack mb-0">
                <caption class="visually-hidden">E-mails to students and their progress</caption>
                <thead class="table-light">
                <tr>
                    <th scope="col">About</th>
                    <th scope="col">Send time</th>
                    <th scope="col">Status</th>
                    <th scope="col">Progress</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($broadcasts as $b)
                    <tr>
                        <td data-label="About">
                            <span class="d-block small text-secondary">{{ $b->typeLabel() }}</span>
                            <span class="fw-semibold">{{ $b->itemTitle() }}</span>
                            <span class="d-block small text-secondary">by {{ $b->creator?->fullName() }}</span>
                        </td>
                        <td data-label="Send time" class="text-nowrap">{{ $b->scheduled_at->local()->format('j M Y, g:i A') }}</td>
                        <td data-label="Status">
                            <span class="badge status-badge {{ $b->statusClass() }}">{{ $b->statusLabel() }}</span>
                            @if ($b->cancel_reason === 'item_unavailable')
                                <span class="d-block small text-secondary">The item was no longer published or open.</span>
                            @endif
                        </td>
                        <td data-label="Progress" class="small">
                            @if ($b->recipients_total === null)
                                <span class="text-secondary">Not started</span>
                            @else
                                @php $waiting = $b->waitingCount(); $skipped = max(0, $b->recipients_total - $b->sent_count - $b->failed_count - $waiting); @endphp
                                {{ $b->sent_count }} of {{ $b->recipients_total }} sent
                                @if ($waiting) <span class="d-block text-secondary">{{ $waiting }} waiting</span> @endif
                                @if ($b->failed_count) <span class="d-block text-danger">{{ $b->failed_count }} failed</span> @endif
                                @if ($skipped) <span class="d-block text-secondary">{{ $skipped }} skipped (turned off or no longer active)</span> @endif
                            @endif
                        </td>
                        <td class="cell-actions text-end">
                            @if ($b->isEditable())
                                <div class="d-flex flex-wrap gap-2 justify-content-end">
                                    <a href="{{ route('admin.email.edit', $b) }}" class="btn btn-outline-primary btn-sm">Change time<span class="visually-hidden">: {{ $b->itemTitle() }}</span></a>
                                    <form method="POST" action="{{ route('admin.email.cancel', $b) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary btn-sm" data-confirm="Cancel this scheduled e-mail? Nothing will be sent." data-confirm-title="Cancel scheduled e-mail" data-confirm-ok="Cancel email" data-confirm-cancel="Keep scheduled" data-confirm-danger data-loading-text="Cancelling…">Cancel<span class="visually-hidden">: {{ $b->itemTitle() }}</span></button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $broadcasts->links() }}</div>
    @endif
@endsection
