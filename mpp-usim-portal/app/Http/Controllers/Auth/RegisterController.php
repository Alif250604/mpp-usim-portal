<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /** AUTH-02 Create account */
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'first_name' => trim((string) $request->input('first_name')),
            'last_name' => trim((string) $request->input('last_name')),
            'matric_no' => strtoupper(trim((string) $request->input('matric_no'))) ?: null,
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            // Only Student and MPP Administrator can be requested; Owner is never self-registered.
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_ADMIN])],
            'matric_no' => [
                Rule::requiredIf($request->input('role') === User::ROLE_STUDENT),
                'nullable', User::MATRIC_RULE,
                Rule::unique('users', 'matric_no'),
            ],
            'email' => ['required', 'string', 'email', 'max:255', User::EMAIL_RULE, Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'matric_no.required' => 'Students must enter their matric number.',
            'matric_no.digits' => User::MATRIC_RULE_MESSAGE,
            'email.regex' => User::EMAIL_RULE_MESSAGE,
            'matric_no.unique' => 'This matric number is already registered.',
            'email.unique' => 'This email address is already registered.',
            'role.in' => 'Choose Student or MPP Administrator.',
        ], [
            'matric_no' => 'matric number',
            'role' => 'account type',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = new User([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'matric_no' => $data['matric_no'] ?? null,
                'email' => $data['email'],
                'password_hash' => $data['password'],
            ]);
            $user->role = $data['role'];
            $user->status = User::STATUS_PENDING;
            $user->save();

            AuditLogger::log($user, 'account_registered', $user, [
                'requested_role' => $user->role,
            ]);

            return $user;
        });

        return redirect()->route('register.submitted')
            ->with('registered_role', $user->role);
    }

    /** AUTH-03 Awaiting verification */
    public function submitted(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('registered_role')) {
            return redirect()->route('login');
        }

        return view('auth.submitted', [
            'role' => $request->session()->get('registered_role'),
        ]);
    }
}
