<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Synthetic accounts for local demos and screenshots only. All names are
 * fictional and no password is committed: set DEMO_SEED_PASSWORD in your
 * local .env (never commit it) before running
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoSeeder must not run in production.');

            return;
        }

        $password = (string) env('DEMO_SEED_PASSWORD', '');

        if (strlen($password) < 8) {
            $this->command?->error('Set DEMO_SEED_PASSWORD (8+ characters) in your local .env first. Nothing was seeded.');

            return;
        }

        $make = function (array $attrs, string $role, string $status) use ($password) {
            $user = new User($attrs + ['password_hash' => $password]);
            $user->role = $role;
            $user->status = $status;
            $user->markEmailVerified(); // fictional seeded accounts: no verification e-mail
            $user->save();
        };

        // Awaiting verification
        $make(['first_name' => 'Hakim', 'last_name' => 'Ismail', 'matric_no' => null, 'email' => 'hakim.demo@usim.edu.my'], 'admin', 'pending');
        $make(['first_name' => 'Nurul', 'last_name' => 'Huda', 'matric_no' => '1231002', 'email' => 'nurul.demo@raudah.usim.edu.my'], 'student', 'pending');

        // Existing accounts
        $make(['first_name' => 'Farid', 'last_name' => 'Zakaria', 'matric_no' => '1220456', 'email' => 'farid.demo@raudah.usim.edu.my'], 'student', 'active');
        $make(['first_name' => 'Liyana', 'last_name' => 'Omar', 'matric_no' => '1210789', 'email' => 'liyana.demo@raudah.usim.edu.my'], 'student', 'suspended');
    }
}
