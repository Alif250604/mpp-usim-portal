<?php

namespace App\Http\Controllers\Admin;

use App\Support\ListSearch;
use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Models\EAduan;
use App\Services\EAduanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\View\View;
use InvalidArgumentException;

/** Journey 6, administrator side: ADU-04 Review E-Aduan. */
class EAduanReviewController extends Controller
{
    public function __construct(private readonly EAduanService $reports)
    {
    }

    /** Structured queue: active reports first, highest priority then oldest. */
    public function index(Request $request): View
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(array_merge(['active', 'all'], AduanStatus::values()))]])['tab'] ?? 'active';

        $query = EAduan::query()->with('user');
        match ($tab) {
            'all' => null,
            'active' => $query->whereIn('status', [AduanStatus::Open->value, AduanStatus::InProgress->value]),
            default => $query->where('status', $tab),
        };

        $search = ListSearch::term($request);
        ListSearch::apply($query, $search, [
            'title', 'category', 'user.@name', 'user.matric_no',
            ListSearch::labelled('status', AduanStatus::labels()),
            ListSearch::labelled('priority', ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low']),
        ]);

        $query->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")->orderBy('created_at')->orderBy('complaint_id');

        \App\Support\QueueReturn::remember($request, 'admin.aduan.index');

        return view('admin.aduan.index', [
            'tab' => $tab,
            'reports' => ListSearch::paginate($query, 15),
            'search' => $search,
            'counts' => EAduan::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(EAduan $report): View
    {
        $this->authorize('view', $report);

        return view('admin.aduan.show', [
            'report' => $report->load('user'),
            'files' => $report->attachments()->orderBy('attachment_id')->get(),
            'next' => EAduanService::nextStatuses($report->status),
        ]);
    }

    public function update(Request $request, EAduan $report): RedirectResponse
    {
        $this->authorize('updateStatus', $report);

        $data = $request->validate([
            'expected_status' => ['required', new Enum(AduanStatus::class)],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', new Enum(AduanStatus::class)],
            'priority' => ['required', new Enum(AduanPriority::class)],
            'reason_code' => ['nullable', Rule::in(array_keys(config('portal.e_aduan_close_reasons')))],
        ]);

        $from = AduanStatus::from($data['expected_status']);
        $to = AduanStatus::from($data['status']);

        // Only send a reason when it applies (closing without resolving).
        $reason = EAduanService::needsReason($from, $to) ? ($data['reason_code'] ?? null) : null;
        if (EAduanService::needsReason($from, $to) && $reason === null) {
            return back()->withInput()->withErrors(['reason_code' => 'Choose why the report is being closed without being resolved.']);
        }

        try {
            $updated = $this->reports->updateStatus($request->user(), $report->getKey(), $from, (int) $data['expected_revision'], $to, AduanPriority::from($data['priority']), $reason);
        } catch (StaleRecordException) {
            return redirect()->route('admin.aduan.show', $report)
                ->with('warning', 'Another administrator changed this report (its status or priority) after you opened it, so your update was not saved. The latest version is shown below; check it and submit again if still needed.');
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['reason_code' => $e->getMessage()]);
        } catch (DomainException $e) {
            return redirect()->route('admin.aduan.show', $report)->with('warning', $e->getMessage());
        }

        $message = $updated->wasChanged('status')
            ? 'Report updated to '.$updated->status->label().'. The student has been notified.'
            : ($updated->wasChanged('priority') ? 'Priority updated.' : 'No changes were made.');

        return redirect()->route('admin.aduan.show', $report)->with('success', $message);
    }
}
