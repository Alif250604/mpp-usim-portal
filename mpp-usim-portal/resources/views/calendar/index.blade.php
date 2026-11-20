@extends('layouts.app')

@section('title', 'Calendar')

{{-- Calendar of announcements and volunteer programs (decided by the researcher, 20 Nov 2026). --}}
@php
    $filters = ['all' => 'All', 'announcement' => 'Announcement', 'volunteer' => 'Volunteer'];
    $link = fn (array $q) => route('calendar.index', $q + ['month' => $month->format('Y-m'), 'type' => $type]);
@endphp

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'calendar', 'size' => 22])</span>Calendar</h1>
            <p class="text-secondary mb-0">Events from MPP announcements and volunteer programs.</p>
        </div>
        <div class="d-flex align-items-center gap-2" role="note" aria-label="Colour key">
            <span class="cal-tag is-announcement">@include('partials.icon', ['name' => 'announcement', 'size' => 14])Announcement</span>
            <span class="cal-tag is-volunteer">@include('partials.icon', ['name' => 'volunteer', 'size' => 14])Volunteer</span>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills flex-wrap gap-1" aria-label="Show">
            @foreach ($filters as $key => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $type === $key ? 'active' : '' }}" @if ($type === $key) aria-current="page" @endif
                       href="{{ $link(['type' => $key]) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>
        <nav class="d-flex align-items-center gap-2" aria-label="Month">
            <a class="btn btn-outline-primary btn-sm" href="{{ $link(['month' => $month->subMonth()->format('Y-m')]) }}">&lsaquo; <span class="visually-hidden">Previous month,</span> {{ $month->subMonth()->format('M') }}</a>
            <h2 class="h5 mb-0 text-nowrap px-1">{{ $month->format('F Y') }}</h2>
            <a class="btn btn-outline-primary btn-sm" href="{{ $link(['month' => $month->addMonth()->format('Y-m')]) }}">{{ $month->addMonth()->format('M') }} <span class="visually-hidden">, next month</span> &rsaquo;</a>
            <a class="btn btn-link btn-sm" href="{{ route('calendar.index', ['type' => $type]) }}">Today</a>
        </nav>
    </div>

    {{-- Month grid on wider screens. --}}
    <div class="card d-none d-md-block">
        <table class="table cal-table mb-0">
            <caption class="visually-hidden">{{ $month->format('F Y') }}: {{ $filters[$type] === 'All' ? 'announcements and volunteer programs' : $filters[$type] }}</caption>
            <thead class="table-light">
            <tr>
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)
                    <th scope="col" class="text-center">{{ $d }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @foreach ($weeks as $week)
                <tr>
                    @foreach ($week as $day)
                        @php $date = $day->toDateString(); $inMonth = $day->month === $month->month; @endphp
                        <td class="cal-day {{ $inMonth ? '' : 'is-other-month' }} {{ $date === $today ? 'is-today' : '' }}">
                            <div class="cal-day-num" @if ($date === $today) aria-current="date" @endif>{{ $day->day }}</div>
                            @if ($inMonth)
                                @foreach ($byDate[$date] ?? [] as $entry)
                                    @include('calendar.tag', ['entry' => $entry])
                                @endforeach
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {{-- Day-by-day list on phones. --}}
    <div class="d-md-none">
        @forelse ($byDate->sortKeys() as $date => $entries)
            <div class="card mb-2">
                <div class="card-header {{ $date === $today ? 'fw-bold' : '' }}">{{ \Carbon\CarbonImmutable::parse($date)->format('l, d M') }}@if ($date === $today) · Today @endif</div>
                <div class="card-body py-2">
                    @foreach ($entries as $entry)
                        @include('calendar.tag', ['entry' => $entry])
                    @endforeach
                </div>
            </div>
        @empty
            <div class="card card-body text-center text-secondary">Nothing on the calendar in {{ $month->format('F Y') }}.</div>
        @endforelse
    </div>

    @if ($byDate->isEmpty())
        <p class="text-secondary mt-3 d-none d-md-block">Nothing on the calendar in {{ $month->format('F Y') }}.</p>
    @endif
@endsection
