<?php

namespace App\Services;

use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\EAduan;
use App\Models\User;
use App\Services\Concerns\ChecksActor;
use App\Services\Files\AttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * E-Aduan reports: open -> in_progress -> resolved -> closed, plus a direct
 * open|in_progress -> closed for duplicate/invalid reports (reason code
 * required). No reopening or threaded replies in this version.
 *
 * Audit and notifications never contain the report's text.
 */
class EAduanService
{
    use ChecksActor;

    private const TRANSITIONS = [
        'open' => ['in_progress', 'closed'],
        'in_progress' => ['resolved', 'closed'],
        'resolved' => ['closed'],
        'closed' => [],
    ];

    public function __construct(
        private readonly AttachmentService $files,
        private readonly NotificationService $notifications,
    ) {
    }

    /** @return list<AduanStatus> statuses an administrator may move a report to from $from */
    public static function nextStatuses(AduanStatus $from): array
    {
        return array_map(fn (string $s) => AduanStatus::from($s), self::TRANSITIONS[$from->value]);
    }

    /** Whether moving $from -> $to needs a close reason (closing without resolving). */
    public static function needsReason(AduanStatus $from, AduanStatus $to): bool
    {
        return $to === AduanStatus::Closed && $from !== AduanStatus::Resolved;
    }

    /**
     * @param  array{title:string,description:string,category:string,location?:?string}  $data
     * @param  list<UploadedFile>  $files
     */
    public function submit(User $student, array $data, array $files = []): EAduan
    {
        $staged = $this->files->stageMany($files, 'e_aduan');

        return $this->files->withStaged($staged, function () use ($student, $data, $staged) {
            $student = $this->requireActive($student, User::ROLE_STUDENT);

            $report = new EAduan($data);
            $report->forceFill(['user_id' => $student->getKey(), 'status' => AduanStatus::Open, 'revision' => 1])->save();

            foreach ($staged as $file) {
                $this->files->record($student, $report, $file);
            }

            AuditLogger::log($student, 'e_aduan_submitted', $report, ['to_status' => AduanStatus::Open->value]);
            $this->notifications->notifyActiveAdmins('e_aduan_submitted', $this->ref($report));
            // Receipt to the student (decision 30, 24 Nov 2026).
            $this->notifications->notify($student, 'e_aduan_received', $this->ref($report));

            return $report;
        }, $student);
    }

    /**
     * $expectedStatus and $expectedRevision are what the administrator's form was showing.
     * Both are compared under the row lock: the revision catches a priority-only change by
     * someone else that the status alone would miss (review finding 3). A stale form changes
     * nothing and produces no audit entry or notification.
     */
    public function updateStatus(
        User $admin,
        int $complaintId,
        AduanStatus $expectedStatus,
        int $expectedRevision,
        AduanStatus $newStatus,
        ?AduanPriority $priority = null,
        ?string $reasonCode = null,
    ): EAduan {
        return DB::transaction(function () use ($admin, $complaintId, $expectedStatus, $expectedRevision, $newStatus, $priority, $reasonCode) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $report = EAduan::query()->whereKey($complaintId)->lockForUpdate()->firstOrFail();

            if ($report->status !== $expectedStatus || $report->revision !== $expectedRevision) {
                throw new StaleRecordException;
            }

            $from = $report->status;
            $statusChanges = $newStatus !== $from;

            if ($statusChanges && ! in_array($newStatus->value, self::TRANSITIONS[$from->value], true)) {
                throw new InvalidTransitionException;
            }

            // Closing without resolving needs a classification (duplicate/invalid/...).
            if ($newStatus === AduanStatus::Closed && $from !== AduanStatus::Resolved && $reasonCode === null) {
                throw new InvalidArgumentException('A reason code is required to close a report that was not resolved.');
            }

            if ($reasonCode !== null && ! in_array($reasonCode, AuditLogger::E_ADUAN_CLOSE_REASONS, true)) {
                throw new InvalidArgumentException('Unknown reason for closing a report.');
            }

            $fromPriority = $report->priority;
            $report->status = $newStatus;
            if ($priority) {
                $report->priority = $priority;
            }

            if (! $report->isDirty()) {
                return $report;
            }

            $report->revision = $report->revision + 1;
            $report->save();

            AuditLogger::log($admin, 'e_aduan_updated', $report, array_filter([
                'from_status' => $from->value,
                'to_status' => $newStatus->value,
                'from_priority' => $fromPriority?->value,
                'to_priority' => $report->priority?->value,
                'reason_code' => $reasonCode,
            ]));

            if ($statusChanges) {
                $this->notifications->notify($report->user_id, 'e_aduan_status_changed', $this->ref($report) + [
                    'status' => $newStatus->value,
                ]);
            }

            return $report;
        });
    }

    private function ref(EAduan $report): array
    {
        return ['entity_type' => 'e_aduan', 'entity_id' => $report->getKey()];
    }
}
