{{-- Upcoming events on the dashboards (decision 35, 26 Nov 2026). Needs $events (App\Support\CalendarEntries entries)
     and $empty (text when there are none); optional $emptyLink ([label, url]). Programs show their venue (decision 36).
     Each row opens its record; the date block, the type and a When badge (Today, Tomorrow, This week) and Your duty. --}}
@php
    $tz = config('app.display_timezone');
    $today = \Carbon\CarbonImmutable::now($tz)->startOfDay();
@endphp
@if ($events->isEmpty())
    @include('partials.panel-empty', ['text' => $empty, 'link' => $emptyLink ?? null])
@else
    <ul class="list-unstyled mb-0 event-list">
        @foreach ($events as $e)
            @php
                $date = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $e['date'], $tz);
                $days = (int) $today->diffInDays($date, false);
                $when = match (true) {
                    $days === 0 => ['Today', 'status-action'],
                    $days === 1 => ['Tomorrow', 'status-progress'],
                    $days < 7 => ['This week', 'status-progress'],
                    default => null,
                };
            @endphp
            <li class="event-row {{ $e['url'] ? 'is-link' : '' }}">
                <div class="event-date" aria-hidden="true">
                    <span class="event-day">{{ $date->format('j') }}</span>
                    <span class="event-month">{{ $date->format('M') }}</span>
                </div>
                <div class="flex-grow-1 min-w-0">
                    @if ($e['url'])
                        <a href="{{ $e['url'] }}" class="event-title stretched-link">{{ $e['title'] }}</a>
                    @else
                        <span class="event-title">{{ $e['title'] }}</span>
                    @endif
                    <span class="d-block small text-secondary">
                        <span class="visually-hidden">{{ $date->format('l, j F Y') }} · </span>{{ $date->format('D') }} · {{ $e['type'] === 'volunteer' ? 'Volunteer program' : 'Announcement' }}
                    </span>
                    @if (! empty($e['venue']))
                        {{-- Decision 36: where it happens (volunteer programs; announcements have no venue field). --}}
                        <span class="d-block small text-secondary text-truncate"><span class="visually-hidden">Venue: </span>{{ $e['venue'] }}</span>
                    @endif
                </div>
                <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                    @if ($e['mine'])
                        <span class="badge status-badge status-done">Your duty</span>
                    @endif
                    @if ($when)
                        <span class="badge status-badge {{ $when[1] }}">{{ $when[0] }}</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
