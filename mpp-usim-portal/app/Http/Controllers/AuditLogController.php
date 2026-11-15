<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * OWN-06 / SUP-03 / SUP-04 Audit log. Available to MPP administrators and the
 * System Owner (thesis Table 4.1). Entries hold metadata only, never secrets.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $actions = AuditLog::query()->distinct()->orderBy('action_performed')->pluck('action_performed');

        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:64'],
        ]);

        $logs = AuditLog::with('user')
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action_performed', $a))
            ->orderByDesc('timestamp')->orderByDesc('log_id')
            ->paginate(20)
            ->withQueryString();

        return view('audit.index', compact('logs', 'actions', 'filters'));
    }

    public function show(AuditLog $log): View
    {
        $log->load('user');

        $target = null;
        // Only account targets are resolved to a name; other targets show their alias and ID,
        // so audit access never reveals private record content (e.g. E-Aduan text).
        if ($log->target_entity === 'user' && $log->target_id) {
            $target = \App\Models\User::find($log->target_id);
        }

        return view('audit.show', compact('log', 'target'));
    }
}
