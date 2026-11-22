@php
    $class = match ($status) {
        'active' => 'status-done',
        'pending' => 'status-waiting',
        'rejected' => 'status-refused',
        'suspended' => 'status-closed',
        default => 'status-closed',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Models\User::statusLabel($status) }}</span>
