{{-- Routine success shows as a toast (UI pass, 24 Nov 2026). It is drawn visible, so it still reads without
     JavaScript; js/app.js closes it after a few seconds unless the pointer or keyboard focus is on it. --}}
@if (session('success'))
    <div class="mpp-toast" role="status" data-toast>
        <span class="text-success flex-none" aria-hidden="true">@include('partials.icon', ['name' => 'check', 'size' => 20])</span>
        <div class="small">{{ session('success') }}</div>
        <button type="button" class="btn-close" aria-label="Close message" data-toast-close></button>
    </div>
@endif
