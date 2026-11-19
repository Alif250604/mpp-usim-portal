<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Exceptions\Domain\InvalidUploadException;
use App\Services\AuditLogger;
use App\Services\Files\AttachmentService;
use Illuminate\Validation\ValidationException;
use App\Support\Faculty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

    public function store(Request $request, AttachmentService $files): RedirectResponse
    {
        $request->merge([
            'first_name' => trim((string) $request->input('first_name')),
            'last_name' => trim((string) $request->input('last_name')) ?: null,
            'matric_no' => trim((string) $request->input('matric_no')) ?: null,
            'email' => User::normaliseEmail((string) $request->input('email')),
            'faculty' => $request->input('faculty') ?: null,
            'phone_no' => User::normalisePhone($request->input('phone_no')),
        ]);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:150'],
            // Optional: a Western-style surname is not required (database blueprint).
            'last_name' => ['nullable', 'string', 'max:150'],
            // Only Student and MPP Administrator can be requested; Owner is never self-registered.
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_ADMIN])],
            'matric_no' => [
                Rule::requiredIf($request->input('role') === User::ROLE_STUDENT),
                'nullable', User::MATRIC_RULE,
                Rule::unique('users', 'matric_no'),
            ],
            // Required for students; optional for an MPP Administrator request (19 Nov 2026).
            'faculty' => [
                Rule::requiredIf($request->input('role') === User::ROLE_STUDENT),
                'nullable', Rule::in(Faculty::codes()),
            ],
            'email' => ['required', 'string', 'email', 'max:254', User::EMAIL_RULE, Rule::unique('users', 'email')],
            // Full student biodata (19 Nov 2026): phone required for students, picture optional.
            'phone_no' => [
                Rule::requiredIf($request->input('role') === User::ROLE_STUDENT),
                'nullable', 'string', User::PHONE_RULE,
            ],
            'photo' => ['nullable', 'file'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'matric_no.required' => 'Students must enter their matric number.',
            'matric_no.digits' => User::MATRIC_RULE_MESSAGE,
            'email.regex' => User::EMAIL_RULE_MESSAGE,
            'matric_no.unique' => 'This matric number is already registered.',
            'email.unique' => 'This email address is already registered.',
            'role.in' => 'Choose Student or MPP Administrator.',
            'faculty.required' => 'Students must choose their faculty.',
            'faculty.in' => 'Choose a faculty from the list.',
            'phone_no.required' => 'Students must enter their phone number.',
            'phone_no.regex' => User::PHONE_RULE_MESSAGE,
        ], [
            'matric_no' => 'matric number',
            'role' => 'account type',
            'phone_no' => 'phone number',
        ]);

        // The picture is checked and stored before the transaction; removed again if it fails.
        $photo = null;
        if ($request->hasFile('photo')) {
            try {
                $photo = $files->stage($request->file('photo'), 'avatar');
            } catch (InvalidUploadException $e) {
                throw ValidationException::withMessages(['photo' => $e->getMessage()]);
            }
        }

        try {
            $user = DB::transaction(function () use ($data, $photo) {
                // Students are active at once (decided by the researcher, 18 Nov 2026). A requested
                // MPP Administrator role still grants nothing until the System Owner approves the
                // appointment (decision 16 Nov 2026), so public input never creates an active admin.
                $user = new User([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?? null,
                    'matric_no' => $data['matric_no'] ?? null,
                    'faculty' => $data['faculty'] ?? null,
                    'phone_no' => $data['phone_no'] ?? null,
                    'email' => $data['email'],
                    'password_hash' => $data['password'],
                ]);
                $user->role = $data['role'];
                $user->profile_photo_path = $photo?->storagePath;
                $user->status = $user->role === User::ROLE_STUDENT ? User::STATUS_ACTIVE : User::STATUS_PENDING;
                $user->save();

                AuditLogger::log($user, 'account_registered', $user, [
                    'requested_role' => $user->role,
                    'to_status' => $user->status,
                ]);

                // Required e-mail confirmation (decided by the researcher, 18 Nov 2026).
                EmailVerificationController::queue($user, 'registration');

                return $user;
            });
        } catch (\Throwable $e) {
            if ($photo) {
                $files->discard($photo);
            }
            throw $e;
        }

        if ($user->status === User::STATUS_ACTIVE) {
            // Sign the new student straight in, as a normal sign-in would.
            Auth::login($user);
            $request->session()->regenerate();
            AuditLogger::log($user, 'login', $user, ['via' => 'registration']);

            // The portal opens once the e-mail address is confirmed (EnsureEmailIsVerified).
            return redirect()->route('verification.notice')
                ->with('success', 'Welcome to the MPP USIM Portal. Your student account is ready: confirm your e-mail address to start using it. Next time, sign in with your matric number and password.');
        }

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
