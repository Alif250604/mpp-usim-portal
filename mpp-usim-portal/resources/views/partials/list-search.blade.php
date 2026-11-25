{{-- Search bar on every list of records (decision 34, 26 Nov 2026).
     Needs $route (list route name), $label ("Search event proposals"), $term, $placeholder;
     optional $keep (the list's filters, kept as hidden fields so searching does not lose them),
     $routeParams and $results (the paginator, for the "N match" line).
     The form has no page field, so a new or cleared search always starts again on page 1. --}}
@php
    $keep = array_filter($keep ?? [], fn ($v) => $v !== null && $v !== '');
    $routeParams = $routeParams ?? [];
    $fieldId = 'list-search-'.\Illuminate\Support\Str::slug($route);
@endphp
<form method="GET" action="{{ route($route, $routeParams) }}" class="list-search mb-3" role="search" aria-label="{{ $label }}">
    @foreach ($keep as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <label for="{{ $fieldId }}" class="form-label fw-semibold mb-1">{{ $label }}</label>
    <div class="input-group">
        <input type="search" id="{{ $fieldId }}" name="q" value="{{ $term }}" class="form-control"
               placeholder="{{ $placeholder }}" maxlength="{{ \App\Support\ListSearch::MAX }}" autocomplete="off">
        <button type="submit" class="btn btn-primary">Search</button>
        @if ($term !== '')
            <a href="{{ route($route, $routeParams + $keep) }}" class="btn btn-outline-secondary">Clear search</a>
        @endif
    </div>
</form>
@if ($term !== '' && isset($results) && $results->total() > 0)
    <p class="small mb-2" role="status">{{ $results->total() }} {{ $results->total() === 1 ? 'record matches' : 'records match' }} “{{ $term }}”.</p>
@endif
