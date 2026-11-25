<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Support\CalendarEntries;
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

        // Approved programmes that have taken place and still need their post-program report (decision 34).
        $reportsDue = $student->proposals()->where('status', 'approved')->whereDate('event_date', '<', $today)
            ->whereDoesntHave('report')->orderBy('event_date')->get(['proposal_id', 'title', 'event_date']);
        $letterCounts = $student->letterheadRequests()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $aduanCounts = $student->eAduanReports()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('student.home', [
            // Interactive home (decision 35, 26 Nov 2026): greeting, to-do list, events, notices and quick links.
            'unread' => $student->portalNotifications()->whereNull('read_at')->count(),
            'reportsDue' => $reportsDue,
            'revisionProposal' => ($proposalCounts['revision_requested'] ?? 0) === 1
                ? $student->proposals()->where('status', 'revision_requested')->first(['proposal_id', 'title']) : null,
            'proposalCounts' => $proposalCounts,
            'letterCounts' => $letterCounts,
            'aduanCounts' => $aduanCounts,
            'upcoming' => CalendarEntries::upcoming($student, 5, 60),
            // Latest notices (back on the home page, decision 35 changes decision 31 (1)).
            'latestNotices' => Announcement::query()->activeFeed()->limit(3)->get(),
            'phase' => ProposalPhase::current(),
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
    public function admin(Request $request): View
    {
        $tz = config('app.display_timezone');

        return view('admin.dashboard', [
            // "Waiting for you" (decision 35): the item that has waited longest or is most urgent in each queue.
            'oldestProposal' => Proposal::with('user')->whereIn('status', ['pending', 'under_review'])
                ->orderBy('last_submitted_at')->orderBy('proposal_id')->first(),
            'urgentLetter' => LetterheadRequest::with('user')->where('status', 'pending')
                ->orderByRaw('date_needed IS NULL')->orderBy('date_needed')->orderBy('created_at')->orderBy('request_id')->first(),
            'urgentReport' => EAduan::with('user')->whereIn('status', ['open', 'in_progress'])
                ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")->orderBy('created_at')->orderBy('complaint_id')->first(),
            'weekEvents' => CalendarEntries::upcoming($request->user(), 6, 7),
            'today' => now()->setTimezone($tz)->toDateString(),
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
