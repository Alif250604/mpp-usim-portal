@php
    $value = $priority instanceof \BackedEnum ? $priority->value : $priority;
    $class = match ($value) { 'high' => 'text-bg-danger', 'medium' => 'text-bg-warning', default => 'text-bg-light border' };
@endphp
<span class="badge status-badge {{ $class }}">{{ ucfirst($value) }} priority</span>
