{{-- Empty state for a dashboard panel (decisions 35-36). Needs $text; optional $link ([label, url]) and $compact (one line). --}}
<div class="panel-empty {{ ! empty($compact) ? 'panel-empty-compact d-flex flex-wrap align-items-center gap-2' : 'text-center py-4' }}">
    @if (! empty($compact))@include('partials.icon', ['name' => 'check', 'size' => 18])@endif
    <p class="text-secondary mb-0">{{ $text }}</p>
    @isset($link)
        <a href="{{ $link[1] }}" class="btn btn-outline-primary btn-sm {{ ! empty($compact) ? 'ms-sm-auto' : 'mt-2' }}">{{ $link[0] }}</a>
    @endisset
</div>
