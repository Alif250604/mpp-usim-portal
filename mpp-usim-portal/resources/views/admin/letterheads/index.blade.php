@extends('layouts.app')

@section('title', 'Letterhead requests')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'letterhead', 'size' => 22])</span>Letterhead requests</h1>
            <p class="text-secondary mb-0">Pending requests are listed by the date needed, most urgent first.</p>
        </div>
        {{-- Full report of every request (decided by the researcher, 20 Nov 2026). --}}
        <a href="{{ route('admin.letterheads.report') }}" class="btn btn-outline-primary">Download full report (Excel/CSV)</a>
    </div>

    <ul class="nav nav-pills mb-3 flex-wrap gap-1" aria-label="Filter by status">
        @foreach (['pending' => 'Pending', 'issued' => 'Issued', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif
                   href="{{ route('admin.letterheads.index', array_filter(['tab' => $key, 'q' => $search])) }}">{{ $label }}@if ($key !== 'all') ({{ $counts[$key] ?? 0 }})@endif</a>
            </li>
        @endforeach
    </ul>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'admin.letterheads.index', 'label' => 'Search letterhead requests', 'placeholder' => 'Student, matric number, template, purpose or request number', 'term' => $search, 'keep' => ['tab' => $tab], 'results' => $requests])

    @if ($requests->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'admin.letterheads.index', 'term' => $search, 'noun' => 'letterhead requests', 'keep' => ['tab' => $tab]])
    @elseif ($requests->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No requests here</h2>
            <p class="text-secondary mb-0">{{ $tab === 'pending' ? 'There are no letterhead requests waiting to be processed.' : 'No requests match this filter.' }}</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col">Template</th>
                        <th scope="col">Date needed</th>
                        <th scope="col">Requested</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($requests as $r)
                        @php $urgent = $r->status === \App\Enums\LetterheadStatus::Pending && $r->date_needed && $r->date_needed->lte(now()->setTimezone(config('app.display_timezone'))->addDays(3)->startOfDay()); @endphp
                        <tr>
                            <td data-label="Student" class="fw-semibold">{{ $r->user->fullName() }}</td>
                            <td data-label="Template">{{ config('portal.letterhead_templates')[$r->template_type] ?? \Illuminate\Support\Str::headline($r->template_type) }}</td>
                            <td data-label="Date needed">
                                {{ $r->date_needed?->format('j M Y') ?? '—' }}
                                @if ($urgent) <span class="badge status-badge status-action ms-1">Due soon</span> @endif
                            </td>
                            <td data-label="Requested">{{ $r->created_at->local()->format('j M Y') }}</td>
                            <td data-label="Status">@include('partials.letterhead-status', ['status' => $r->status])</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('admin.letterheads.show', $r) }}" class="btn btn-sm {{ $r->status === \App\Enums\LetterheadStatus::Pending ? 'btn-primary' : 'btn-outline-primary' }}">
                                    {{ $r->status === \App\Enums\LetterheadStatus::Pending ? 'Process' : 'Open' }}<span class="visually-hidden">: request from {{ $r->user->fullName() }}</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $requests->links() }}</div>
    @endif

    {{-- The same templates students download (decision 29); managed under Document. --}}
    <div class="mt-4">@include('partials.letterhead-templates')</div>
@endsection
