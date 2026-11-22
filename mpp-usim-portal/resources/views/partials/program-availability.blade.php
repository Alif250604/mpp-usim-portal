{{-- VOL-02/03/06 availability. Full is computed from the live count, never stored. --}}
@php
    [$label, $class] = match ($availability) {
        'open' => ['Open', 'status-done'],
        'full' => ['Full', 'status-closed'],
        'deadline_passed' => ['Registration closed', 'status-closed'],
        'closed' => ['Closed', 'status-closed'],
        'completed' => ['Completed', 'status-closed'],
        default => [ucfirst($availability), 'status-closed'],
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ $label }}</span>
