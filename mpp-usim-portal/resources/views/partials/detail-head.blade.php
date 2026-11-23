{{-- Administrator detail pages (UI pass, 24 Nov 2026): title and status together, the next step, and the way back
     to the queue as it was left. Needs $title, $back (url), $backLabel, $badges ([partial name => data], drawn in order), $next (text or null)
     and $nextTarget (id of the action panel, or null). On phones the action panel sits below the details,
     so the next step links down to it. --}}
<div class="detail-head mb-4">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h3 page-title mb-0">{{ $title }}</h1>
        @foreach ($badges as $partial => $data)
            @include($partial, $data)
        @endforeach
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 gap-sm-3">
        @if ($next)
            <p class="mb-0 detail-next"><span class="fw-semibold">Next step:</span>
                @if ($nextTarget)
                    <a href="#{{ $nextTarget }}">{{ $next }}</a>
                @else
                    {{ $next }}
                @endif
            </p>
        @endif
        <a href="{{ $back }}" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 ms-sm-auto">
            <span aria-hidden="true">&larr;</span>{{ $backLabel }}
        </a>
    </div>
</div>
