<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Models\TemplateDocument;
use App\Services\TemplateDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** MPP administrators manage the forms and templates that students download (decision 29, 23 Nov 2026). */
class TemplateDocumentController extends Controller
{
    public function __construct(private readonly TemplateDocumentService $documents)
    {
    }

    public function index(): View
    {
        $all = TemplateDocument::query()->with('uploader')->orderBy('sort_order')->orderBy('title')->orderByDesc('document_id')->get();

        return view('admin.documents.index', [
            'groups' => collect(TemplateDocument::CATEGORIES)->map(fn ($label, $key) => [
                'label' => $label,
                'current' => $all->where('category', $key)->where('status', '!=', TemplateDocument::STATUS_REPLACED)->values(),
                'earlier' => $all->where('category', $key)->where('status', TemplateDocument::STATUS_REPLACED)->values(),
            ]),
            'upload' => config('portal.uploads.template_document'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $max = config('portal.uploads.template_document.max_kb');
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(TemplateDocument::CATEGORIES))],
            'title' => ['required', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'document' => ['required', 'file', 'max:'.$max],
        ], [
            'category.required' => 'Choose where the document is offered.',
            'title.required' => 'Enter the name students will see.',
            'document.required' => 'Choose the Word (.docx) file to upload.',
            'document.max' => 'The file can be at most '.round($max / 1024).' MB.',
        ]);

        try {
            $this->documents->upload($request->user(), $data['category'], $data['title'], $request->file('document'), (int) ($data['sort_order'] ?? 0));
        } catch (InvalidUploadException $e) {
            return back()->withInput()->withErrors(['document' => $e->getMessage()]);
        }

        return redirect()->route('admin.documents.index')->with('success', 'Document uploaded. Students can download it now.');
    }

    public function replace(Request $request, TemplateDocument $document): RedirectResponse
    {
        $max = config('portal.uploads.template_document.max_kb');
        $request->validate(
            ['replacement' => ['required', 'file', 'max:'.$max]],
            ['replacement.required' => 'Choose the new Word (.docx) file.', 'replacement.max' => 'The file can be at most '.round($max / 1024).' MB.'],
        );

        try {
            $this->documents->replace($request->user(), $document->getKey(), $request->file('replacement'));
        } catch (InvalidUploadException $e) {
            return back()->withErrors(['replacement_'.$document->getKey() => $e->getMessage()]);
        } catch (StaleRecordException) {
            return redirect()->route('admin.documents.index')->with('warning', 'That document was already replaced by someone else, so nothing was changed.');
        }

        return redirect()->route('admin.documents.index')->with('success', '"'.$document->title.'" replaced. The earlier version is kept below.');
    }

    public function visibility(Request $request, TemplateDocument $document): RedirectResponse
    {
        $hidden = $request->validate(['hidden' => ['required', 'boolean']])['hidden'];

        try {
            $this->documents->setHidden($request->user(), $document->getKey(), (bool) $hidden);
        } catch (StaleRecordException) {
            return redirect()->route('admin.documents.index')->with('warning', 'That version was replaced, so it cannot be shown or hidden.');
        }

        return redirect()->route('admin.documents.index')->with('success', $hidden
            ? '"'.$document->title.'" is hidden from students.'
            : '"'.$document->title.'" is offered to students again.');
    }
}
