{{-- Submitted proposal details (current version). Used by student and administrator views. --}}
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Submission details</span>
        <span class="small text-secondary">Version {{ $proposal->submission_version }}</span>
    </div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Event title</dt>
            <dd class="col-sm-8">{{ $proposal->title }}</dd>
            <dt class="col-sm-4">Category</dt>
            <dd class="col-sm-8">{{ $proposal->category }}</dd>
            <dt class="col-sm-4">Budget</dt>
            <dd class="col-sm-8">RM {{ number_format((float) $proposal->budget, 2) }}</dd>
            <dt class="col-sm-4">Event date</dt>
            <dd class="col-sm-8">{{ $proposal->event_date->format('d M Y') }}</dd>
            <dt class="col-sm-4">Venue</dt>
            <dd class="col-sm-8">{{ $proposal->venue }}</dd>
            <dt class="col-sm-4">Phase</dt>
            <dd class="col-sm-8">{{ $proposal->phase?->name ?? 'Not in a phase' }}</dd>
            <dt class="col-sm-4">First submitted</dt>
            <dd class="col-sm-8">{{ $proposal->submitted_at->local()->format('d M Y, g:i A') }}</dd>
            @if ($proposal->submission_version > 1)
                <dt class="col-sm-4">Last resubmitted</dt>
                <dd class="col-sm-8">{{ $proposal->last_submitted_at->local()->format('d M Y, g:i A') }}</dd>
            @endif
            <dt class="col-sm-4">Description</dt>
            <dd class="col-sm-8 text-pre-line">{{ $proposal->description }}</dd>
            <dt class="col-sm-4">Kertas Kerja</dt>
            <dd class="col-sm-8 mb-0">
                @forelse ($currentFiles as $file)
                    <a href="{{ route('files.download', $file) }}" class="btn btn-outline-primary btn-sm mb-1">
                        Download Kertas Kerja
                    </a>
                    <span class="small text-secondary d-block">{{ $file->file_name }} · {{ $file->file_size < 1024 ? 'less than 1 KB' : ($file->file_size < 1048576 ? number_format($file->file_size / 1024).' KB' : number_format($file->file_size / 1048576, 1).' MB') }}</span>
                @empty
                    <span class="text-secondary">No file available.</span>
                @endforelse
            </dd>
        </dl>
    </div>
</div>
