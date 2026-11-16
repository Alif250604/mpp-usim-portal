{{-- VOL-02/03/06 availability. Full is computed from the live count, never stored. --}}
@php
    [$label, $class] = match ($availability) {
        'open' => ['Open', 'text-bg-success'],
        'full' => ['Full', 'text-bg-danger'],
        'deadline_passed' => ['Registration closed', 'text-bg-secondary'],
        'closed' => ['Closed', 'text-bg-secondary'],
        'completed' => ['Completed', 'text-bg-dark'],
        default => [ucfirst($availability), 'text-bg-light border'],
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ $label }}</span>
