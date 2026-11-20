@extends('layouts.app')

@section('title', 'Edit '.$phase->name)

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.proposals.index') }}">Event proposals</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.phases.index') }}">Phases</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit {{ $phase->name }}</li>
        </ol>
    </nav>

    @php $state = $phase->state(); @endphp
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 page-title mb-0">Edit {{ $phase->name }}</h1>
        <span class="badge status-badge {{ $state['class'] }}">{{ $state['label'] }}</span>
    </div>

    @error('mode')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror

    <div class="card max-w-48">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.phases.update', $phase) }}" novalidate>
                @csrf
                @method('PUT')
                <div class="mb-3">
                    <label for="name" class="form-label">Name of the phase</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $phase->name) }}" maxlength="100" required class="form-control @error('name') is-invalid @enderror">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label for="starts_on" class="form-label">Opens on</label>
                        <input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', $phase->starts_on?->toDateString()) }}" required class="form-control @error('starts_on') is-invalid @enderror">
                        @error('starts_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-sm-6">
                        <label for="ends_on" class="form-label">Closes on</label>
                        <input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on', $phase->ends_on?->toDateString()) }}" required aria-describedby="ends-help" class="form-control @error('ends_on') is-invalid @enderror">
                        @error('ends_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <p id="ends-help" class="form-text mt-0">It opens at the start of the opening date and closes at 11:59 PM (Malaysia time) on the closing date. Proposals already in this phase stay in it. To open or close it by hand, use the buttons on the Phases page.</p>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary" data-loading-text="Saving…">Save phase</button>
                    <a href="{{ route('admin.phases.index') }}" class="btn btn-outline-primary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
