<?php

namespace App\Services;

use App\Enums\LetterheadStatus;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\LetterheadRequest;
use App\Models\User;
use App\Services\Concerns\ChecksActor;
use App\Services\Files\AttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Letterhead requests: pending -> issued | rejected (administrator only).
 * Issued rows always carry issuer, time and private PDF path together
 * (also enforced by ck_letterhead_issuance).
 *
 * Decided 16 Nov 2026: the MPP administrator prepares the official letter
 * outside the portal and UPLOADS the PDF when issuing. The portal does not
 * generate letters from templates. The upload is checked as a real PDF
 * (config portal.uploads.letterhead_issued) before the request is locked.
 */
class LetterheadService
{
    use ChecksActor;

    public function __construct(
        private readonly AttachmentService $files,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * @param  array{purpose:string,template_type:string,date_needed?:?string}  $data
     * @param  list<UploadedFile>  $supportingFiles
     */
    public function request(User $student, array $data, array $supportingFiles = []): LetterheadRequest
    {
        $staged = $this->files->stageMany($supportingFiles, 'letterhead_request');

        return $this->files->withStaged($staged, function () use ($student, $data, $staged) {
            $student = $this->requireActive($student, User::ROLE_STUDENT);

            $request = new LetterheadRequest($data);
            $request->forceFill(['user_id' => $student->getKey(), 'status' => LetterheadStatus::Pending])->save();

            foreach ($staged as $file) {
                $this->files->record($student, $request, $file);
            }

            AuditLogger::log($student, 'letterhead_requested', $request, ['to_status' => LetterheadStatus::Pending->value]);
            $this->notifications->notifyActiveAdmins('letterhead_requested', $this->ref($request));
            // Receipt to the student (decision 30, 24 Nov 2026).
            $this->notifications->notify($student, 'letterhead_received', $this->ref($request));

            return $request;
        }, $student);
    }

    /** Issue a prepared PDF. A stale second issuance can never replace an issued document. */
    public function issue(User $admin, int $requestId, UploadedFile $pdf): LetterheadRequest
    {
        $staged = [$this->files->stage($pdf, 'letterhead_issued')];

        return $this->files->withStaged($staged, function () use ($admin, $requestId, $staged) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $request = LetterheadRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();

            if ($request->status !== LetterheadStatus::Pending) {
                throw new StaleRecordException;
            }

            $request->forceFill([
                'status' => LetterheadStatus::Issued,
                'issued_by' => $admin->getKey(),
                'issued_at' => now(),
                'file_path' => $staged[0]->storagePath,
            ])->save();

            AuditLogger::log($admin, 'letterhead_issued', $request, [
                'from_status' => LetterheadStatus::Pending->value,
                'to_status' => LetterheadStatus::Issued->value,
            ]);
            $this->notifications->notify($request->user_id, 'letterhead_processed', $this->ref($request) + ['status' => 'issued']);

            return $request;
        });
    }

    /** Rejection details go to restricted audit metadata as a reason code (no user-visible comment feature). */
    public function reject(User $admin, int $requestId, string $reasonCode): LetterheadRequest
    {
        if (! in_array($reasonCode, AuditLogger::LETTERHEAD_REJECT_REASONS, true)) {
            throw new \InvalidArgumentException('Unknown reason for rejecting a letterhead request.');
        }

        return DB::transaction(function () use ($admin, $requestId, $reasonCode) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $request = LetterheadRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();

            if ($request->status !== LetterheadStatus::Pending) {
                throw new StaleRecordException;
            }

            $request->status = LetterheadStatus::Rejected;
            $request->save();

            AuditLogger::log($admin, 'letterhead_rejected', $request, [
                'from_status' => LetterheadStatus::Pending->value,
                'to_status' => LetterheadStatus::Rejected->value,
                'reason_code' => $reasonCode,
            ]);
            $this->notifications->notify($request->user_id, 'letterhead_processed', $this->ref($request) + ['status' => 'rejected']);

            return $request;
        });
    }

    private function ref(LetterheadRequest $request): array
    {
        return ['entity_type' => 'letterhead_request', 'entity_id' => $request->getKey()];
    }
}
