@extends('layouts.app')

@section('title', $phase->name.' report')

{{-- Phase report: the events in a phase and their budget (decided by the researcher, 20 Nov 2026). Prints cleanly. --}}
@section('content')
    <nav aria-label="breadcrumb" class="no-print">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.proposals.index', ['status' => 'all', 'phase' => $phase->phase_id]) }}">Event proposals</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $phase->name }} report</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h3 page-title mb-1">{{ $phase->name }}: event proposals and budget</h1>
            <p class="text-secondary mb-0">Majlis Perwakilan Pelajar USIM · {{ $phase->timeline() }} · prepared {{ now()->setTimezone(config('app.display_timezone'))->format('d M Y, g:i A') }}</p>
        </div>
        <div class="d-flex gap-2 no-print">
            <button type="button" class="btn btn-outline-primary" data-print>Print</button>
            <a href="{{ route('admin.phases.download', $phase) }}" class="btn btn-primary">Download (Excel/CSV)</a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="card stat-card h-100"><div class="card-body"><div class="small text-secondary">Events</div><div class="stat-value">{{ $totals['count'] }}</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card stat-card h-100"><div class="card-body"><div class="small text-secondary">Approved</div><div class="stat-value">{{ $totals['approved_count'] }}</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card stat-card h-100"><div class="card-body"><div class="small text-secondary">Total budget</div><div class="stat-value fs-4">RM {{ number_format($totals['all'], 2) }}</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card stat-card h-100"><div class="card-body"><div class="small text-secondary">Approved budget</div><div class="stat-value fs-4">RM {{ number_format($totals['approved'], 2) }}</div></div></div></div>
    </div>

    @if ($proposals->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No proposals in {{ $phase->name }} yet</h2>
            <p class="text-secondary mb-0">Open a proposal and choose this phase under "Phase" to add it.</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <caption class="visually-hidden">Events in {{ $phase->name }} with their budget</caption>
                    <thead class="table-light">
                    <tr>
                        <th scope="col">No.</th>
                        <th scope="col">Event title</th>
                        <th scope="col">Applicant</th>
                        <th scope="col">Category</th>
                        <th scope="col">Event date</th>
                        <th scope="col">Venue</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Budget (RM)</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($proposals as $i => $p)
                        <tr>
                            <td data-label="No.">{{ $i + 1 }}</td>
                            <td data-label="Event title" class="fw-semibold"><a href="{{ route('admin.proposals.show', $p) }}">{{ $p->title }}</a></td>
                            <td data-label="Applicant">{{ $p->user->fullName() }}</td>
                            <td data-label="Category">{{ $p->category }}</td>
                            <td data-label="Event date" class="text-nowrap">{{ $p->event_date->format('d M Y') }}</td>
                            <td data-label="Venue">{{ $p->venue }}</td>
                            <td data-label="Status">@include('partials.proposal-status', ['status' => $p->status])</td>
                            <td data-label="Budget (RM)" class="text-end text-nowrap">{{ number_format((float) $p->budget, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="7" class="text-end">Total budget (all proposals)</td>
                        <td data-label="Total budget" class="text-end text-nowrap">{{ number_format($totals['all'], 2) }}</td>
                    </tr>
                    <tr class="fw-semibold">
                        <td colspan="7" class="text-end">Approved budget</td>
                        <td data-label="Approved budget" class="text-end text-nowrap">{{ number_format($totals['approved'], 2) }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif
@endsection
