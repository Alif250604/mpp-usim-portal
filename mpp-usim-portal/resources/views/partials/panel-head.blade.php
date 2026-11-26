{{-- Dashboard panel heading (decision 36). Needs $id, $title; optional $icon and $all ([label, url, hidden words for screen readers]). --}}
<div class="card-header d-flex justify-content-between align-items-center gap-2">
    <h2 class="h6 mb-0 d-flex align-items-center gap-2" id="{{ $id }}">@isset($icon)@include('partials.icon', ['name' => $icon, 'size' => 18])@endisset{{ $title }}</h2>
    @isset($all)
        <a href="{{ $all[1] }}" class="small fw-semibold text-nowrap">{{ $all[0] }}@if (! empty($all[2]))<span class="visually-hidden"> {{ $all[2] }}</span>@endif</a>
    @endisset
</div>
