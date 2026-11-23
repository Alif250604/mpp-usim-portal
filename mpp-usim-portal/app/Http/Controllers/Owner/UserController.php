<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Services\StaleAccountException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    /** OWN-04 Manage users */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(User::ROLES)],
            'status' => ['nullable', Rule::in(User::STATUSES)],
        ]);

        $users = User::query()
            ->when($filters['q'] ?? null, function ($query, $q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $query->where(function ($w) use ($like) {
                    $w->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('matric_no', 'like', $like);
                });
            })
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('first_name')->orderBy('last_name')
            ->paginate(15)
            ->withQueryString();

        \App\Support\QueueReturn::remember($request, 'owner.users.index');

        return view('owner.users.index', compact('users', 'filters'));
    }

    /** OWN-05 Account status */
    public function show(User $user): View
    {
        return view('owner.users.show', [
            'user' => $user,
            'targets' => AccountService::allowedTargets($user),
            'roleTargets' => AccountService::allowedRoleTargets($user),
            'history' => AuditLog::with('user')
                ->where('target_entity', 'user')->where('target_id', $user->getKey())
                ->whereIn('action_performed', ['account_registered', 'account_approved', 'account_rejected', 'account_identifiers_released', 'account_status_changed', 'account_role_changed', 'owner_created', 'account_locked', 'account_unlocked'])
                ->orderByDesc('timestamp')->orderByDesc('log_id')
                ->limit(10)->get(),
        ]);
    }

    public function updateStatus(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'expected_status' => ['required', Rule::in(User::STATUSES)],
            'status' => ['required', Rule::in(User::STATUSES)],
        ], [
            'status.required' => 'Choose the new account status.',
        ]);

        try {
            $updated = $accounts->changeStatus($request->user(), $user->getKey(), $data['expected_status'], $data['status']);
        } catch (StaleAccountException) {
            return redirect()->route('owner.users.show', $user)
                ->with('warning', 'This account was changed by another action after you opened it. Its latest status is shown below.');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        $message = "Account status for {$updated->fullName()} is now ".User::statusLabel($updated->status).'.';

        return redirect()->route('owner.users.show', $updated)->with('success', $message);
    }

    /** Release a rejected account's matric number and email (impersonated registration). */
    public function releaseIdentifiers(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $request->validate(
            ['confirm_identity_checked' => ['accepted']],
            ['confirm_identity_checked.accepted' => 'Confirm that you have checked the genuine student\'s identity before releasing.'],
        );

        try {
            $accounts->releaseIdentifiers($request->user(), $user->getKey());
        } catch (StaleAccountException) {
            return redirect()->route('owner.users.show', $user)
                ->with('warning', 'Only a rejected account can have its matric number and email released, and only once. Its latest details are shown below.');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['confirm_identity_checked' => $e->getMessage()]);
        }

        return redirect()->route('owner.users.show', $user)->with('success',
            'The matric number and email are released. The genuine student can now register with them; the new registration will wait for your approval as usual.');
    }

    /**
     * Unlock an account locked after 3 wrong passwords (decided by the researcher, 22 Nov 2026), so a student
     * locked by someone else's guesses does not depend on the reset e-mail. The password is not changed.
     */
    public function unlock(Request $request, User $user): RedirectResponse
    {
        $unlocked = DB::transaction(function () use ($request, $user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (! $locked->isLockedOut()) {
                return false;
            }
            $locked->forceFill(['failed_login_attempts' => 0])->save();
            AuditLogger::log($request->user(), 'account_unlocked', $locked, ['role' => $locked->role]);

            return true;
        });

        return redirect()->route('owner.users.show', $user)->with(...($unlocked
            ? ['success', "{$user->fullName()} can sign in again with their current password."]
            : ['status', 'This account is not locked.']));
    }

    public function updateRole(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'expected_role' => ['required', Rule::in(User::ROLES)],
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_ADMIN])],
        ], [
            'role.required' => 'Choose the new role.',
            'role.in' => 'Only Student and MPP Administrator can be assigned here.',
        ]);

        try {
            $updated = $accounts->changeRole($request->user(), $user->getKey(), $data['expected_role'], $data['role']);
        } catch (StaleAccountException) {
            return redirect()->route('owner.users.show', $user)
                ->with('warning', 'This account was changed by another action after you opened it. Its latest details are shown below.');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['role' => $e->getMessage()]);
        }

        $message = "{$updated->fullName()} is now ".User::roleLabel($updated->role).'.';
        if ($updated->loginIdentifier()) {
            $message .= " They now sign in with {$updated->loginIdentifier()}.";
        }

        return redirect()->route('owner.users.show', $updated)->with('success', $message);
    }
}
