{{-- One calendar entry: colour, icon and a hidden word say its type, so colour is never the only cue. --}}
@php $label = $entry['type'] === 'volunteer' ? 'Volunteer' : 'Announcement'; @endphp
@if ($entry['url'])
    <a href="{{ $entry['url'] }}" class="cal-tag is-{{ $entry['type'] }}" title="{{ $label }}: {{ $entry['title'] }}">
        @include('partials.icon', ['name' => $entry['type'] === 'volunteer' ? 'volunteer' : 'announcement', 'size' => 14])<span class="visually-hidden">{{ $label }}:</span><span class="cal-tag-text">{{ $entry['title'] }}</span>
    </a>
@else
    <span class="cal-tag is-{{ $entry['type'] }}" title="{{ $label }}: {{ $entry['title'] }}">
        @include('partials.icon', ['name' => $entry['type'] === 'volunteer' ? 'volunteer' : 'announcement', 'size' => 14])<span class="visually-hidden">{{ $label }}:</span><span class="cal-tag-text">{{ $entry['title'] }}</span>
    </span>
@endif
