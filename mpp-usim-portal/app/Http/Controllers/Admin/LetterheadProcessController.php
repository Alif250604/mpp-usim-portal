<?php

namespace App\Http\Controllers\Admin;

use App\Support\ListSearch;
use App\Enums\LetterheadStatus;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Models\LetterheadRequest;
use App\Services\AuditLogger;
use App\Services\LetterheadService;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Journey 3, administrator side: LTR-04 Process letterhead (issue an uploaded PDF, or reject). */
class LetterheadProcessController extends Controller
{
    public function __construct(private readonly LetterheadService $letterheads)
    {
    }

    public function index(Request $request): View
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(array_merge(LetterheadStatus::values(), ['all']))]])['tab'] ?? 'pending';

        $query = LetterheadRequest::query()->with('user');
        if ($tab !== 'all') {
            $query->where('status', $tab);
        }
        $search = ListSearch::term($request);
        ListSearch::apply($query, $search, [
            'purpose', 'user.@name', 'user.matric_no',
            ListSearch::labelled('template_type', config('portal.letterhead_templates')),
            ListSearch::labelled('status', LetterheadStatus::labels()),
            ListSearch::reference('request_id'),
        ]);

        // Pending: the most urgent "date needed" first, requests with no date after them (decision 36:
        // MariaDB sorts NULL first, which put undated requests on top); otherwise newest first.
        $tab === 'pending'
            ? LetterheadRequest::orderPendingQueue($query)
            : $query->orderByDesc('updated_at');

        \App\Support\QueueReturn::remember($request, 'admin.letterheads.index');

        return view('admin.letterheads.index', [
            'tab' => $tab,
            'requests' => ListSearch::paginate($query->orderBy('request_id'), 15),
            'search' => $search,
            'counts' => LetterheadRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /** Full report of every letterhead request as CSV (decided by the researcher, 20 Nov 2026). Audited. */
    public function report(Request $request): StreamedResponse
    {
        AuditLogger::log($request->user(), 'letterhead_report_downloaded', $request->user());
        $templates = config('portal.letterhead_templates');
        $local = fn ($t) => $t?->setTimezone(config('app.display_timezone'))->format('j M Y, g:i A') ?? '';

        $rows = LetterheadRequest::query()->with(['user', 'issuer'])->orderBy('created_at')->orderBy('request_id')->get()
            ->values()->map(fn (LetterheadRequest $r, $i) => [
                $i + 1, $local($r->created_at), $r->user->fullName(), $r->user->matric_no ?? '', $r->user->facultyName() ?? '',
                $templates[$r->template_type] ?? $r->template_type, $r->purpose, $r->date_needed?->format('j M Y') ?? '',
                $r->status->label(), $r->issuer?->fullName() ?? '', $local($r->issued_at), $local($r->updated_at),
            ]);

        return CsvExport::download(
            CsvExport::filename('letterhead-report'),
            ['No.', 'Requested at', 'Student', 'Matric number', 'Faculty', 'Template', 'Purpose and recipient', 'Date needed', 'Status', 'Issued by', 'Issued at', 'Last updated'],
            $rows,
        );
    }

    public function show(LetterheadRequest $letterhead): View
    {
        $this->authorize('process', $letterhead);

        return view('admin.letterheads.show', [
            'letterhead' => $letterhead->load(['user', 'issuer']),
            'files' => $letterhead->attachments()->orderBy('attachment_id')->get(),
        ]);
    }

    public function issue(Request $request, LetterheadRequest $letterhead): RedirectResponse
    {
        $this->authorize('process', $letterhead);
        $upload = config('portal.uploads.letterhead_issued');

        $request->validate([
            'letter_pdf' => ['required', 'file', 'max:'.$upload['max_kb'], 'mimetypes:application/pdf'],
        ], [
            'letter_pdf.required' => 'Upload the prepared official letter as a PDF.',
            'letter_pdf.mimetypes' => 'The official letter must be a PDF file.',
            'letter_pdf.max' => 'The PDF can be at most '.round($upload['max_kb'] / 1024).' MB.',
        ]);

        try {
            $this->letterheads->issue($request->user(), $letterhead->getKey(), $request->file('letter_pdf'));
        } catch (InvalidUploadException $e) {
            return back()->withErrors(['letter_pdf' => $e->getMessage()]);
        } catch (StaleRecordException) {
            return redirect()->route('admin.letterheads.show', $letterhead)
                ->with('warning', 'This request was already processed by someone else, so nothing was changed. Its current state is shown below.');
        } catch (DomainException $e) {
            return redirect()->route('admin.letterheads.show', $letterhead)->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.letterheads.show', $letterhead)
            ->with('success', 'Letterhead issued. The student has been notified and can now download the PDF.');
    }

    public function reject(Request $request, LetterheadRequest $letterhead): RedirectResponse
    {
        $this->authorize('process', $letterhead);

        $data = $request->validate([
            'reason_code' => ['required', Rule::in(array_keys(config('portal.letterhead_reject_reasons')))],
        ], ['reason_code.required' => 'Choose a reason for rejecting the request.']);

        try {
            $this->letterheads->reject($request->user(), $letterhead->getKey(), $data['reason_code']);
        } catch (StaleRecordException) {
            return redirect()->route('admin.letterheads.show', $letterhead)
                ->with('warning', 'This request was already processed by someone else, so nothing was changed. Its current state is shown below.');
        } catch (DomainException $e) {
            return redirect()->route('admin.letterheads.show', $letterhead)->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.letterheads.show', $letterhead)
            ->with('success', 'Request rejected. The student has been notified.');
    }
}
