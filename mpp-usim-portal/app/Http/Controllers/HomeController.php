<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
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

    /** AUTH-06 Student home */
    public function student(): View
    {
        return view('student.home');
    }

    /** MPP Administrator dashboard (modules arrive in later journeys). */
    public function admin(): View
    {
        return view('admin.dashboard');
    }

    /** OWN-01 Owner dashboard */
    public function owner(): View
    {
        return view('owner.dashboard', [
            'pendingCount' => User::where('status', User::STATUS_PENDING)->count(),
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
