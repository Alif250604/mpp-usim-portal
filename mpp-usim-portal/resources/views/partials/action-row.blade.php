{{-- One record on a dashboard with what to do about it (decision 36, 26 Nov 2026): the title opens the record,
     the button opens the workflow. Shared by the student's to-do list and recent submissions, the administrator's
     review queue and the System Owner's registrations.
     Needs $row: icon, type, title, url, meta (plain text); optional status (['kind' => proposal|letterhead|aduan, 'value' => ...]),
     badge ([text, css class]), priority (AduanPriority), action ([label, url, primary?]). --}}
<li class="action-row">
    <div class="event-icon" aria-hidden="true">@include('partials.icon', ['name' => $row['icon'], 'size' => 20])</div>
    <div class="action-row-main">
        <span class="d-block small text-secondary">{{ $row['type'] }}</span>
        <a href="{{ $row['url'] }}" class="event-title">{{ $row['title'] }}</a>
        @if (! empty($row['meta']))
            <span class="d-block small text-secondary">{{ $row['meta'] }}</span>
        @endif
    </div>
    <div class="action-row-end">
        <span class="d-inline-flex flex-wrap gap-1">
            @isset($row['priority'])
                @include('partials.aduan-priority', ['priority' => $row['priority']])
            @endisset
            @isset($row['status'])
                @include('partials.'.$row['status']['kind'].'-status', ['status' => $row['status']['value']])
            @endisset
            @isset($row['badge'])
                <span class="badge status-badge {{ $row['badge'][1] }}">{{ $row['badge'][0] }}</span>
            @endisset
        </span>
        @isset($row['action'])
            <a href="{{ $row['action'][1] }}" class="btn btn-sm {{ ($row['action'][2] ?? true) ? 'btn-primary' : 'btn-outline-primary' }} text-nowrap">{{ $row['action'][0] }}<span class="visually-hidden">: {{ $row['title'] }}</span></a>
        @endisset
    </div>
</li>
