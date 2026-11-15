@php
    $value = $status instanceof \BackedEnum ? $status->value : $status;
    $class = match ($value) {
        'pending' => 'text-bg-secondary',
        'issued' => 'text-bg-success',
        'rejected' => 'text-bg-danger',
        default => 'text-bg-light border',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Enums\LetterheadStatus::labelFor($value) }}</span>
