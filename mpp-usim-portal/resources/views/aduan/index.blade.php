@extends('layouts.app')

@section('title', 'My E-Aduan reports')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'aduan', 'size' => 22])</span>My E-Aduan reports</h1>
            <p class="text-secondary mb-0">Your complaints and feedback. Reports are private: only you and MPP administrators can see them.</p>
        </div>
        <a href="{{ route('aduan.create') }}" class="btn btn-primary">Submit E-Aduan</a>
    </div>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'aduan.index', 'label' => 'Search my E-Aduan reports', 'placeholder' => 'Report title, category or status', 'term' => $search, 'keep' => [], 'results' => $reports])

    @if ($reports->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'aduan.index', 'term' => $search, 'noun' => 'E-Aduan reports', 'keep' => []])
    @elseif ($reports->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No reports yet</h2>
            <p class="text-secondary">Report a problem on campus or share feedback with the MPP.</p>
            <div><a href="{{ route('aduan.create') }}" class="btn btn-primary">Submit E-Aduan</a></div>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Report</th>
                        <th scope="col">Category</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Status</th>
                        <th scope="col">Last update</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($reports as $r)
                        <tr>
                            <td data-label="Report" class="fw-semibold">{{ $r->title }}</td>
                            <td data-label="Category">{{ $r->category }}</td>
                            <td data-label="Submitted">{{ $r->created_at->local()->format('j M Y') }}</td>
                            <td data-label="Status">@include('partials.aduan-status', ['status' => $r->status])</td>
                            <td data-label="Last update">{{ $r->updated_at->local()->format('j M Y') }}</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('aduan.show', $r) }}" class="btn btn-outline-primary btn-sm">View report<span class="visually-hidden">: {{ $r->title }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $reports->links() }}</div>
    @endif
@endsection
