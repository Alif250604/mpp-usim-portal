{{-- Original report, shared by the student and administrator views. --}}
<div class="card mb-4">
    <div class="card-header">{{ $heading ?? 'Report details' }}</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Title</dt>
            <dd class="col-sm-8">{{ $report->title }}</dd>
            <dt class="col-sm-4">Category</dt>
            <dd class="col-sm-8">{{ $report->category }}</dd>
            <dt class="col-sm-4">Location</dt>
            <dd class="col-sm-8">{{ $report->location ?? 'Not given' }}</dd>
            <dt class="col-sm-4">Submitted</dt>
            <dd class="col-sm-8">{{ $report->created_at->local()->format('d M Y, g:i A') }}</dd>
            <dt class="col-sm-4">Description</dt>
            <dd class="col-sm-8" style="white-space: pre-line">{{ $report->description }}</dd>
            <dt class="col-sm-4">Evidence</dt>
            <dd class="col-sm-8 mb-0">
                @forelse ($files as $file)
                    <div class="mb-1">
                        <a href="{{ route('files.download', $file) }}">{{ $file->file_name }}</a>
                        <span class="small text-secondary">· {{ $file->file_size < 1024 ? 'less than 1 KB' : ($file->file_size < 1048576 ? number_format($file->file_size / 1024).' KB' : number_format($file->file_size / 1048576, 1).' MB') }}</span>
                    </div>
                @empty
                    <span class="text-secondary">None</span>
                @endforelse
            </dd>
        </dl>
    </div>
</div>
