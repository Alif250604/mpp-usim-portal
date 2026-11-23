@extends('layouts.app')

@section('title', 'E-Aduan report')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('aduan.index') }}">My E-Aduan reports</a></li>
            <li class="breadcrumb-item active" aria-current="page">Report #{{ $report->complaint_id }}</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-3">{{ $report->title }}</h1>

    {{-- The latest outcome leads, with the status said once and when it last changed (UI pass, 24 Nov 2026). --}}
    @php $updated = $report->updated_at->local()->format('j M Y, g:i A'); @endphp
    @switch($report->status)
        @case(\App\Enums\AduanStatus::Open)
            <div class="alert alert-secondary outcome-alert" role="status"><strong class="d-block">Status: Open · updated {{ $updated }}</strong> Your report is waiting for an MPP administrator. It is visible only to you and MPP administrators.</div>
            @break
        @case(\App\Enums\AduanStatus::InProgress)
            <div class="alert alert-info outcome-alert" role="status"><strong class="d-block">Status: In progress · updated {{ $updated }}</strong> An MPP administrator is handling your report. There is no need to submit it again.</div>
            @break
        @case(\App\Enums\AduanStatus::Resolved)
            <div class="alert alert-success outcome-alert" role="status"><strong class="d-block">Status: Resolved · updated {{ $updated }}</strong> The MPP has recorded this report as resolved.</div>
            @break
        @case(\App\Enums\AduanStatus::Closed)
            <div class="alert alert-dark outcome-alert" role="status"><strong class="d-block">Status: Closed · updated {{ $updated }}</strong> This report has reached its outcome and is now closed.</div>
            @break
    @endswitch

    <div class="max-w-52">
        @include('aduan.partials.details', ['heading' => 'My original report'])
    </div>
@endsection
