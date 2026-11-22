{{-- Review history: one decision per submitted version (append-only). --}}
<div class="card">
    <div class="card-header">Review history</div>
    @if ($proposal->reviews->isEmpty())
        <div class="card-body text-secondary">No decision has been recorded yet.</div>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($proposal->reviews as $review)
                <li class="list-group-item">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span>@include('partials.proposal-status', ['status' => $review->decision]) <span class="small text-secondary ms-1">Version {{ $review->submission_version }}</span></span>
                        <span class="small text-secondary">{{ $review->reviewed_at->local()->format('j M Y, g:i A') }}</span>
                    </div>
                    @if ($showReviewer ?? false)
                        <div class="small text-secondary mt-1">By {{ $review->reviewer->fullName() }}</div>
                    @endif
                    @if ($review->comments)
                        <div class="mt-2 text-pre-line">{{ $review->comments }}</div>
                    @endif
                    @foreach ($review->documents as $doc)
                        <div class="mt-2">
                            <a href="{{ route('files.download', $doc) }}" class="btn btn-sm btn-outline-primary">Download approval document<span class="visually-hidden">: {{ $doc->file_name }}</span></a>
                            <span class="small text-secondary ms-1">{{ $doc->file_name }}, uploaded {{ $doc->uploaded_at->local()->format('j M Y') }}</span>
                        </div>
                    @endforeach
                </li>
            @endforeach
        </ul>
    @endif
</div>
