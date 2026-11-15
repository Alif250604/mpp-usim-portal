<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample accounts for local demos and screenshots only. Never run in production.
 * All names are fictional. Every demo account uses DemoSeeder::PASSWORD.
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo12345';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoSeeder must not run in production.');

            return;
        }

        $make = function (array $attrs, string $role, string $status, ?string $portalId = null) {
            $user = new User($attrs + ['password_hash' => self::PASSWORD]);
            $user->role = $role;
            $user->status = $status;
            $user->portal_id = $portalId;
            $user->save();
        };

        // Awaiting verification
        $make(['first_name' => 'Hakim', 'last_name' => 'Ismail', 'matric_no' => null, 'email' => 'hakim.demo@raudah.usim.edu.my'], 'admin', 'pending');
        $make(['first_name' => 'Nurul', 'last_name' => 'Huda', 'matric_no' => '1231002', 'email' => 'nurul.demo@raudah.usim.edu.my'], 'student', 'pending');

        // Existing accounts
        $make(['first_name' => 'Farid', 'last_name' => 'Zakaria', 'matric_no' => '1220456', 'email' => 'farid.demo@raudah.usim.edu.my'], 'student', 'active');
        $make(['first_name' => 'Liyana', 'last_name' => 'Omar', 'matric_no' => '1210789', 'email' => 'liyana.demo@raudah.usim.edu.my'], 'student', 'suspended');
    }
}
