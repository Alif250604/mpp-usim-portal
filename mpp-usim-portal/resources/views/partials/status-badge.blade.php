@php
    $class = match ($status) {
        'active' => 'text-bg-success',
        'pending' => 'text-bg-warning',
        'rejected' => 'text-bg-danger',
        'suspended' => 'text-bg-secondary',
        default => 'text-bg-light border',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Models\User::statusLabel($status) }}</span>
