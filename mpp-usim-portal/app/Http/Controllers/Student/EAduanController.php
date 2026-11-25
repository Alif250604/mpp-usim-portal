<?php

namespace App\Http\Controllers\Student;

use App\Support\ListSearch;
use App\Enums\AduanStatus;
use App\Exceptions\Domain\InvalidUploadException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EAduanRequest;
use App\Models\EAduan;
use App\Services\EAduanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Journey 6, student side: ADU-01, 02, 03, 05, 06. Reports are private to the submitter and MPP administrators. */
class EAduanController extends Controller
{
    public function __construct(private readonly EAduanService $reports)
    {
    }

    /** ADU-01 My E-Aduan reports (own reports only). */
    public function index(Request $request): View
    {
        $this->authorize('create', EAduan::class);

        $search = ListSearch::term($request);
        $query = $request->user()->eAduanReports()->orderByDesc('created_at')->orderByDesc('complaint_id');
        ListSearch::apply($query, $search, ['title', 'category', ListSearch::labelled('status', AduanStatus::labels())]);

        return view('aduan.index', [
            'reports' => ListSearch::paginate($query, 10),
            'search' => $search,
        ]);
    }

    /** ADU-02 Submit new E-Aduan. */
    public function create(): View
    {
        $this->authorize('create', EAduan::class);

        return view('aduan.form');
    }

    public function store(EAduanRequest $request): RedirectResponse
    {
        $this->authorize('create', EAduan::class);

        try {
            $report = $this->reports->submit($request->user(), $request->reportData(), $request->file('attachments', []));
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['attachments' => $e->getMessage()]);
        }

        return redirect()->route('aduan.show', $report)
            ->with('success', 'Your report was submitted and is Open. Only you and MPP administrators can see it.');
    }

    /** ADU-03 Report received / ADU-05 details / ADU-06 outcome. */
    public function show(EAduan $report): View
    {
        $this->authorize('view', $report);

        return view('aduan.show', [
            'report' => $report,
            'files' => $report->attachments()->orderBy('attachment_id')->get(),
        ]);
    }
}
