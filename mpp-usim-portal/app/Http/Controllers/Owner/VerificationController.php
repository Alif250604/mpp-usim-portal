<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountService;
use App\Services\StaleAccountException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VerificationController extends Controller
{
    /** OWN-02 Pending registrations */
    public function index(): View
    {
        return view('owner.verifications.index', [
            'pending' => User::where('status', User::STATUS_PENDING)
                ->orderBy('created_at')->orderBy('user_id')
                ->paginate(15),
        ]);
    }

    /** OWN-03 / AUTH-04 Registration review */
    public function show(User $user): View|RedirectResponse
    {
        if ($user->status !== User::STATUS_PENDING) {
            return redirect()->route('owner.users.show', $user)
                ->with('warning', 'This registration has already been decided. Its current status is shown below.');
        }

        return view('owner.verifications.show', ['user' => $user]);
    }

    public function decide(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
        ], ['decision.required' => 'Choose Approve or Reject before confirming.']);

        try {
            $updated = $accounts->decideRegistration($request->user(), $user->getKey(), $data['decision']);
        } catch (StaleAccountException $e) {
            return redirect()->route('owner.users.show', $e->user)
                ->with('warning', 'This account was already updated by another action. Review its latest status before making another change.');
        }

        if ($updated->status === User::STATUS_ACTIVE) {
            $message = "{$updated->fullName()} has been approved and can now sign in.";
            if ($updated->portal_id) {
                $message .= " Portal ID {$updated->portal_id} has been assigned. Share it with the administrator, who uses it to sign in.";
            }
        } else {
            $message = "The registration for {$updated->fullName()} has been rejected.";
        }

        return redirect()->route('owner.verifications.index')->with('success', $message);
    }
}
