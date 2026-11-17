{{-- Poster image served through the protected image route (never a public URL). --}}
@if ($attachmentId)
    <img src="{{ route('files.image', $attachmentId) }}" alt="{{ $alt }}" class="{{ $class ?? 'poster-img' }}" loading="lazy">
@endif
