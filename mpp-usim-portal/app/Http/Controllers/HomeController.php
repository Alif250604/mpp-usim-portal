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
        // The query narrows; Proposal::reportIsDue() (the rule the report form and its policy use) decides.
        $reportsDue = $student->proposals()->where('status', 'approved')->whereDate('event_date', '<', $today)
            ->whereDoesntHave('report')->orderBy('event_date')->get(['proposal_id', 'user_id', 'title', 'status', 'event_date'])
            ->filter(fn (Proposal $p) => $p->reportIsDue())->values();
        $letterCounts = $student->letterheadRequests()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $aduanCounts = $student->eAduanReports()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('student.home', [
            // Interactive home (decision 35, 26 Nov 2026): greeting, to-do list, events, notices and quick links.
            'unread' => $student->portalNotifications()->whereNull('read_at')->count(),
            'reportsDue' => $reportsDue,
            // Decision 36: every proposal sent back for revision (up to 5), each with its own Revise button.
            'revisions' => $student->proposals()->where('status', 'revision_requested')
                ->orderBy('updated_at')->orderBy('proposal_id')->limit(5)->get(['proposal_id', 'title', 'status', 'updated_at']),
            'recent' => $this->recentSubmissions($student),
            'proposalCounts' => $proposalCounts,
            'letterCounts' => $letterCounts,
            'aduanCounts' => $aduanCounts,
            'upcoming' => CalendarEntries::upcoming($student, 3, 60),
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
            // Review queue (decision 36): the first three of each queue, in the same scope and order as its list
            // (proposals: oldest submission first; letterheads: soonest date needed; E-Aduan: priority, then oldest).
            'proposalQueue' => Proposal::with('user')->whereIn('status', ['pending', 'under_review'])
                ->orderBy('last_submitted_at')->orderBy('proposal_id')->limit(3)->get(),
            'letterQueue' => LetterheadRequest::orderPendingQueue(LetterheadRequest::with('user')->where('status', 'pending'))
                ->orderBy('request_id')->limit(3)->get(),
            'aduanQueue' => EAduan::with('user')->whereIn('status', ['open', 'in_progress'])
                ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")->orderBy('created_at')->orderBy('complaint_id')->limit(3)->get(),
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

    /**
     * OWN-01 Owner dashboard. The System Owner governs accounts (verification, status, role) and reads the
     * audit log; proposals, letterheads, E-Aduan and volunteer records are not theirs (thesis Table 4.1), so the
     * overview counts accounts only. Each metric opens the owner list with the same filter (decision 36).
     */
    public function owner(): View
    {
        $pending = User::where('status', User::STATUS_PENDING)->orderBy('created_at')->orderBy('user_id');

        return view('owner.dashboard', [
            'pendingCount' => (clone $pending)->count(),
            // The registration waiting longest, opened by "Start verifying" (UI pass, 24 Nov 2026).
            'oldestPending' => (clone $pending)->first(),
            // The records behind the main metric: the five registrations waiting longest, as the list orders them.
            'pendingList' => (clone $pending)->limit(5)->get(),
            'suspendedCount' => User::where('status', User::STATUS_SUSPENDED)->count(),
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

    /**
     * The student's five most recent submissions across proposals, letterhead requests and E-Aduan, newest first
     * (decision 36). Only their own records; each row opens the record's own page.
     */
    private function recentSubmissions(User $student): \Illuminate\Support\Collection
    {
        $proposals = $student->proposals()->latest('created_at')->latest('proposal_id')->limit(5)
            ->get(['proposal_id', 'title', 'status', 'created_at', 'submitted_at'])
            ->map(fn (Proposal $p) => [
                'type' => 'Event proposal', 'icon' => 'proposal', 'kind' => 'proposal', 'status' => $p->status,
                'title' => $p->title, 'url' => route('proposals.show', $p), 'at' => $p->submitted_at ?? $p->created_at,
            ]);
        $letters = $student->letterheadRequests()->latest('created_at')->latest('request_id')->limit(5)
            ->get(['request_id', 'purpose', 'status', 'created_at'])
            ->map(fn (LetterheadRequest $r) => [
                'type' => 'Letterhead request', 'icon' => 'letterhead', 'kind' => 'letterhead', 'status' => $r->status,
                'title' => \Illuminate\Support\Str::limit($r->purpose, 60), 'url' => route('letterheads.show', $r), 'at' => $r->created_at,
            ]);
        $reports = $student->eAduanReports()->latest('created_at')->latest('complaint_id')->limit(5)
            ->get(['complaint_id', 'title', 'status', 'created_at'])
            ->map(fn (EAduan $a) => [
                'type' => 'E-Aduan report', 'icon' => 'aduan', 'kind' => 'aduan', 'status' => $a->status,
                'title' => $a->title, 'url' => route('aduan.show', $a), 'at' => $a->created_at,
            ]);

        return $proposals->concat($letters)->concat($reports)
            ->sortByDesc(fn (array $r) => $r['at']->getTimestamp())->take(5)->values();
    }
}
