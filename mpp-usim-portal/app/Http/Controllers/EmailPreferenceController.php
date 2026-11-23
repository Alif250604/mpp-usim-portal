<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Students turn the MPP announcement and volunteer e-mails on or off (decision 30): in Settings,
 * or from the signed link in each e-mail without signing in. The link opens a page with a button,
 * so a mail scanner that follows links cannot turn the e-mails off by itself.
 */
class EmailPreferenceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['broadcast_emails' => ['required', 'boolean']])['broadcast_emails'];
        $this->set($request->user(), $on, 'settings');

        return redirect()->route('account.settings')->with('success', $on
            ? 'MPP e-mails turned on: you will get the announcements and volunteer programs the MPP sends.'
            : 'MPP e-mails turned off. You still get e-mails about your own proposals, letterheads and E-Aduan reports.');
    }

    /** Signed link from an e-mail (no sign-in needed). */
    public function confirm(User $user): View
    {
        return view('email-unsubscribe', ['user' => $user, 'done' => false]);
    }

    public function unsubscribe(User $user): View
    {
        $this->set($user, false, 'email_link');

        return view('email-unsubscribe', ['user' => $user, 'done' => true]);
    }

    private function set(User $user, bool $on, string $via): void
    {
        DB::transaction(function () use ($user, $on, $via) {
            // Read the stored value (the signed-in user object may not hold this column yet).
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if ((bool) $fresh->broadcast_emails === $on) {
                return;
            }
            $fresh->forceFill(['broadcast_emails' => $on])->save();
            $user->setAttribute('broadcast_emails', $on);
            AuditLogger::log($user, 'broadcast_emails_changed', $user, ['to_status' => $on ? 'on' : 'off', 'via' => $via]);
        });
    }
}
