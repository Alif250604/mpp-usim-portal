{{-- Letterhead templates in Word, one per letter type (decision 29, 23 Nov 2026). --}}
@php
    $letterTypes = config('portal.letterhead_templates');
    $letterDocs = \App\Models\TemplateDocument::query()->offered(...array_values(\App\Models\TemplateDocument::LETTERHEAD_CATEGORIES))->get()->groupBy('category');
@endphp
@if ($letterDocs->isNotEmpty())
    <section class="card mb-4 max-w-48" aria-labelledby="letter-templates-title">
        <div class="card-body">
            <h2 id="letter-templates-title" class="h5 mb-1 d-flex align-items-center gap-2">@include('partials.icon', ['name' => 'word', 'size' => 20])Letter templates</h2>
            <p class="text-secondary small mb-2">The official MPP format for each type of letter. Change only the parts highlighted in yellow.</p>
            <ul class="list-group list-group-flush">
                @foreach (\App\Models\TemplateDocument::LETTERHEAD_CATEGORIES as $type => $category)
                    @foreach ($letterDocs->get($category, collect()) as $doc)
                        <li class="list-group-item px-0 d-flex flex-wrap align-items-center gap-2">
                            <span class="flex-grow-1">
                                <span class="d-block fw-semibold">{{ $letterTypes[$type] ?? $type }}</span>
                                <span class="text-secondary small">{{ $doc->title }} · .docx · {{ $doc->sizeLabel() }}</span>
                            </span>
                            <a href="{{ route('documents.download', $doc) }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                                @include('partials.icon', ['name' => 'download', 'size' => 16]){{ $type === 'sponsorship' ? 'Download sponsorship template' : 'Download general letter template' }}
                            </a>
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    </section>
@endif
