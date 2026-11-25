@extends('layouts.app')

@section('title', 'Volunteer programs')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'volunteer', 'size' => 22])</span>Volunteer programs</h1>
            <p class="text-secondary mb-0">Create programs and follow recruitment. Places taken are counted from current registrations.</p>
        </div>
        <a href="{{ route('admin.volunteer.create') }}" class="btn btn-primary">Create volunteer program</a>
    </div>

    <ul class="nav nav-pills mb-3 flex-wrap gap-1" aria-label="Filter by status">
        @foreach (['open' => 'Open', 'closed' => 'Closed', 'completed' => 'Completed'] as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif
                   href="{{ route('admin.volunteer.index', array_filter(['tab' => $key, 'q' => $search])) }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
            </li>
        @endforeach
    </ul>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'admin.volunteer.index', 'label' => 'Search volunteer programs', 'placeholder' => 'Program title, venue or description', 'term' => $search, 'keep' => ['tab' => $tab], 'results' => $programs])

    @if ($programs->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'admin.volunteer.index', 'term' => $search, 'noun' => 'volunteer programs', 'keep' => ['tab' => $tab]])
    @elseif ($programs->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No {{ $tab }} programs</h2>
            <p class="text-secondary mb-0"><a href="{{ route('admin.volunteer.create') }}">Create a volunteer program</a> to start recruiting.</p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Program</th>
                        <th scope="col">Event date</th>
                        <th scope="col">Deadline</th>
                        <th scope="col">Registered</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($programs as $p)
                        @php $taken = $p->capacity_registrations_count; @endphp
                        <tr>
                            <td data-label="Program" class="fw-semibold">
                                {{ $p->title }}
                                @if ($p->status === \App\Enums\ProgramStatus::Open)
                                    @include('partials.program-availability', ['availability' => $p->availabilityFor($taken)])
                                @endif
                            </td>
                            <td data-label="Event date">{{ $p->event_date->format('j M Y') }}</td>
                            <td data-label="Deadline">{{ $p->deadline->format('j M Y') }}</td>
                            <td data-label="Registered">{{ $taken }} / {{ $p->slots }}</td>
                            <td class="cell-actions text-end">
                                <a href="{{ route('admin.volunteer.show', $p) }}" class="btn btn-outline-primary btn-sm">Open<span class="visually-hidden">: {{ $p->title }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $programs->links() }}</div>
    @endif
@endsection
