{{-- Pager for every list (decision 34, 26 Nov 2026): at most 10 numbered pages plus Previous and Next.
     With more than 10 pages the numbers slide with the current page, so every page can be reached one
     step at a time. Links keep the search and filters (each list calls withQueryString()). --}}
@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $window = 10;
        $start = max(1, $current - intdiv($window, 2) + 1);
        $end = min($last, $start + $window - 1);
        $start = max(1, $end - $window + 1);
    @endphp
    <nav class="list-pager d-flex flex-wrap align-items-center justify-content-between gap-2" aria-label="Pages">
        <p class="small text-secondary mb-0">
            @if ($paginator->total() > 0 && $paginator->firstItem())
                Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }} · Page {{ $current }} of {{ $last }}
            @else
                Page {{ $current }} of {{ $last }}
            @endif
        </p>
        <ul class="pagination flex-wrap mb-0">
            @if ($paginator->onFirstPage())
                <li class="page-item disabled"><span class="page-link" aria-disabled="true">Previous</span></li>
            @else
                <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a></li>
            @endif

            @for ($page = $start; $page <= $end; $page++)
                @if ($page === $current)
                    <li class="page-item active"><span class="page-link" aria-current="page"><span class="visually-hidden">Page </span>{{ $page }}</span></li>
                @else
                    <li class="page-item"><a class="page-link" href="{{ $paginator->url($page) }}"><span class="visually-hidden">Page </span>{{ $page }}</a></li>
                @endif
            @endfor

            @if ($paginator->hasMorePages())
                <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a></li>
            @else
                <li class="page-item disabled"><span class="page-link" aria-disabled="true">Next</span></li>
            @endif
        </ul>
    </nav>
@endif
