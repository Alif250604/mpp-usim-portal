{{-- VOL-02/03/06 availability. Full is computed from the live count, never stored. Colours: App\Support\StatusTone. --}}
@php
    $label = match ($availability) {
        'deadline_passed' => 'Registration closed',
        default => ucfirst($availability),
    };
@endphp
<span class="badge status-badge {{ \App\Support\StatusTone::css('program', $availability) }}">{{ $label }}</span>
