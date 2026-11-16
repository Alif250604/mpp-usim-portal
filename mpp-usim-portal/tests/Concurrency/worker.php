<?php

/**
 * Concurrency test worker: one OS process = one independent DB connection.
 *
 *   php tests/Concurrency/worker.php <action> <json-args> <start-at-unix-float>
 *
 * The parent test passes DB_CONNECTION/DB_DATABASE (the disposable *_test DB)
 * through the environment. All workers sleep until the same start instant,
 * then call the real service. To force genuine overlap, a short delay is
 * injected (in this worker only) while the transaction holds its locks.
 * Prints one JSON line: {"result": "...", "pid": ...}.
 */

use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Exceptions\Domain\AlreadyRegisteredException;
use App\Exceptions\Domain\ProgramFullException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\ProposalReview;
use App\Models\User;
use App\Models\VolunteerRegistration;
use App\Services\ProposalService;
use App\Services\VolunteerService;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$script, $action, $json, $startAt] = $argv;
$args = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

try {
    Tests\Support\TestDatabaseGuard::assertDisposable($app);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(2);
}

$holdMs = (int) ($args['hold_ms'] ?? 300);
$hold = fn () => usleep($holdMs * 1000);

// Warm the connection before the barrier so all workers start equally.
\Illuminate\Support\Facades\DB::select('SELECT 1');
time_sleep_until((float) $startAt);

try {
    switch ($action) {
        case 'decide':
            ProposalReview::creating($hold); // keep the proposal lock held a little longer
            app(ProposalService::class)->decide(
                User::findOrFail($args['admin_id']),
                $args['proposal_id'],
                ProposalStatus::from($args['expected_status']),
                $args['expected_version'],
                ReviewDecision::from($args['decision']),
                $args['comments'] ?? null,
            );
            $result = 'ok';
            break;

        case 'announce_update':
            App\Models\Announcement::saving($hold); // keep the announcement row lock held a little longer
            app(App\Services\AnnouncementService::class)->update(
                User::findOrFail($args['admin_id']),
                $args['announcement_id'],
                $args['expected_revision'],
                ['title' => $args['title'], 'content' => $args['content'], 'expires_at' => null],
            );
            $result = 'ok';
            break;

        case 'aduan_submit':
            // Private storage goes to a throwaway folder; the quota is the test's value.
            config([
                'filesystems.disks.local.root' => $args['storage_root'],
                'portal.quota.per_account_kb' => $args['quota_kb'],
            ]);
            $tmp = tempnam(sys_get_temp_dir(), 'pdf');
            copy($args['pdf'], $tmp);
            App\Models\Attachment::creating($hold); // keep the transaction (and quota lock) open a little longer
            app(App\Services\EAduanService::class)->submit(
                User::findOrFail($args['student_id']),
                ['title' => 'Parallel upload', 'description' => 'Concurrent quota check.', 'category' => 'Other'],
                [new Illuminate\Http\UploadedFile($tmp, 'evidence.pdf', 'application/pdf', null, true)],
            );
            $result = 'ok';
            break;

        case 'register':
            VolunteerRegistration::saving($hold);
            app(VolunteerService::class)->register(User::findOrFail($args['student_id']), $args['program_id']);
            $result = 'ok';
            break;

        default:
            throw new RuntimeException("Unknown action {$action}");
    }
} catch (StaleRecordException) {
    $result = 'stale';
} catch (ProgramFullException) {
    $result = 'full';
} catch (AlreadyRegisteredException) {
    $result = 'already';
} catch (App\Exceptions\Domain\InvalidUploadException $e) {
    $result = str_contains($e->getMessage(), 'storage allowance') ? 'over_quota' : 'upload_refused: '.$e->getMessage();
} catch (Throwable $e) {
    $result = 'error: '.get_class($e).': '.$e->getMessage();
}

echo json_encode(['result' => $result, 'pid' => getmypid(), 'finished_at' => microtime(true)]), PHP_EOL;
