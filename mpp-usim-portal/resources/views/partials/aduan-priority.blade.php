@php
    $value = $priority instanceof \BackedEnum ? $priority->value : $priority;
    $class = match ($value) { 'high' => 'priority-high', 'medium' => 'priority-medium', default => 'priority-low' };
@endphp
<span class="badge status-badge priority-badge {{ $class }}">{{ ucfirst($value) }} priority</span>
