{{-- E-Aduan labels: consistent wording, colour always paired with text. --}}
@php
    $value = $status instanceof \BackedEnum ? $status->value : $status;
    $class = match ($value) {
        'open' => 'status-waiting',
        'in_progress' => 'status-progress',
        'resolved' => 'status-done',
        'closed' => 'status-closed',
        default => 'status-closed',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Enums\AduanStatus::labelFor($value) }}</span>
