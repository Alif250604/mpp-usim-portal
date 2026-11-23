{{-- Warnings and notices stay on the page, near the content. In the signed-in layout routine success shows as a
     toast instead (partials/toasts, $successAsToast); the signed-out pages keep it inline (UI pass, 24 Nov 2026). --}}
@php $kinds = ($successAsToast ?? false) ? ['warning' => 'warning', 'status' => 'info'] : ['success' => 'success', 'warning' => 'warning', 'status' => 'info']; @endphp
@foreach ($kinds as $key => $type)
    @if (session($key))
        <div class="alert alert-{{ $type }}" role="{{ $type === 'warning' ? 'alert' : 'status' }}">
            {{ session($key) }}
        </div>
    @endif
@endforeach
