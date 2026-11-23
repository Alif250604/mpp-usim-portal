<?php

namespace App\Http\Controllers;

use App\Exceptions\Domain\InvalidUploadException;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Jobs\SendAccountEmail;
use App\Models\User;
use App\Services\AccountClosureService;
use App\Services\AuditLogger;
use App\Services\Files\AttachmentService;
use App\Services\Files\StagedFile;
use App\Support\Faculty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Account settings for every signed-in role (decided by the researcher, 19 Nov 2026):
 * - students edit their biodata (name, faculty, e-mail, phone number, profile picture);
 *   the matric number is locked;
 * - every role can change its password, or sign out and reset it by e-mail;
 * - only students can delete their own account.
 */
class AccountSettingsController extends Controller
{
    /** Image types the profile picture may have (checked from content on upload). */
    private const PHOTO_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(private readonly AttachmentService $files)
    {
    }

    public function show(Request $request, AccountClosureService $closure): View
    {
        $user = $request->user();

        return view('account.settings', [
            'user' => $user,
            'openItems' => $user->role === User::ROLE_STUDENT ? $closure->openItems($user) : null,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->role === User::ROLE_STUDENT, 403);

        $request->merge([
            'first_name' => trim((string) $request->input('first_name')),
            'last_name' => trim((string) $request->input('last_name')) ?: null,
            'email' => User::normaliseEmail((string) $request->input('email')),
            'phone_no' => User::normalisePhone($request->input('phone_no')),
        ]);
        $emailChanging = $request->input('email') !== $user->email;

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:150'],
            'last_name' => ['nullable', 'string', 'max:150'],
            'faculty' => ['required', Rule::in(Faculty::codes())],
            'phone_no' => ['required', 'string', User::PHONE_RULE],
            'email' => ['required', 'string', 'email', 'max:254', User::EMAIL_RULE,
                Rule::unique('users', 'email')->ignore($user->getKey(), 'user_id')],
            'current_password' => [Rule::requiredIf($emailChanging), 'nullable', 'string'],
            'photo' => ['nullable', 'file'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'faculty.required' => 'Choose your faculty.',
            'faculty.in' => 'Choose a faculty from the list.',
            'phone_no.required' => 'Enter your phone number.',
            'phone_no.regex' => User::PHONE_RULE_MESSAGE,
            'email.regex' => User::EMAIL_RULE_MESSAGE,
            'email.unique' => 'This email address is already registered.',
            'current_password.required' => 'Enter your current password to change your e-mail address.',
        ], ['phone_no' => 'phone number']);

        // Changing the sign-in e-mail needs the password, so an unattended device cannot take the account.
        if ($emailChanging && ! Hash::check((string) $data['current_password'], $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => 'That password is not correct.']);
        }

        $photo = $this->stagePhoto($request);

        try {
            $changed = DB::transaction(function () use ($user, $data, $emailChanging, $photo, $request) {
                /** @var User $fresh */
                $fresh = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $oldEmail = $fresh->email;
                $oldPhoto = $fresh->profile_photo_path;

                $fresh->fill(collect($data)->only(['first_name', 'last_name', 'faculty', 'phone_no'])->all());
                if ($emailChanging) {
                    $fresh->email = $data['email'];
                    $fresh->email_verified_at = null;
                }
                if ($photo) {
                    $fresh->profile_photo_path = $photo->storagePath;
                } elseif ($request->boolean('remove_photo')) {
                    $fresh->profile_photo_path = null;
                }

                $changed = array_values(array_diff(array_keys($fresh->getDirty()), ['email_verified_at']));
                if ($changed === []) {
                    return [];
                }
                $fresh->save();

                // Field names only: the audit log never copies personal details.
                AuditLogger::log($fresh, 'profile_updated', $fresh, [
                    'fields' => array_map(fn ($f) => $f === 'profile_photo_path' ? 'profile_photo' : $f, $changed),
                ]);

                if ($emailChanging) {
                    // A reset link for the old address must not work any more.
                    DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
                    EmailVerificationController::queue($fresh, 'email_changed');
                }
                if ($oldPhoto !== null && $oldPhoto !== $fresh->profile_photo_path) {
                    DB::afterCommit(fn () => $this->files->disk()->delete($oldPhoto));
                }

                return $changed;
            });
        } catch (Throwable $e) {
            if ($photo) {
                $this->files->discard($photo);
            }
            throw $e;
        }

        if ($changed === []) {
            if ($photo) {
                $this->files->discard($photo);
            }

            return redirect()->route('account.settings')->with('status', 'Nothing changed.');
        }

        if ($emailChanging) {
            return redirect()->route('verification.notice')->with('success',
                'Your profile was updated. We sent a confirmation link to your new e-mail address: open it to keep using the portal. Sign in with your matric number as before.');
        }

        return redirect()->route('account.settings')->with('success', 'Your profile was updated.');
    }

    /** Light, dark or same as the device (every role, 20 Nov 2026). A display preference, so it is not audited. */
    public function updateAppearance(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $data = $request->validate(['theme' => ['required', Rule::in(array_keys(User::THEMES))]]);

        $user = $request->user();
        $user->forceFill(['theme_preference' => $data['theme']])->save();

        // The header's sun/moon toggle saves the same setting in the background (UI pass, 24 Nov 2026).
        if ($request->expectsJson()) {
            return response()->json(['theme' => $data['theme']]);
        }

        return redirect()->route('account.settings')->with('success', 'Appearance saved: '.User::THEMES[$data['theme']].'.');
    }

    /** Change the password while signed in: the current one is needed. Other devices are signed out. */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('passwordForm', [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.required' => 'Enter your current password.',
            'password.different' => 'The new password must be different from the current one.',
        ], ['password' => 'new password']);

        if (! Hash::check($data['current_password'], $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => 'That password is not correct.'])
                ->errorBag('passwordForm');
        }

        DB::transaction(function () use ($user, $data, $request) {
            $user->password_hash = $data['password'];
            // A new password also unlocks an account locked after 3 wrong passwords, like the e-mailed reset (22 Nov 2026).
            $user->forceFill(['remember_token' => Str::random(60), 'failed_login_attempts' => 0])->save();

            DB::table('sessions')->where('user_id', $user->getKey())
                ->where('id', '!=', $request->session()->getId())->delete();

            AuditLogger::log($user, 'password_changed', $user, ['role' => $user->role, 'via' => 'settings']);
        });

        try {
            SendAccountEmail::dispatch($user->getKey(), SendAccountEmail::PASSWORD_CHANGED);
        } catch (Throwable $e) {
            Log::error('Password-changed e-mail could not be sent or queued.', ['user_id' => $user->getKey(), 'error' => $e->getMessage()]);
        }

        $request->session()->regenerate();

        return redirect()->route('account.settings')
            ->with('success', 'Your password was changed. Other devices were signed out.');
    }

    /** "Forgot your password?" while signed in: e-mail a reset link, then sign out to use it. */
    public function forgotPassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $result = PasswordBroker::broker()->sendResetLink(['email' => $user->email]);

        if ($result === PasswordBroker::RESET_THROTTLED) {
            return redirect()->route('account.settings')
                ->with('warning', 'A reset link was sent a moment ago. Check your e-mail, or try again in a minute.');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status',
            'We sent a password reset link to your USIM e-mail. It works for 60 minutes. You were signed out so you can use it.');
    }

    /** The profile picture: visible to its owner, MPP administrators and the System Owner only. */
    public function photo(Request $request, User $user): StreamedResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->is($user) || in_array($viewer->role, [User::ROLE_ADMIN, User::ROLE_OWNER], true), 403);

        $path = $user->profile_photo_path;
        $type = self::PHOTO_TYPES[pathinfo((string) $path, PATHINFO_EXTENSION)] ?? null;
        abort_if($path === null || $type === null || ! $this->files->disk()->exists($path), 404);

        return $this->files->disk()->response($path, 'profile.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=300',
        ], 'inline');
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
            'Your account was deleted. Your name, matric number, e-mail, phone number and picture were removed, and you can register again at any time. Records the MPP must keep stay without your details.');
    }

    /** Validate and store a new picture before any row lock (same rules as the portal's other uploads). */
    private function stagePhoto(Request $request): ?StagedFile
    {
        if (! $request->hasFile('photo')) {
            return null;
        }

        try {
            return $this->files->stage($request->file('photo'), 'avatar');
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }
    }
}
