{{-- E-Aduan labels: consistent wording, colour always paired with text. --}}
@php
    $value = $status instanceof \BackedEnum ? $status->value : $status;
    $class = match ($value) {
        'open' => 'text-bg-secondary',
        'in_progress' => 'text-bg-info',
        'resolved' => 'text-bg-success',
        'closed' => 'text-bg-dark',
        default => 'text-bg-light border',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Enums\AduanStatus::labelFor($value) }}</span>
