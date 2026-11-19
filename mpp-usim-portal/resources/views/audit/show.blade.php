@extends('layouts.app')

@section('title', 'Audit entry')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('audit.index') }}">Audit log</a></li>
            <li class="breadcrumb-item active" aria-current="page">Entry #{{ $log->log_id }}</li>
        </ol>
    </nav>

    <h1 class="h3 page-title mb-4">{{ \App\Models\AuditLog::actionLabel($log->action_performed) }}</h1>

    <div class="card max-w-48">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4">Date and time</dt>
                <dd class="col-sm-8">{{ $log->timestamp->local()->format('d M Y, g:i:s A') }}</dd>

                <dt class="col-sm-4">User responsible</dt>
                <dd class="col-sm-8">
                    @if ($log->user)
                        {{ $log->user->fullName() }}
                        <span class="text-secondary">({{ \App\Models\User::roleLabel($log->user->role) }} · {{ $log->user->loginIdentifier() ?? 'no ID' }})</span>
                    @else
                        System
                    @endif
                </dd>

                <dt class="col-sm-4">Action</dt>
                <dd class="col-sm-8"><code>{{ $log->action_performed }}</code></dd>

                <dt class="col-sm-4">Target</dt>
                <dd class="col-sm-8">
                    @if ($target)
                        {{ $target->fullName() }} ({{ \App\Models\User::roleLabel($target->role) }})
                        @if ($recordUrl)
                            · <a href="{{ $recordUrl }}">Open account</a>
                        @endif
                    @elseif ($log->target_entity)
                        {{ $areaLabel }} #{{ $log->target_id }}
                        @if ($recordUrl)
                            · <a href="{{ $recordUrl }}">Open record</a>
                        @else
                            <span class="small text-secondary d-block">The record itself is not shown here; audit entries hold metadata only.</span>
                        @endif
                    @else
                        —
                    @endif
                </dd>

                <dt class="col-sm-4">Details</dt>
                <dd class="col-sm-8 mb-0">
                    @if (empty($log->details))
                        —
                    @else
                        <ul class="list-unstyled mb-0">
                            @foreach ($log->details as $key => $value)
                                <li><span class="text-secondary">{{ str_replace('_', ' ', $key) }}:</span> {{ is_scalar($value) ? $value : (is_array($value) && array_is_list($value) ? str_replace('_', ' ', implode(', ', $value)) : json_encode($value)) }}</li>
                            @endforeach
                        </ul>
                    @endif
                </dd>
            </dl>
        </div>
    </div>

    <a href="{{ route('audit.index') }}" class="btn btn-outline-primary mt-3">Back to audit log</a>
@endsection
