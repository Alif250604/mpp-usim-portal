@php
    $value = $status instanceof \BackedEnum ? $status->value : $status;
    $class = match ($value) {
        'pending' => 'status-waiting',
        'issued' => 'status-done',
        'rejected' => 'status-refused',
        default => 'status-closed',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Enums\LetterheadStatus::labelFor($value) }}</span>
