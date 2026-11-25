@extends('layouts.app')

@section('title', 'My letterhead requests')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'letterhead', 'size' => 22])</span>My letterhead requests</h1>
            <p class="text-secondary mb-0">Official MPP letterheads you have requested. Issued letters stay here so you can download them again.</p>
        </div>
        {{-- One Request action: in the header when there is a list, in the empty state otherwise (UI pass, 24 Nov 2026). --}}
        @if ($requests->isNotEmpty() || $search !== '')
            <a href="{{ route('letterheads.create') }}" class="btn btn-primary">Request letterhead</a>
        @endif
    </div>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'letterheads.index', 'label' => 'Search my letterhead requests', 'placeholder' => 'Purpose, template, status or request number', 'term' => $search, 'keep' => [], 'results' => $requests])

    @if ($requests->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'letterheads.index', 'term' => $search, 'noun' => 'letterhead requests', 'keep' => []])
    @elseif ($requests->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No requests yet</h2>
            <p class="text-secondary">When you request an official MPP letterhead, it will appear here with its status.</p>
            <div><a href="{{ route('letterheads.create') }}" class="btn btn-primary">Request letterhead</a></div>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Purpose</th>
                        <th scope="col">Template</th>
                        <th scope="col">Requested</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($requests as $r)
                        <tr>
                            <td data-label="Purpose" class="fw-semibold">{{ \Illuminate\Support\Str::limit($r->purpose, 60) }}</td>
                            <td data-label="Template">{{ config('portal.letterhead_templates')[$r->template_type] ?? \Illuminate\Support\Str::headline($r->template_type) }}</td>
                            <td data-label="Requested">{{ $r->created_at->local()->format('j M Y') }}</td>
                            <td data-label="Status">@include('partials.letterhead-status', ['status' => $r->status])</td>
                            <td class="cell-actions text-end">
                                <div class="d-flex gap-1 justify-content-end flex-wrap">
                                    @if ($r->isIssued())
                                        <a href="{{ route('letterheads.download', $r) }}" class="btn btn-primary btn-sm">Download PDF</a>
                                    @endif
                                    <a href="{{ route('letterheads.show', $r) }}" class="btn btn-outline-primary btn-sm">{{ $r->isIssued() ? 'View issued request' : 'View request' }}</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $requests->links() }}</div>
    @endif
@endsection
