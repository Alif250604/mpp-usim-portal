@extends('layouts.app')

@section('title', 'E-Aduan report')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('aduan.index') }}">My E-Aduan reports</a></li>
            <li class="breadcrumb-item active" aria-current="page">Report #{{ $report->complaint_id }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 page-title mb-0">{{ $report->title }}</h1>
        @include('partials.aduan-status', ['status' => $report->status])
    </div>

    @switch($report->status)
        @case(\App\Enums\AduanStatus::Open)
            <div class="alert alert-secondary"><strong>Submission recorded.</strong> Your report is waiting for an MPP administrator. It is visible only to you and MPP administrators.</div>
            @break
        @case(\App\Enums\AduanStatus::InProgress)
            <div class="alert alert-info"><strong>In progress.</strong> An MPP administrator is handling your report. There is no need to submit it again.</div>
            @break
        @case(\App\Enums\AduanStatus::Resolved)
            <div class="alert alert-success"><strong>Resolved.</strong> The MPP has recorded this report as resolved.</div>
            @break
        @case(\App\Enums\AduanStatus::Closed)
            <div class="alert alert-dark"><strong>Closed.</strong> This report has reached its outcome and is now closed.</div>
            @break
    @endswitch

    <div style="max-width: 52rem">
        @include('aduan.partials.details', ['heading' => 'My original report'])
        <p class="small text-secondary">Last updated {{ $report->updated_at->local()->format('d M Y, g:i A') }}.</p>
    </div>

    <a href="{{ route('aduan.index') }}" class="btn btn-outline-primary">Back to my reports</a>
@endsection
