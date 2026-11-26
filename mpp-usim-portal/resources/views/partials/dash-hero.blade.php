{{-- Page opening for each role's main page (decision 36, 26 Nov 2026): the heading and one line beside the MPP banner
     on wide screens, so the first thing to act on stays near the top; stacked on phones (heading, then the banner).
     Needs $title and $lead (plain text); optional $leadLink ([label, url]). --}}
<div class="dash-hero mb-3">
    <div class="dash-hero-text">
        <h1 class="h3 page-title mb-1">{{ $title }}</h1>
        <p class="text-secondary mb-0">
            {{ $lead }}
            @isset($leadLink)
                <a href="{{ $leadLink[1] }}" class="fw-semibold text-nowrap">{{ $leadLink[0] }}</a>
            @endisset
        </p>
    </div>
    @include('partials.mpp-banner')
</div>
