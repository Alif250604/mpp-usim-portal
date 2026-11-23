<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Sends each signed-in user to the dashboard for their role. */
    public function redirect(Request $request): RedirectResponse
    {
        // Keep any message (for example "e-mail confirmed") for the page this hop leads to.
        $request->session()->reflash();

        return match ($request->user()->role) {
            User::ROLE_OWNER => redirect()->route('owner.dashboard'),
            User::ROLE_ADMIN => redirect()->route('admin.dashboard'),
            default => redirect()->route('student.home'),
        };
    }

    /** AUTH-06 Student home: only the student's own records are counted. The view only draws (22 Nov 2026). */
    public function student(Request $request): View
    {
        $student = $request->user();
        $proposalCounts = $student->proposals()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $today = now()->setTimezone(config('app.display_timezone'))->toDateString();

        return view('student.home', [
            'submitted' => (int) $proposalCounts->sum(),
            'needsAction' => (int) ($proposalCounts['revision_requested'] ?? 0),
            'lettersWaiting' => $student->letterheadRequests()->where('status', 'pending')->count(),
            'lettersIssued' => $student->letterheadRequests()->where('status', 'issued')->count(),
            'feedCount' => Announcement::query()->activeFeed()->count(),
            'upcomingDuties' => $student->volunteerRegistrations()->where('status', 'registered')
                ->whereHas('program', fn ($q) => $q->whereDate('event_date', '>=', $today))->count(),
            // The next duty the student registered for, highlighted on the tile (UI pass, 24 Nov 2026).
            'nextDuty' => VolunteerProgram::query()
                ->whereHas('registrations', fn ($q) => $q->where('user_id', $student->getKey())->where('status', 'registered'))
                ->whereDate('event_date', '>=', $today)
                ->orderBy('event_date')->orderBy('program_id')->first(),
            'reportsOpen' => $student->eAduanReports()->whereIn('status', ['open', 'in_progress'])->count(),
        ]);
    }

    /** MPP Administrator dashboard: the queues and what is waiting. The view only draws (22 Nov 2026). */
    public function admin(): View
    {
        return view('admin.dashboard', [
            'awaiting' => Proposal::whereIn('status', ['pending', 'under_review'])->count(),
            'activeReports' => EAduan::whereIn('status', ['open', 'in_progress'])->count(),
            'openPrograms' => VolunteerProgram::where('status', 'open')->count(),
            'pendingLetters' => LetterheadRequest::where('status', 'pending')->count(),
            'published' => Announcement::query()->activeFeed()->count(),
            'drafts' => Announcement::where('status', 'draft')->count(),
        ]);
    }

    /** OWN-01 Owner dashboard */
    public function owner(): View
    {
        return view('owner.dashboard', [
            'pendingCount' => User::where('status', User::STATUS_PENDING)->count(),
            // The registration waiting longest, opened by "Start verifying" (UI pass, 24 Nov 2026).
            'oldestPending' => User::where('status', User::STATUS_PENDING)->orderBy('created_at')->orderBy('user_id')->first(),
            'counts' => User::query()
                ->selectRaw('role, status, count(*) as total')
                ->groupBy('role', 'status')
                ->get(),
            'recentLogs' => AuditLog::with('user')
                ->whereIn('action_performed', ['account_approved', 'account_rejected', 'account_identifiers_released', 'account_status_changed', 'account_role_changed', 'account_registered', 'owner_created'])
                ->latest('timestamp')->latest('log_id')
                ->limit(5)->get(),
        ]);
    }
}
