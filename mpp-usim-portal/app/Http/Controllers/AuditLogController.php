<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\RecordLinks;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * OWN-06 / SUP-03 / SUP-04 Audit log. Available to MPP administrators and the
 * System Owner (thesis Table 4.1). Entries hold allowlisted metadata only.
 * Audit access never overrides module privacy: a target record is linked only
 * when the viewer's normal policy allows opening it.
 */
class AuditLogController extends Controller
{
    /** Areas a viewer can filter by (target_entity aliases). */
    public const AREAS = [
        'user' => 'Accounts',
        'proposal' => 'Event proposals',
        'letterhead_request' => 'Letterheads',
        'announcement' => 'Announcements',
        'volunteer_program' => 'Volunteer programs',
        'volunteer_registration' => 'Volunteer registrations',
        'e_aduan' => 'E-Aduan',
        'attachment' => 'File downloads',
        'proposal_phase' => 'Proposal phases',
    ];

    public function index(Request $request): View
    {
        $actions = AuditLog::query()->distinct()->orderBy('action_performed')->pluck('action_performed');

        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::AREAS))],
        ]);

        $logs = AuditLog::with('user')
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action_performed', $a))
            ->when($filters['area'] ?? null, fn ($q, $a) => $q->where('target_entity', $a))
            ->orderByDesc('timestamp')->orderByDesc('log_id')
            ->paginate(20)
            ->withQueryString();

        \App\Support\QueueReturn::remember($request, 'audit.index');

        return view('audit.index', ['logs' => $logs, 'actions' => $actions, 'filters' => $filters, 'areas' => self::AREAS]);
    }

    public function show(Request $request, AuditLog $log): View
    {
        $log->load('user');
        $viewer = $request->user();

        // Account targets show the person's name (account governance); other targets
        // show only their area and ID, plus a link if this viewer may open the record.
        $target = $log->target_entity === 'user' && $log->target_id ? User::find($log->target_id) : null;
        $recordUrl = RecordLinks::urlFor($viewer, $log->target_entity, $log->target_id);

        return view('audit.show', [
            'log' => $log,
            'target' => $target,
            'recordUrl' => $recordUrl,
            'areaLabel' => self::AREAS[$log->target_entity] ?? $log->target_entity,
        ]);
    }
}
