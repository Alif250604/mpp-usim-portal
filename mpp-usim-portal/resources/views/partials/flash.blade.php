@foreach (['success' => 'success', 'warning' => 'warning', 'status' => 'info'] as $key => $type)
    @if (session($key))
        <div class="alert alert-{{ $type }}" role="{{ $type === 'warning' ? 'alert' : 'status' }}">
            {{ session($key) }}
        </div>
    @endif
@endforeach
