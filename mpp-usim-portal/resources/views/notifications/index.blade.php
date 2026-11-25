@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'bell', 'size' => 22])</span>Notifications</h1>
            <p class="text-secondary mb-0">
                Updates about your records, newest first.
                New notifications appear when you load or refresh a page.
            </p>
        </div>
        @if ($unread > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary" data-loading-text="Saving…">Mark all as read</button>
            </form>
        @endif
    </div>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'notifications.index', 'label' => 'Search notifications', 'placeholder' => 'Words in the message, or the module (e.g. E-Aduan)', 'term' => $search, 'keep' => [], 'results' => $notifications])

    @if ($notifications->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'notifications.index', 'term' => $search, 'noun' => 'notifications', 'keep' => []])
    @elseif ($notifications->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">You are up to date</h2>
            <p class="text-secondary mb-0">You have no notifications yet.</p>
        </div>
    @else
        <div class="card">
            <ul class="list-group list-group-flush">
                @foreach ($notifications as $n)
                    @php
                        $title = \App\Support\RecordLinks::titleFor(auth()->user(), $n->data['entity_type'] ?? null, $n->data['entity_id'] ?? null);
                    @endphp
                    <li class="list-group-item py-3 {{ $n->isUnread() ? 'notification-unread' : '' }}">
                        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                            <div>
                                <div class="small text-secondary mb-1">
                                    {{ \App\Support\NotificationText::module($n) }}
                                    · {{ $n->created_at->local()->format('j M Y, g:i A') }}
                                    @if ($n->isUnread())
                                        <span class="badge status-badge status-progress ms-1">Unread</span>
                                    @else
                                        <span class="badge status-badge status-closed ms-1">Read</span>
                                    @endif
                                </div>
                                <div class="{{ $n->isUnread() ? 'fw-semibold' : '' }}">{{ \App\Support\NotificationText::message($n) }}</div>
                                @if ($title)
                                    <div class="small text-secondary">{{ $title }}</div>
                                @else
                                    <div class="small text-secondary">Record no longer available</div>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('notifications.open', $n->notification_id) }}">
                                @csrf
                                {{-- Says where it leads (UI pass, 24 Nov 2026). --}}
                                <button type="submit" class="btn btn-sm {{ $n->isUnread() ? 'btn-primary' : 'btn-outline-primary' }}">
                                    {{ match ($n->data['entity_type'] ?? null) {
                                        'proposal' => 'View proposal',
                                        'letterhead_request' => 'View request',
                                        'e_aduan' => 'View report',
                                        'volunteer_program' => 'View program',
                                        'user' => 'View account',
                                        default => 'View details',
                                    } }}<span class="visually-hidden">{{ $title ? ': '.$title : '' }}</span>
                                </button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="mt-3">{{ $notifications->links() }}</div>
    @endif
@endsection
