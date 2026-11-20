@extends('layouts.app')

@section('title', 'Proposal phases')

{{-- Phases are submission windows (decided by the researcher, 20 Nov 2026). --}}
@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.proposals.index') }}">Event proposals</a></li>
            <li class="breadcrumb-item active" aria-current="page">Phases</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-1">Proposal phases</h1>
    <p class="text-secondary mb-3">
        Students can submit a proposal only while a phase is open, and it goes into that phase. A phase opens and closes by itself on its dates.
        You can also open or close it by hand at any time, whatever its dates say.
    </p>

    @error('mode')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror
    @if ($openCount === 0)
        <div class="alert alert-warning" role="status">No phase is open right now, so students cannot submit new proposals.</div>
    @elseif ($openCount > 1)
        <div class="alert alert-warning" role="status">More than one phase is open. New proposals go into the one you opened by hand, otherwise the one that opened first. Close one of them.</div>
    @endif

    <div class="card mb-4">
        <div class="table-responsive">
            <table class="table table-stack mb-0">
                <caption class="visually-hidden">Proposal phases, their dates and whether they are open</caption>
                <thead class="table-light">
                <tr>
                    <th scope="col">Phase</th>
                    <th scope="col">Dates</th>
                    <th scope="col">Now</th>
                    <th scope="col">Proposals</th>
                    <th scope="col">Open or close</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($phases as $phase)
                    @php $state = $phase->state(); @endphp
                    <tr>
                        <td data-label="Phase" class="fw-semibold">{{ $phase->name }}</td>
                        <td data-label="Dates" class="text-nowrap">{{ $phase->timeline() }}</td>
                        <td data-label="Now"><span class="badge status-badge {{ $state['class'] }}">{{ $state['label'] }}</span></td>
                        <td data-label="Proposals">
                            <a href="{{ route('admin.proposals.index', ['status' => 'all', 'phase' => $phase->phase_id]) }}">{{ $phase->proposals_count }}</a>
                        </td>
                        <td data-label="Open or close">
                            <form method="POST" action="{{ route('admin.phases.mode', $phase) }}" class="btn-group btn-group-sm" role="group" aria-label="Open or close {{ $phase->name }}">
                                @csrf
                                @foreach (['auto' => 'Follow dates', 'open' => 'Open now', 'closed' => 'Close now'] as $mode => $label)
                                    <button type="submit" name="mode" value="{{ $mode }}" aria-pressed="{{ $phase->mode === $mode ? 'true' : 'false' }}"
                                            class="btn {{ $phase->mode === $mode ? 'btn-primary' : 'btn-outline-primary' }}"
                                            @if ($mode === 'open') data-confirm="Open {{ $phase->name }} now? Students will be able to submit proposals into it, whatever its dates say." @endif
                                            @if ($mode === 'closed') data-confirm="Close {{ $phase->name }} now? Students will not be able to submit proposals into it, whatever its dates say." @endif>{{ $label }}</button>
                                @endforeach
                            </form>
                        </td>
                        <td class="cell-actions text-end text-nowrap">
                            <a href="{{ route('admin.phases.edit', $phase) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                            <a href="{{ route('admin.phases.report', $phase) }}" class="btn btn-outline-primary btn-sm">Report</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card max-w-52">
        <div class="card-header">Add phase</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.phases.store') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label for="name" class="form-label">Name of the phase</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" maxlength="100" required
                           placeholder="{{ \App\Models\ProposalPhase::nextName() }}" class="form-control @error('name') is-invalid @enderror">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label for="starts_on" class="form-label">Opens on</label>
                        <input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on') }}" required class="form-control @error('starts_on') is-invalid @enderror">
                        @error('starts_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-sm-6">
                        <label for="ends_on" class="form-label">Closes on</label>
                        <input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on') }}" required aria-describedby="ends-help" class="form-control @error('ends_on') is-invalid @enderror">
                        @error('ends_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <p id="ends-help" class="form-text mt-0">It opens at the start of the opening date and closes at 11:59 PM (Malaysia time) on the closing date. Dates cannot overlap another phase.</p>
                <button type="submit" class="btn btn-primary" data-loading-text="Adding…">Add phase</button>
            </form>
        </div>
    </div>
@endsection
