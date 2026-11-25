<?php

namespace App\Http\Controllers\Owner;

use App\Support\ListSearch;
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
    public function index(Request $request): View
    {
        $search = ListSearch::term($request);
        $query = User::where('status', User::STATUS_PENDING)->orderBy('created_at')->orderBy('user_id');
        ListSearch::apply($query, $search, [
            '@name', 'email', 'matric_no',
            ListSearch::labelled('role', array_combine(User::ROLES, array_map([User::class, 'roleLabel'], User::ROLES))),
        ]);

        return view('owner.verifications.index', [
            'pending' => ListSearch::paginate($query, 15),
            'search' => $search,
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
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        if ($updated->status === User::STATUS_ACTIVE) {
            $message = "{$updated->fullName()} has been approved and can now sign in.";
        } else {
            $message = "The registration for {$updated->fullName()} has been rejected.";
        }

        return redirect()->route('owner.verifications.index')->with('success', $message);
    }
}
