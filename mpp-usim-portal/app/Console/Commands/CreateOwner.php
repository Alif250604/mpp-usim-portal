<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * One-time setup: creates the first System Owner account. There is no public
 * owner registration, and the command refuses to run once an owner exists.
 */
class CreateOwner extends Command
{
    protected $signature = 'portal:create-owner
        {--first-name= : Owner first name}
        {--last-name= : Owner last name}
        {--email= : Owner email address}
        {--password-stdin : Read the password from standard input instead of prompting}';

    protected $description = 'One-time setup: create the first System Owner account';

    public function handle(): int
    {
        if (User::where('role', User::ROLE_OWNER)->exists()) {
            $this->error('A System Owner account already exists. This setup command can only be used once.');

            return self::FAILURE;
        }

        $firstName = $this->option('first-name') ?: $this->ask('First name');
        $lastName = $this->option('last-name') ?: $this->ask('Last name (optional)', '');
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));

        if ($this->option('password-stdin')) {
            // Strip a UTF-8 byte-order mark (added by some Windows shells) and the line ending.
            $line = (string) fgets(STDIN);
            $password = rtrim(preg_replace('/^\xEF\xBB\xBF/', '', $line), "\r\n");
            $confirmation = $password;
        } else {
            $password = (string) $this->secret('Password (at least 8 characters, letters and numbers)');
            $confirmation = (string) $this->secret('Confirm password');
        }

        $validator = Validator::make([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'first_name' => ['required', 'string', 'max:150'],
            'last_name' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', User::EMAIL_RULE, 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'email.regex' => User::EMAIL_RULE_MESSAGE,
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $owner = DB::transaction(function () use ($firstName, $lastName, $email, $password) {
            // Re-check under lock so two simultaneous setup runs cannot both succeed.
            if (User::where('role', User::ROLE_OWNER)->lockForUpdate()->exists()) {
                return null;
            }

            $owner = new User([
                'first_name' => $firstName,
                'last_name' => trim((string) $lastName) ?: null,
                'email' => $email,
                'password_hash' => $password,
            ]);
            // The bootstrap owner is not verified by anyone: verified_by/verified_at stay NULL.
            $owner->role = User::ROLE_OWNER;
            $owner->status = User::STATUS_ACTIVE;
            // Created by whoever runs the server command, so the address counts as confirmed.
            $owner->markEmailVerified();
            $owner->save();

            AuditLogger::log(null, 'owner_created', $owner, [
                'role' => User::ROLE_OWNER,
                'to_status' => User::STATUS_ACTIVE,
                'via' => 'portal:create-owner',
            ]);

            return $owner;
        });

        if ($owner === null) {
            $this->error('A System Owner account already exists. This setup command can only be used once.');

            return self::FAILURE;
        }

        $this->info("System Owner account created for {$owner->fullName()}.");
        $this->line("Sign in with the email address: <comment>{$owner->email}</comment>");

        return self::SUCCESS;
    }
}
