<?php

namespace App\Http\Controllers\Student;

use App\Support\ListSearch;
use App\Enums\LetterheadStatus;
use App\Exceptions\Domain\InvalidUploadException;
use App\Http\Controllers\Controller;
use App\Http\Requests\LetterheadRequestForm;
use App\Models\LetterheadRequest;
use App\Services\LetterheadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Journey 3, student side: LTR-01, 02, 03, 05, 06. */
class LetterheadController extends Controller
{
    public function __construct(private readonly LetterheadService $letterheads)
    {
    }

    /** LTR-01 / LTR-06 My letterhead requests (own records only). */
    public function index(Request $request): View
    {
        $this->authorize('create', LetterheadRequest::class);

        $search = ListSearch::term($request);
        $query = $request->user()->letterheadRequests()->orderByDesc('created_at')->orderByDesc('request_id');
        ListSearch::apply($query, $search, [
            'purpose',
            ListSearch::labelled('template_type', config('portal.letterhead_templates')),
            ListSearch::labelled('status', LetterheadStatus::labels()),
            ListSearch::reference('request_id'),
        ]);

        return view('letterheads.index', [
            'requests' => ListSearch::paginate($query, 10),
            'search' => $search,
        ]);
    }

    /** LTR-02 Request MPP letterhead. */
    public function create(): View
    {
        $this->authorize('create', LetterheadRequest::class);

        return view('letterheads.form');
    }

    public function store(LetterheadRequestForm $request): RedirectResponse
    {
        $this->authorize('create', LetterheadRequest::class);

        try {
            $letterhead = $this->letterheads->request($request->user(), $request->requestData(), $request->file('attachments', []));
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['attachments' => $e->getMessage()]);
        }

        return redirect()->route('letterheads.show', $letterhead)
            ->with('success', 'Your request was recorded and is Pending. An MPP administrator will process it.');
    }

    /** LTR-03 Request status / LTR-05 Issued letterhead. */
    public function show(LetterheadRequest $letterhead): View
    {
        $this->authorize('view', $letterhead);

        return view('letterheads.show', [
            'letterhead' => $letterhead->load('issuer'),
            'files' => $letterhead->attachments()->orderBy('attachment_id')->get(),
        ]);
    }
}
