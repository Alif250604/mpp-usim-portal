@extends('layouts.app')

@section('title', 'E-Aduan reports')

@section('content')
    <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'aduan', 'size' => 22])</span>E-Aduan reports</h1>
    <p class="text-secondary mb-3">Private student reports. Active reports are listed by priority, then oldest first.</p>

    @php
        $active = ($counts['open'] ?? 0) + ($counts['in_progress'] ?? 0);
        $tabs = ['active' => "Active ({$active})", 'open' => 'Open ('.($counts['open'] ?? 0).')', 'in_progress' => 'In progress ('.($counts['in_progress'] ?? 0).')',
                 'resolved' => 'Resolved ('.($counts['resolved'] ?? 0).')', 'closed' => 'Closed ('.($counts['closed'] ?? 0).')', 'all' => 'All'];
    @endphp
    <ul class="nav nav-pills mb-3 flex-wrap gap-1" aria-label="Filter by status">
        @foreach ($tabs as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif
                   href="{{ route('admin.aduan.index', array_filter(['tab' => $key, 'q' => $search])) }}">{{ $label }}</a>
            </li>
        @endforeach
    </ul>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'admin.aduan.index', 'label' => 'Search E-Aduan reports', 'placeholder' => 'Report title, category, student or priority', 'term' => $search, 'keep' => ['tab' => $tab], 'results' => $reports])

    @if ($reports->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'admin.aduan.index', 'term' => $search, 'noun' => 'E-Aduan reports', 'keep' => ['tab' => $tab]])
    @elseif ($reports->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No reports here</h2>
            <p class="text-secondary mb-0">{{ $tab === 'active' ? 'There are no reports waiting to be handled.' : 'No reports match this filter.' }}</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Report</th>
                        <th scope="col">Category</th>
                        <th scope="col">Student</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Priority</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($reports as $r)
                        <tr>
                            <td data-label="Report" class="fw-semibold">{{ \Illuminate\Support\Str::limit($r->title, 50) }}</td>
                            <td data-label="Category">{{ $r->category }}</td>
                            <td data-label="Student">{{ $r->user->fullName() }}</td>
                            <td data-label="Submitted">{{ $r->created_at->local()->format('j M Y') }}</td>
                            <td data-label="Priority">@include('partials.aduan-priority', ['priority' => $r->priority])</td>
                            <td data-label="Status">@include('partials.aduan-status', ['status' => $r->status])</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('admin.aduan.show', $r) }}" class="btn btn-sm {{ in_array($r->status->value, ['open', 'in_progress'], true) ? 'btn-primary' : 'btn-outline-primary' }}">
                                    {{ in_array($r->status->value, ['open', 'in_progress'], true) ? 'Review' : 'Open' }}<span class="visually-hidden">: {{ $r->title }}</span>
                                </a>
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
