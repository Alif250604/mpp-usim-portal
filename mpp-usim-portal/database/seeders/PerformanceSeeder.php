<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/**
 * Synthetic data for the JMeter performance tests (thesis 3.5.3) and the scripted security
 * checks (thesis 3.5.2, tests/Security/security-checks.ps1). See tests/Performance/README.md.
 *
 * Safety rules, matching the project's database guide:
 * - runs ONLY on a database whose name ends in "_perf" (never the dev, test or a real database);
 * - never in production;
 * - no committed password: PERF_SEED_PASSWORD must be set in the environment for the run.
 *
 *   PERF_SEED_PASSWORD=... php artisan db:seed --class=PerformanceSeeder
 *
 * Writes tests/Performance/data/users.csv (matric numbers only, no password) for JMeter.
 */
class PerformanceSeeder extends Seeder
{
    public const STUDENTS = 100;

    public const ANNOUNCEMENTS = 30;

    public function run(): void
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (! str_ends_with($database, '_perf') || app()->environment('production')) {
            $this->command?->error("PerformanceSeeder only runs on a database named *_perf (current: {$database}). Nothing was seeded.");

            return;
        }

        $password = (string) env('PERF_SEED_PASSWORD', '');
        if (strlen($password) < 12) {
            $this->command?->error('Set PERF_SEED_PASSWORD (12+ characters) for this run. Nothing was seeded.');

            return;
        }
        $hash = Hash::make($password);

        $admin = $this->user(['email' => 'perf.admin@usim.edu.my', 'first_name' => 'Perf', 'last_name' => 'Admin'], User::ROLE_ADMIN, $hash);
        // Two more administrators, so each proposal notifies several people, as in real use.
        $this->user(['email' => 'perf.admin2@usim.edu.my', 'first_name' => 'Perf', 'last_name' => 'Admin Two'], User::ROLE_ADMIN, $hash);
        $this->user(['email' => 'perf.admin3@usim.edu.my', 'first_name' => 'Perf', 'last_name' => 'Admin Three'], User::ROLE_ADMIN, $hash);
        // A System Owner for the security checks (account suspension, owner privacy).
        $this->user(['email' => 'perf.owner@usim.edu.my', 'first_name' => 'Perf', 'last_name' => 'Owner'], User::ROLE_OWNER, $hash);

        $rows = ['matric'];
        for ($i = 1; $i <= self::STUDENTS; $i++) {
            $matric = (string) (8000000 + $i);
            $this->user([
                'matric_no' => $matric,
                'email' => sprintf('perf.s%03d@raudah.usim.edu.my', $i),
                'first_name' => 'Perf',
                'last_name' => sprintf('Student %03d', $i),
                // Students need a faculty and phone number since 19 Nov 2026, or they are sent to complete their profile.
                'faculty' => 'FST',
                'phone_no' => sprintf('0112%06d', $i),
            ], User::ROLE_STUDENT, $hash);
            $rows[] = $matric;
        }

        $existing = Announcement::count();
        for ($i = $existing; $i < self::ANNOUNCEMENTS; $i++) {
            Announcement::factory()->published(now()->subHours(self::ANNOUNCEMENTS - $i))
                ->for($admin, 'author')
                ->create(['title' => sprintf('Performance test notice %02d', $i + 1)]);
        }

        $csv = base_path('tests/Performance/data/users.csv');
        File::ensureDirectoryExists(dirname($csv));
        File::put($csv, implode("\n", $rows)."\n");

        $this->command?->info(sprintf(
            'Seeded %s: %d students, 3 administrators, 1 owner, %d published announcements. Wrote %s.',
            $database, self::STUDENTS, Announcement::count(), 'tests/Performance/data/users.csv'
        ));
    }

    private function user(array $attributes, string $role, string $hash): User
    {
        $user = User::where('email', $attributes['email'])->first() ?? new User;
        // A re-seed also clears the wrong-password count, so the brute-force check (S8) can run again.
        $user->forceFill($attributes + ['password_hash' => $hash, 'role' => $role, 'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(), 'failed_login_attempts' => 0]);
        $user->save();

        return $user;
    }
}
