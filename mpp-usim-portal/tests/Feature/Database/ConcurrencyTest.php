<?php

namespace Tests\Feature\Database;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

/**
 * Real-engine PARALLEL tests (blueprint checks 7 and 11). Each attempt runs in
 * its own PHP process with its own MariaDB connection, all released at the same
 * instant. Data is committed (DatabaseTruncation, not a wrapping transaction)
 * so the worker processes can see it.
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** Lookup rows created by migrations (Phase 1-3) must survive the clean-up, like the migrations table. */
    protected $exceptTables = ['proposal_phases'];

    /**
     * Committed rows must not leak into later tests that use RefreshDatabase.
     * PHPUnit runs tearDown even when setUp failed, so truncate only after the
     * database guard has confirmed a disposable *_test database.
     */
    protected function tearDown(): void
    {
        if ($this->databaseIsDisposable) {
            $this->truncateTablesForAllConnections();
        }

        parent::tearDown();
    }

    /** @return list<array{result:string,pid:int}> */
    private function race(string $action, array $argsPerWorker): array
    {
        // Time for every process to boot before the shared start instant. 4 s was too short on a busy
        // laptop (20 Nov 2026: a late worker failed with time_sleep_until in the past); the race is unchanged.
        $startAt = microtime(true) + 8.0;
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => config('database.default'),
            'DB_DATABASE' => config('database.connections.'.config('database.default').'.database'),
        ]);

        $procs = [];
        foreach ($argsPerWorker as $args) {
            $cmd = [PHP_BINARY, base_path('tests/Concurrency/worker.php'), $action, json_encode($args), (string) $startAt];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc);
            $procs[] = [$proc, $pipes];
        }

        $results = [];
        foreach ($procs as [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);

            $line = json_decode(trim((string) $out), true);
            $this->assertIsArray($line, "Worker produced no result. STDOUT: {$out} STDERR: {$err}");
            $results[] = $line;
        }

        return $results;
    }

    private function counts(array $results): array
    {
        $counts = array_count_values(array_column($results, 'result'));
        ksort($counts);

        return $counts;
    }

    /** Check 7: two administrators decide the same proposal version at the same moment. */
    public function test_simultaneous_conflicting_decisions_produce_exactly_one_winner(): void
    {
        $proposal = Proposal::factory()->create();
        [$adminA, $adminB] = User::factory()->admin()->count(2)->create()->all();

        $results = $this->race('decide', [
            ['admin_id' => $adminA->user_id, 'proposal_id' => $proposal->proposal_id, 'expected_status' => 'pending', 'expected_version' => 1, 'decision' => 'approved'],
            ['admin_id' => $adminB->user_id, 'proposal_id' => $proposal->proposal_id, 'expected_status' => 'pending', 'expected_version' => 1, 'decision' => 'rejected', 'comments' => 'Not eligible'],
        ]);

        $this->assertSame(['ok' => 1, 'stale' => 1], $this->counts($results), json_encode($results));
        $this->assertSame(1, ProposalReview::where('proposal_id', $proposal->proposal_id)->count());

        $review = ProposalReview::firstOrFail();
        $final = $proposal->fresh()->status;
        $this->assertSame($review->decision->value, $final->value, 'status matches the single recorded decision');
        $this->assertNotSame(ProposalStatus::Pending, $final);
        $this->assertSame(1, \App\Models\UserNotification::where('type', 'proposal_decided')->count());
    }

    /** Review finding 3: two administrators save the same announcement revision at the same instant. */
    public function test_simultaneous_announcement_edits_produce_one_save_and_one_conflict(): void
    {
        $announcement = \App\Models\Announcement::factory()->published()->create(['title' => 'Original']);
        [$adminA, $adminB] = User::factory()->admin()->count(2)->create()->all();

        $results = $this->race('announce_update', [
            ['admin_id' => $adminA->user_id, 'announcement_id' => $announcement->announcement_id, 'expected_revision' => 1, 'title' => 'Edit by A', 'content' => 'A'],
            ['admin_id' => $adminB->user_id, 'announcement_id' => $announcement->announcement_id, 'expected_revision' => 1, 'title' => 'Edit by B', 'content' => 'B'],
        ]);

        $this->assertSame(['ok' => 1, 'stale' => 1], $this->counts($results), json_encode($results));
        $fresh = $announcement->fresh();
        $this->assertSame(2, $fresh->revision);
        $this->assertContains($fresh->title, ['Edit by A', 'Edit by B']);
        $this->assertSame(1, \App\Models\AuditLog::where('action_performed', 'announcement_updated')->count(), 'only the winning edit is audited');
    }

    /** Review 17 Nov 2026: two uploads from one account at the same instant cannot overshoot the allowance together. */
    public function test_concurrent_uploads_near_the_allowance_store_only_what_fits(): void
    {
        $student = User::factory()->create();
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mpp-quota-'.getmypid().'-'.uniqid();
        mkdir($root);
        $pdf = $root.DIRECTORY_SEPARATOR.'source.pdf';
        file_put_contents($pdf, "%PDF-1.4\n".str_repeat('0', 60 * 1024 - 9)); // 60 KB; allowance 100 KB fits one

        try {
            $args = ['student_id' => $student->user_id, 'storage_root' => $root.DIRECTORY_SEPARATOR.'store', 'quota_kb' => 100, 'pdf' => $pdf];
            $results = $this->race('aduan_submit', [$args, $args, $args]);

            $this->assertSame(['ok' => 1, 'over_quota' => 2], $this->counts($results), json_encode($results));
            $this->assertSame(1, \App\Models\EAduan::where('user_id', $student->user_id)->count());
            $this->assertSame(60 * 1024, (int) \App\Models\Attachment::where('uploaded_by', $student->user_id)->sum('file_size'));

            $stored = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.DIRECTORY_SEPARATOR.'store', \FilesystemIterator::SKIP_DOTS));
            $this->assertSame(1, iterator_count($stored), 'refused uploads left no files behind');
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($root);
        }
    }

    /** Check 11: many students compete for the last place; exactly one gets it. */
    public function test_students_racing_for_the_final_slot_yield_exactly_one_registration(): void
    {
        $program = VolunteerProgram::factory()->create(['slots' => 1]);
        $students = User::factory()->count(5)->create();

        $results = $this->race('register', $students->map(fn ($s) => [
            'student_id' => $s->user_id, 'program_id' => $program->program_id,
        ])->all());

        $this->assertSame(['full' => 4, 'ok' => 1], $this->counts($results), json_encode($results));
        $this->assertSame(1, VolunteerRegistration::where('program_id', $program->program_id)->count());
    }

    /** Check 11 (duplicates): the same student double-submits in parallel. */
    public function test_parallel_duplicate_registration_by_one_student_creates_one_row(): void
    {
        $program = VolunteerProgram::factory()->create(['slots' => 10]);
        $student = User::factory()->create();

        $results = $this->race('register', [
            ['student_id' => $student->user_id, 'program_id' => $program->program_id],
            ['student_id' => $student->user_id, 'program_id' => $program->program_id],
            ['student_id' => $student->user_id, 'program_id' => $program->program_id],
        ]);

        $this->assertSame(['already' => 2, 'ok' => 1], $this->counts($results), json_encode($results));
        $this->assertSame(1, VolunteerRegistration::where('user_id', $student->user_id)->count());
    }
}
