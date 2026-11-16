{{-- Request details shared by the student and administrator views. --}}
<div class="card mb-4">
    <div class="card-header">Request details</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Template type</dt>
            <dd class="col-sm-8">{{ config('portal.letterhead_templates')[$letterhead->template_type] ?? \Illuminate\Support\Str::headline($letterhead->template_type) }}</dd>
            <dt class="col-sm-4">Date needed</dt>
            <dd class="col-sm-8">{{ $letterhead->date_needed?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-4">Requested</dt>
            <dd class="col-sm-8">{{ $letterhead->created_at->local()->format('d M Y, g:i A') }}</dd>
            <dt class="col-sm-4">Purpose and recipient</dt>
            <dd class="col-sm-8" style="white-space: pre-line">{{ $letterhead->purpose }}</dd>
            <dt class="col-sm-4">Supporting documents</dt>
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
