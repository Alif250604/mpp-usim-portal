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
        $lastName = $this->option('last-name') ?: $this->ask('Last name');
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
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', User::EMAIL_RULE, 'unique:users,email'],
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
            $owner = new User([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password_hash' => $password,
            ]);
            $owner->role = User::ROLE_OWNER;
            $owner->status = User::STATUS_ACTIVE;
            $owner->portal_id = User::nextPortalId(User::ROLE_OWNER);
            $owner->save();

            AuditLogger::log($owner, 'owner_created', $owner, [
                'portal_id' => $owner->portal_id,
                'via' => 'portal:create-owner',
            ]);

            return $owner;
        });

        $this->info("System Owner account created for {$owner->fullName()}.");
        $this->line("Sign in with portal ID: <comment>{$owner->portal_id}</comment>");

        return self::SUCCESS;
    }
}
