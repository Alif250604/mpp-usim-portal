<?php

namespace Database\Seeders;

use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\EAduanService;
use App\Services\LetterheadService;
use App\Models\ProposalPhase;
use App\Services\ProposalService;
use App\Services\VolunteerService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/**
 * Synthetic staging data for user acceptance testing (thesis 3.5.4; docs/uat/UAT_Pack.docx, part A3).
 * Every record is made through the portal's own services, so audit entries and notifications are real.
 *
 * Safety rules (same as PerformanceSeeder):
 * - runs ONLY on a database whose name ends in "_uat", never in production, and only once;
 * - fictional people only; no committed password: UAT_SEED_PASSWORD must be set for the run;
 * - the participant count is NOT decided yet (supervisor). UAT_STUDENTS / UAT_EXECUTIVES set it;
 *   the defaults (20 / 10) are only the top of the thesis plan's ranges, not an approved sample.
 *
 *   UAT_SEED_PASSWORD=... UAT_STUDENTS=15 UAT_EXECUTIVES=5 php artisan db:seed --class=UatSeeder
 *
 * Writes storage/app/uat/uat-accounts.csv (participant code -> sign-in, no passwords) and the T1
 * registration cards. Keep that list with the facilitator, apart from the consent forms.
 */
class UatSeeder extends Seeder
{
    private const FIXTURE = 'tests/Performance/fixtures/sample-proposal.pdf';

    public function run(): void
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (! str_ends_with($database, '_uat') || app()->environment('production')) {
            $this->command?->error("UatSeeder only runs on a database named *_uat, outside production (current: {$database}). Nothing was seeded.");

            return;
        }

        $password = (string) env('UAT_SEED_PASSWORD', '');
        if (strlen($password) < 12) {
            $this->command?->error('Set UAT_SEED_PASSWORD (12+ characters) for this run. Nothing was seeded.');

            return;
        }

        if (User::where('email', 'like', 'uat.%')->exists()) {
            $this->command?->error('UAT data already exists. Recreate the disposable *_uat database to seed again. Nothing was seeded.');

            return;
        }

        // Set-up actions create real in-app notifications but must not e-mail anyone: the synthetic
        // addresses use the real USIM domain (first run queued 303 e-mails, 17 Nov 2026).
        config(['portal.email_notifications' => false]);

        $students = max(1, (int) env('UAT_STUDENTS', 20));
        $executives = max(1, (int) env('UAT_EXECUTIVES', 10));
        $hash = Hash::make($password);

        // Set-up accounts (not given to participants): they create the records the tasks need.
        $setupAdmin = $this->user('uat.setup@usim.edu.my', 'UAT', 'Set-up Admin', null, User::ROLE_ADMIN, $hash);
        $helper = $this->user('uat.helper@raudah.usim.edu.my', 'UAT', 'Helper Student', '9199999', User::ROLE_STUDENT, $hash);
        $owner = User::where('role', User::ROLE_OWNER)->first()
            ?? $this->user('uat.owner@usim.edu.my', 'UAT', 'System Owner', null, User::ROLE_OWNER, $hash);

        $rows = [['code', 'role', 'sign_in', 'notes']];
        $rows[] = ['OWNER', 'owner', $owner->email, 'T14: System Owner participants sign in here'];

        // T2: several announcements, so the participant has to pick the newest.
        $announcements = app(AnnouncementService::class);
        foreach (['Jadual Peperiksaan Akhir Semester', 'Pendaftaran Kelab dan Persatuan', 'Majlis Ramah Mesra Pelajar Baharu'] as $title) {
            $announcements->create($setupAdmin, ['title' => $title.' (UAT)', 'content' => 'Fictional notice for user acceptance testing.'], true);
        }

        // T5: an open program with free places. T12 (view): a program that already has registrations.
        $volunteer = app(VolunteerService::class);
        $openProgram = $volunteer->createProgram($setupAdmin, [
            'title' => 'Program Derma Darah (UAT)', 'description' => 'Fictional blood donation drive for user acceptance testing.',
            'venue' => 'Dewan Besar', 'event_date' => now()->addDays(30)->toDateString(),
            'deadline' => now()->addDays(25)->toDateString(), 'slots' => 500,
        ]);

        $proposals = app(ProposalService::class);
        // Sample proposals are placed in the first phase directly; the MPP's open/closed settings are not touched.
        $samplePhase = ProposalPhase::query()->orderBy('phase_id')->firstOrFail();
        $studentAccounts = [];
        for ($i = 1; $i <= $students; $i++) {
            $code = sprintf('S%02d', $i);
            $student = $this->user(sprintf('uat.s%02d@raudah.usim.edu.my', $i), 'UAT', "Student {$code}", (string) (9100000 + $i), User::ROLE_STUDENT, $hash);
            $studentAccounts[] = $student;

            // T7: a decided proposal, so a notification is waiting.
            $proposal = $proposals->submit($student, $this->proposalData("Program Khidmat Masyarakat [{$code}]"), $this->pdf(), $samplePhase);
            $proposals->decide($setupAdmin, $proposal->proposal_id, ProposalStatus::Pending, 1, ReviewDecision::RevisionRequested, 'Please add the event budget breakdown.');

            $rows[] = [$code, 'student', $student->matric_no, 'T2-T7 ready-to-use account'];
            $rows[] = ["{$code}-T1", 'registration card', sprintf('uat.reg.s%02d@raudah.usim.edu.my', $i),
                'T1: register with matric '.(9300000 + $i).' and this email (not pre-created)'];
        }

        $busyProgram = $volunteer->createProgram($setupAdmin, [
            'title' => 'Hari Sukan MPP (UAT)', 'description' => 'Fictional program that already has volunteers.',
            'venue' => 'Kompleks Sukan', 'event_date' => now()->addDays(40)->toDateString(),
            'deadline' => now()->addDays(35)->toDateString(), 'slots' => 50,
        ]);
        foreach (array_slice($studentAccounts, 0, 3) ?: [$helper] as $student) {
            $volunteer->register($student, $busyProgram->program_id);
        }

        $letterheads = app(LetterheadService::class);
        $aduan = app(EAduanService::class);
        for ($i = 1; $i <= $executives; $i++) {
            $code = sprintf('E%02d', $i);
            $exec = $this->user(sprintf('uat.e%02d@usim.edu.my', $i), 'UAT', "Executive {$code}", null, User::ROLE_ADMIN, $hash);

            // T8 and T9: two pending proposals per executive, labelled with their code.
            $proposals->submit($helper, $this->proposalData("Program Kerjaya 2027 [{$code}]"), $this->pdf(), $samplePhase);
            $proposals->submit($helper, $this->proposalData("Malam Kebudayaan [{$code}]"), $this->pdf(), $samplePhase);
            // T10: a pending sponsorship letterhead request.
            $letterheads->request($helper, [
                'template_type' => 'sponsorship', 'date_needed' => now()->addDays(14)->toDateString(),
                'purpose' => "Sponsorship letter to a fictional company for Malam Kebudayaan [{$code}].",
            ]);
            // T13: an open E-Aduan report.
            $aduan->submit($helper, [
                'title' => "Lampu koridor rosak [{$code}]", 'category' => 'Facilities', 'location' => 'Blok C',
                'description' => 'Fictional report for user acceptance testing.',
            ]);
            // T14: one pending account per executive, in case they act as System Owner.
            $this->user(sprintf('uat.pending%02d@raudah.usim.edu.my', $i), 'UAT', "Pending {$code}", (string) (9200000 + $i), User::ROLE_STUDENT, $hash, User::STATUS_PENDING);

            $rows[] = [$code, 'administrator', $exec->email, "T8-T13: items labelled [{$code}]"];
        }

        $csv = storage_path('app/uat/uat-accounts.csv');
        File::ensureDirectoryExists(dirname($csv));
        File::put($csv, implode("\n", array_map(fn ($r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)), $rows))."\n");

        $this->command?->info(sprintf(
            'Seeded %s: %d students, %d executives, %d pending accounts, programs "%s" and "%s". Account list: storage/app/uat/uat-accounts.csv (no passwords).',
            $database, $students, $executives, $executives, $openProgram->title, $busyProgram->title
        ));
    }

    private function user(string $email, string $first, string $last, ?string $matric, string $role, string $hash, string $status = User::STATUS_ACTIVE): User
    {
        $user = new User;
        $user->forceFill([
            'first_name' => $first, 'last_name' => $last, 'matric_no' => $matric, 'email' => $email,
            'password_hash' => $hash, 'role' => $role, 'status' => $status,
            'email_verified_at' => now(), // fictional accounts: no verification e-mail
        ])->save();

        return $user;
    }

    private function proposalData(string $title): array
    {
        return [
            'title' => $title, 'description' => 'Fictional proposal for user acceptance testing.', 'category' => 'Community Service',
            'budget' => '1500.00', 'event_date' => now()->addDays(30)->toDateString(), 'venue' => 'Dewan Besar',
        ];
    }

    private function pdf(): UploadedFile
    {
        $copy = tempnam(sys_get_temp_dir(), 'uat');
        copy(base_path(self::FIXTURE), $copy);

        return new UploadedFile($copy, 'kertas-kerja-uat.pdf', 'application/pdf', null, true);
    }
}
