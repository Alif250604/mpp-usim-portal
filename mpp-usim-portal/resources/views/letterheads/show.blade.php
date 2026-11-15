@extends('layouts.app')

@section('title', 'Letterhead request')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('letterheads.index') }}">My letterhead requests</a></li>
            <li class="breadcrumb-item active" aria-current="page">Request #{{ $letterhead->request_id }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 page-title mb-0">Letterhead request</h1>
        @include('partials.letterhead-status', ['status' => $letterhead->status])
    </div>

    @switch($letterhead->status)
        @case(\App\Enums\LetterheadStatus::Pending)
            <div class="alert alert-secondary">
                <strong>Request recorded — awaiting processing.</strong>
                An MPP administrator will prepare the letter. The download appears here once it is issued.
            </div>
            @break
        @case(\App\Enums\LetterheadStatus::Issued)
            <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><strong>Issued</strong> on {{ $letterhead->issued_at->local()->format('d M Y, g:i A') }}. Your official letter is ready.</span>
                <a href="{{ route('letterheads.download', $letterhead) }}" class="btn btn-primary">Download PDF</a>
            </div>
            @break
        @case(\App\Enums\LetterheadStatus::Rejected)
            <div class="alert alert-danger">
                <strong>Not issued.</strong> This request was rejected. Contact the MPP office if you need more information, or submit a new request.
            </div>
            @break
    @endswitch

    <div style="max-width: 52rem">@include('letterheads.partials.details')</div>

    <a href="{{ route('letterheads.index') }}" class="btn btn-outline-primary">Back to my requests</a>
@endsection
