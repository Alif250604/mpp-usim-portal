{{-- Empty state when a search finds nothing (decision 34). Needs $route, $term, $noun ("event proposals");
     optional $keep and $routeParams as in partials.list-search, so clearing keeps the filters. --}}
@php
    $keep = array_filter($keep ?? [], fn ($v) => $v !== null && $v !== '');
@endphp
<div class="card card-body text-center py-5 search-empty" role="status">
    <h2 class="h5">No {{ $noun }} match “{{ $term }}”</h2>
    <p class="text-secondary">Check the spelling, try fewer words, or clear the search to see the whole list{{ $keep ? ' with your filters' : '' }}.</p>
    <div><a href="{{ route($route, ($routeParams ?? []) + $keep) }}" class="btn btn-outline-primary">Clear search</a></div>
</div>
