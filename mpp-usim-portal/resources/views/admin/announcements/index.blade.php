@extends('layouts.app')

@section('title', 'Manage announcements')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h3 page-title mb-1 d-flex align-items-center gap-2"><span class="page-icon">@include('partials.icon', ['name' => 'announcement', 'size' => 22])</span>Manage announcements</h1>
            <p class="text-secondary mb-0">Drafts are private to administrators. Published notices appear in the campus feed until they expire or are archived.</p>
        </div>
        <a href="{{ route('admin.announcements.create') }}" class="btn btn-primary">Create announcement</a>
    </div>

    <ul class="nav nav-pills mb-3 flex-wrap gap-1" aria-label="Filter by status">
        @foreach (['draft' => 'Drafts', 'published' => 'Published', 'archived' => 'Archived'] as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif
                   href="{{ route('admin.announcements.index', array_filter(['tab' => $key, 'q' => $search])) }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
            </li>
        @endforeach
    </ul>

    {{-- Search bar (decision 34): searches every page of this list, keeps its filters, starts again on page 1. --}}
    @include('partials.list-search', ['route' => 'admin.announcements.index', 'label' => 'Search announcements', 'placeholder' => 'Title, text or author', 'term' => $search, 'keep' => ['tab' => $tab], 'results' => $announcements])

    @if ($announcements->isEmpty() && $search !== '')
        @include('partials.search-empty', ['route' => 'admin.announcements.index', 'term' => $search, 'noun' => 'announcements', 'keep' => ['tab' => $tab]])
    @elseif ($announcements->isEmpty())
        <div class="card card-body text-center py-5">
            <h2 class="h5">No {{ $tab === 'draft' ? 'drafts' : $tab.' announcements' }}</h2>
            <p class="text-secondary mb-0">
                @if ($tab === 'published') Nothing is in the student feed right now. @endif
                <a href="{{ route('admin.announcements.create') }}">Create an announcement</a>.
            </p>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-stack mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">Title</th>
                        <th scope="col">{{ $tab === 'draft' ? 'Last edited' : 'Published' }}</th>
                        <th scope="col">Expires</th>
                        <th scope="col">Author</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($announcements as $a)
                        @php $expired = $a->expires_at && $a->expires_at->isPast(); @endphp
                        <tr>
                            <td data-label="Title" class="fw-semibold">
                                {{ $a->title }}
                                @if ($a->status === \App\Enums\AnnouncementStatus::Published && $expired)
                                    <span class="badge status-badge status-closed ms-1">Expired — hidden from feed</span>
                                @endif
                            </td>
                            <td data-label="{{ $tab === 'draft' ? 'Last edited' : 'Published' }}">
                                {{ ($tab === 'draft' ? $a->updated_at : $a->published_at)?->local()->format('j M Y, g:i A') }}
                            </td>
                            <td data-label="Expires">{{ $a->expires_at ? $a->expires_at->local()->format('j M Y, g:i A') : 'No expiry' }}</td>
                            <td data-label="Author">{{ $a->author->fullName() }}</td>
                            <td class="cell-actions text-end">
                                <div class="d-flex gap-1 justify-content-end flex-wrap">
                                    @if ($a->status !== \App\Enums\AnnouncementStatus::Archived)
                                        <a href="{{ route('admin.announcements.edit', $a) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                    @endif
                                    @if (\App\Models\EmailBroadcast::itemIsSendable($a))
                                        {{-- Decision 30: e-mail this announcement to students, now or later. --}}
                                        <a href="{{ route('admin.email.create', ['type' => 'announcement', 'id' => $a->announcement_id]) }}" class="btn btn-outline-primary btn-sm">E-mail to students<span class="visually-hidden">: {{ $a->title }}</span></a>
                                    @endif
                                    @if ($a->status === \App\Enums\AnnouncementStatus::Published)
                                        <form method="POST" action="{{ route('admin.announcements.archive', $a) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-danger btn-sm"
                                                    data-confirm="Archive “{{ $a->title }}”? It will leave the student feed and cannot be re-published." data-confirm-title="Archive notice" data-confirm-ok="Archive notice" data-confirm-cancel="Keep it published" data-confirm-danger
                                                    data-loading-text="Archiving…">Archive notice</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $announcements->links() }}</div>
    @endif
@endsection
