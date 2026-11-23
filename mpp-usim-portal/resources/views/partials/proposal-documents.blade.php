{{-- Official proposal forms and formats in Word (decision 29, 23 Nov 2026). Students and MPP administrators. --}}
@php
    $proposalDocs = \App\Models\TemplateDocument::query()->offered(...\App\Models\TemplateDocument::PROPOSAL_CATEGORIES)->get()->groupBy('category');
@endphp
@if ($proposalDocs->isNotEmpty())
    <section class="card mb-4" aria-labelledby="proposal-docs-title">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                <div>
                    <h2 id="proposal-docs-title" class="h5 mb-1 d-flex align-items-center gap-2">@include('partials.icon', ['name' => 'word', 'size' => 20])Proposal forms and formats</h2>
                    <p class="text-secondary small mb-0">Official JkPA documents in Word format. Fill them in and attach them to your Kertas Kerja.</p>
                </div>
                <a href="{{ route('documents.proposal-zip') }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1">
                    @include('partials.icon', ['name' => 'download', 'size' => 16])Download all (.zip)
                </a>
            </div>
            @foreach (\App\Models\TemplateDocument::PROPOSAL_CATEGORIES as $category)
                @continue(! $proposalDocs->has($category))
                <h3 class="h6 text-secondary mt-3 mb-1">{{ \App\Models\TemplateDocument::CATEGORIES[$category] }}</h3>
                <ul class="list-group list-group-flush">
                    @foreach ($proposalDocs[$category] as $doc)
                        <li class="list-group-item px-0 d-flex align-items-center gap-2">
                            <span class="flex-grow-1">{{ $doc->title }} <span class="text-secondary small">· .docx · {{ $doc->sizeLabel() }}</span></span>
                            <a href="{{ route('documents.download', $doc) }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                                @include('partials.icon', ['name' => 'download', 'size' => 16])Download<span class="visually-hidden"> {{ $doc->title }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>
@endif
