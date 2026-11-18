<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountClosureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Account settings for every signed-in role. Only students can delete their own account
 * (decided by the researcher, 19 Nov 2026); administrators and the Owner are managed by the
 * System Owner.
 */
class AccountSettingsController extends Controller
{
    public function show(Request $request, AccountClosureService $closure): View
    {
        $user = $request->user();

        return view('account.settings', [
            'user' => $user,
            'openItems' => $user->role === User::ROLE_STUDENT ? $closure->openItems($user) : null,
        ]);
    }

    public function destroy(Request $request, AccountClosureService $closure): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->role === User::ROLE_STUDENT, 403);

        $request->validate([
            'password' => ['required', 'string'],
            'confirm_delete' => ['accepted'],
        ], [
            'password.required' => 'Enter your password to confirm.',
            'confirm_delete.accepted' => 'Tick the box to confirm that you understand this cannot be undone.',
        ]);

        // Re-check the password, so someone using an unattended signed-in device cannot do this.
        if (! Hash::check((string) $request->input('password'), $user->password_hash)) {
            throw ValidationException::withMessages(['password' => 'That password is not correct.']);
        }

        $closure->close($user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status',
            'Your account was deleted. Your name, matric number and e-mail were removed, and you can register again at any time. Records the MPP must keep stay without your details.');
    }
}
