<!DOCTYPE html>
<html lang="en" data-mpp-theme="{{ auth()->user()?->theme_preference ?? 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · MPP USIM Portal</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <meta name="color-scheme" content="light">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/theme.js') }}"></script>
</head>
<body>
@php
    $authUser = auth()->user();
    $nav = [];
    if ($authUser) {
        $nav = match ($authUser->role) {
            'student' => [
                ['label' => 'Home', 'icon' => 'home', 'route' => 'student.home', 'active' => 'student.home'],
                ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'calendar.index', 'active' => 'calendar.*'],
                ['label' => 'Proposal', 'icon' => 'proposal', 'route' => 'proposals.index', 'active' => 'proposals.*'],
                ['label' => 'Letterhead', 'icon' => 'letterhead', 'route' => 'letterheads.index', 'active' => 'letterheads.*'],
                // Volunteer and Announcement side by side (decision 31).
                ['label' => 'Volunteer', 'icon' => 'volunteer', 'route' => 'volunteer.index', 'active' => 'volunteer.*'],
                ['label' => 'Announcement', 'icon' => 'announcement', 'route' => 'announcements.index', 'active' => 'announcements.*'],
                ['label' => 'My E-Aduan', 'icon' => 'aduan', 'route' => 'aduan.index', 'active' => 'aduan.*'],
            ],
            'admin' => [
                ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard'],
                ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'calendar.index', 'active' => 'calendar.*'],
                ['label' => 'Proposal', 'icon' => 'proposal', 'route' => 'admin.proposals.index', 'active' => 'admin.proposals.*'],
                ['label' => 'Letterhead', 'icon' => 'letterhead', 'route' => 'admin.letterheads.index', 'active' => 'admin.letterheads.*'],
                // Volunteer and Announcement side by side (decision 31).
                ['label' => 'Volunteer', 'icon' => 'volunteer', 'route' => 'admin.volunteer.index', 'active' => 'admin.volunteer.*'],
                ['label' => 'Announcement', 'icon' => 'announcement', 'route' => 'admin.announcements.index', 'active' => ['admin.announcements.*', 'announcements.*']],
                ['label' => 'E-Aduan', 'icon' => 'aduan', 'route' => 'admin.aduan.index', 'active' => 'admin.aduan.*'],
                ['label' => 'E-mail', 'icon' => 'send', 'route' => 'admin.email.index', 'active' => 'admin.email.*'],
                ['label' => 'Document', 'icon' => 'word', 'route' => 'admin.documents.index', 'active' => 'admin.documents.*'],
                ['label' => 'Audit log', 'icon' => 'audit', 'route' => 'audit.index', 'active' => 'audit.*'],
            ],
            'owner' => [
                ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'owner.dashboard', 'active' => 'owner.dashboard'],
                ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'calendar.index', 'active' => 'calendar.*'],
                ['label' => 'Verify new users', 'icon' => 'user-check', 'route' => 'owner.verifications.index', 'active' => 'owner.verifications.*'],
                ['label' => 'Manage users', 'icon' => 'users', 'route' => 'owner.users.*', 'active' => 'owner.users.*', 'href' => route('owner.users.index')],
                ['label' => 'Announcement', 'icon' => 'announcement', 'route' => 'announcements.index', 'active' => 'announcements.*'],
                ['label' => 'Audit log', 'icon' => 'audit', 'route' => 'audit.index', 'active' => 'audit.*'],
            ],
            default => [],
        };
    }
    // Where the menu bar opens out (UI pass, 24 Nov 2026): the MPP Administrator has ten items, which with their
    // icons need about 1,300 px, so that bar opens out from 1,400 px; the other roles from 1,200 px.
    $bp = $authUser?->role === 'admin' ? 'xxl' : 'xl';
@endphp

<a href="#main" class="visually-hidden-focusable btn btn-light position-absolute m-2">Skip to main content</a>

<nav class="navbar navbar-expand-{{ $bp }} navbar-mpp {{ $bp === 'xxl' ? 'navbar-compact-chip' : '' }}" aria-label="Main navigation">
    <div class="container-fluid px-3 px-{{ $bp }}-4">
        <a class="navbar-brand d-flex align-items-center" href="{{ $authUser ? route('home') : route('login') }}">
            <span class="brand-logo"><img src="{{ asset('images/mpp-usim-logo.png') }}" alt="" width="110" height="40"></span>
            <span class="brand-text">MPP USIM Portal</span>
        </a>
        @if ($authUser)
            {{-- Sun/moon theme toggle beside Menu on narrow screens, at the end of the bar on wide ones (UI pass, 24 Nov 2026).
                 It saves to the account, like Settings > Appearance, without reloading the page. --}}
            <div class="d-flex align-items-center gap-2 ms-auto order-{{ $bp }}-last ms-{{ $bp }}-3">
                <button type="button" class="theme-toggle" data-theme-toggle data-url="{{ route('account.appearance.update') }}"
                        aria-pressed="{{ ($authUser->theme_preference ?? 'light') === 'dark' ? 'true' : 'false' }}" aria-label="Dark mode">
                    <span class="icon-sun">@include('partials.icon', ['name' => 'sun', 'size' => 20])</span>
                    <span class="icon-moon">@include('partials.icon', ['name' => 'moon', 'size' => 20])</span>
                </button>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                        aria-controls="mainNav" aria-expanded="false">
                    <span class="navbar-toggler-icon"></span>
                    <span class="ms-1 toggler-text">Menu</span>
                </button>
            </div>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav me-auto">
                    @foreach ($nav as $item)
                        <li class="nav-item">
                            <a class="nav-link d-flex align-items-center gap-2 {{ request()->routeIs($item['active']) ? 'active' : '' }}"
                               @if (request()->routeIs($item['active'])) aria-current="page" @endif
                               href="{{ $item['href'] ?? route($item['route']) }}">@include('partials.icon', ['name' => $item['icon'], 'size' => 18])<span>{{ $item['label'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
                <div class="d-{{ $bp }}-flex align-items-center gap-3 py-2 py-{{ $bp }}-0">
                    @php $unreadCount = $authUser->portalNotifications()->whereNull('read_at')->count(); @endphp
                    <a href="{{ route('notifications.index') }}"
                       class="nav-link notification-link d-inline-flex align-items-center gap-1 mb-2 mb-{{ $bp }}-0 {{ request()->routeIs('notifications.*') ? 'active' : '' }}"
                       @if (request()->routeIs('notifications.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 16 16" fill="currentColor"><path d="M8 16a2 2 0 0 0 2-2H6a2 2 0 0 0 2 2zm.995-14.901a1 1 0 1 0-1.99 0A5.002 5.002 0 0 0 3 6c0 1.098-.5 6-2 7h14c-1.5-1-2-5.902-2-7 0-2.42-1.72-4.44-4.005-4.901z"/></svg>
                        <span class="d-{{ $bp }}-none">Notifications</span>
                        <span class="visually-hidden d-none d-{{ $bp }}-inline">Notifications</span>
                        @if ($unreadCount > 0)
                            <span class="badge rounded-pill nav-count">{{ $unreadCount > 99 ? '99+' : $unreadCount }}<span class="visually-hidden"> unread</span></span>
                        @endif
                    </a>
                    {{-- Account menu: the name opens Settings (19 Nov 2026). --}}
                    <div class="dropdown user-menu mb-2 mb-{{ $bp }}-0">
                        <button type="button" class="user-chip btn btn-link text-decoration-none d-flex align-items-center gap-2 p-0 dropdown-toggle {{ request()->routeIs('account.*') ? 'active' : '' }}"
                                data-bs-toggle="dropdown" aria-expanded="false" title="{{ $authUser->loginIdentifier() }}">
                            @include('partials.avatar', ['person' => $authUser, 'size' => 34])
                            <span class="text-start text-{{ $bp }}-end user-chip-text">
                                <span class="d-block fw-semibold">{{ $authUser->fullName() }}</span>
                                <span class="d-block small">
                                    {{ \App\Models\User::roleLabel($authUser->role) }}<span class="d-{{ $bp }}-none"> · {{ $authUser->loginIdentifier() }}</span>
                                </span>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-{{ $bp }}-end">
                            <li><span class="dropdown-item-text small text-secondary">Signed in as <span class="fw-semibold">{{ $authUser->fullName() }}</span><span class="d-block">{{ \App\Models\User::roleLabel($authUser->role) }} · {{ $authUser->loginIdentifier() }}</span></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('account.*') ? 'active' : '' }}" href="{{ route('account.settings') }}"
                                   @if (request()->routeIs('account.*')) aria-current="page" @endif>Settings</a>
                            </li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item">Sign out</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        @endif
    </div>
</nav>

<main id="main" class="container py-4">
    @include('partials.flash', ['successAsToast' => (bool) auth()->user()])
    @yield('content')
</main>

<footer class="site-footer container py-3 border-top">
    Majlis Perwakilan Pelajar · Universiti Sains Islam Malaysia
</footer>

{{-- Toasts for routine success, and a polite live region for short announcements such as "Dark mode on". --}}
<div class="mpp-toasts" id="mpp-toasts" aria-live="polite" aria-atomic="false">@auth @include('partials.toasts') @endauth</div>
<div class="visually-hidden" id="mpp-announcer" aria-live="polite" aria-atomic="true"></div>

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
