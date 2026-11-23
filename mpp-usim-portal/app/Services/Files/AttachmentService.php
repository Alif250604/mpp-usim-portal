<?php

namespace App\Services\Files;

use App\Enums\AttachmentEntity;
use App\Exceptions\Domain\InvalidUploadException;
use App\Models\Attachment;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Private file handling (blueprint "File storage and polymorphic attachments").
 *
 * 1. stage(): validate type/size from file contents, write to private storage
 *    under a server-generated random path — BEFORE any row lock is taken.
 * 2. record(): inside the business transaction, verify the parent and insert
 *    immutable metadata.
 * 3. discard(): if the transaction fails, delete the unreferenced new file.
 *
 * The (entity_type, entity_id) parent is application-enforced here because a
 * single FK cannot reference three tables.
 */
class AttachmentService
{
    private const PARENTS = [
        AttachmentEntity::Proposal->value => Proposal::class,
        AttachmentEntity::EAduan->value => EAduan::class,
        AttachmentEntity::LetterheadRequest->value => LetterheadRequest::class,
        AttachmentEntity::VolunteerProgram->value => \App\Models\VolunteerProgram::class,
        AttachmentEntity::Announcement->value => \App\Models\Announcement::class,
        AttachmentEntity::ProposalReview->value => \App\Models\ProposalReview::class,
    ];

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('portal.storage_disk'));
    }

    /**
     * @param  string  $module  key of config('portal.uploads')
     *
     * @throws InvalidUploadException
     */
    public function stage(UploadedFile $file, string $module): StagedFile
    {
        $rules = config("portal.uploads.{$module}") ?? throw new InvalidArgumentException("Unknown upload module [{$module}].");

        if (! $file->isValid()) {
            throw new InvalidUploadException('The file could not be uploaded. Please try again.');
        }

        // Server-side content sniffing; the client's name and Content-Type are untrusted.
        $mime = (string) $file->getMimeType();
        $extension = $rules['mimes'][$mime] ?? null;

        if ($extension === null) {
            throw new InvalidUploadException('Invalid file type. Allowed: '.implode(', ', array_unique(array_values($rules['mimes']))).'.');
        }

        $size = (int) $file->getSize();

        if ($size <= 0) {
            throw new InvalidUploadException('The file is empty.');
        }

        if ($size > $rules['max_kb'] * 1024) {
            throw new InvalidUploadException('File too large. The maximum is '.round($rules['max_kb'] / 1024, 1).' MB.');
        }

        $this->assertDiskHasRoomFor($size);

        // Random, server-generated path; never derived from the original file name.
        $path = sprintf('%s/%s/%s.%s', $module, now()->format('Y/m'), Str::uuid(), $extension);

        if ($this->disk()->putFileAs(dirname($path), $file, basename($path)) === false) {
            throw new InvalidUploadException('The file could not be stored. Please try again.');
        }

        $displayName = Str::limit(trim(basename(str_replace('\\', '/', $file->getClientOriginalName()))), 250, '') ?: 'file.'.$extension;

        return new StagedFile($path, $displayName, $mime, $size);
    }

    /** Validate several files of one module (count limit included). @return list<StagedFile> */
    public function stageMany(array $files, string $module): array
    {
        $max = config("portal.uploads.{$module}.max_files");

        if (count($files) > $max) {
            throw new InvalidUploadException("You can attach at most {$max} file(s).");
        }

        $staged = [];

        try {
            foreach ($files as $file) {
                $staged[] = $this->stage($file, $module);
            }
        } catch (Throwable $e) {
            $this->discard(...$staged);
            throw $e;
        }

        return $staged;
    }

    /**
     * Reuse existing stored files for a new submission version by copying them to
     * new random private paths (stored files are immutable; never re-pointed).
     *
     * @param  list<Attachment>  $attachments
     * @return list<StagedFile>
     */
    public function stageCopies(array $attachments, string $module): array
    {
        $staged = [];

        try {
            foreach ($attachments as $attachment) {
                $extension = pathinfo($attachment->storage_path, PATHINFO_EXTENSION);
                $path = sprintf('%s/%s/%s.%s', $module, now()->format('Y/m'), Str::uuid(), $extension);

                if (! $this->disk()->exists($attachment->storage_path) || ! $this->disk()->copy($attachment->storage_path, $path)) {
                    throw new InvalidUploadException('The previous document could not be reused. Please attach it again.');
                }

                $staged[] = new StagedFile($path, $attachment->file_name, $attachment->mime_type, $attachment->file_size, reused: true);
            }
        } catch (Throwable $e) {
            $this->discard(...$staged);
            throw $e;
        }

        return $staged;
    }

    /**
     * Insert attachment metadata for an existing parent. Call inside the
     * business transaction (the parent row should already be locked or new).
     */
    public function record(User $uploader, Model $parent, StagedFile $file, ?int $submissionVersion = null): Attachment
    {
        $type = array_search($parent::class, self::PARENTS, true);

        if ($type === false) {
            throw new InvalidArgumentException('Attachments are not allowed for '.$parent::class.'.');
        }

        // The parent must really exist in its own table (application-enforced relationship).
        if (! $parent->exists || ! $parent->newQuery()->whereKey($parent->getKey())->exists()) {
            throw new InvalidArgumentException('Attachment parent does not exist.');
        }

        if ($type === AttachmentEntity::Proposal->value) {
            if ($submissionVersion === null || $submissionVersion < 1) {
                throw new InvalidArgumentException('Proposal attachments need a submission version.');
            }
        } elseif ($submissionVersion !== null) {
            throw new InvalidArgumentException('Only proposal attachments have a submission version.');
        }

        $attachment = new Attachment;
        $attachment->forceFill([
            'uploaded_by' => $uploader->getKey(),
            'entity_type' => $type,
            'entity_id' => $parent->getKey(),
            'submission_version' => $submissionVersion,
            'file_name' => $file->fileName,
            'storage_path' => $file->storagePath,
            'mime_type' => $file->mimeType,
            'file_size' => $file->fileSize,
            'uploaded_at' => now(),
        ])->save();

        return $attachment;
    }

    /** Remove staged files that never became referenced (failed transaction). */
    public function discard(StagedFile ...$files): void
    {
        foreach ($files as $file) {
            // Never delete a path that a committed row references.
            if (! Attachment::where('storage_path', $file->storagePath)->exists()
                && ! DB::table('letterhead_requests')->where('file_path', $file->storagePath)->exists()
                && ! DB::table('template_documents')->where('storage_path', $file->storagePath)->exists()) {
                $this->disk()->delete($file->storagePath);
            }
        }
    }

    /**
     * Run $work inside a transaction; if it throws, delete the staged files.
     *
     * When $quotaOwner is given and a per-account quota is configured, the owner's new files are
     * checked against it first. A per-account named database lock (GET_LOCK) is held from before
     * the transaction until after it ends, so two uploads from the same account at the same moment
     * are checked one after the other and cannot overshoot the quota together. A named lock is used
     * instead of locking the users row because other transactions take foreign-key locks on that
     * row (for example notifications), which could deadlock. A refused or failed upload commits
     * nothing and its staged files are deleted, so it never counts towards usage.
     *
     * @template T
     *
     * @param  list<StagedFile>  $staged
     * @param  callable(): T  $work
     * @return T
     */
    public function withStaged(array $staged, callable $work, ?User $quotaOwner = null): mixed
    {
        $newBytes = array_sum(array_map(fn (StagedFile $f) => $f->reused ? 0 : $f->fileSize, $staged));
        $lock = ($quotaOwner && $newBytes > 0 && self::quotaBytes() !== null) ? 'mpp_upload_quota_'.$quotaOwner->getKey() : null;

        try {
            if ($lock !== null && (int) DB::scalar('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
                throw new InvalidUploadException('Another upload from your account is still being processed. Please try again in a moment.');
            }

            return DB::transaction(function () use ($work, $quotaOwner, $newBytes, $lock) {
                if ($lock !== null) {
                    $this->assertWithinQuota($quotaOwner, $newBytes);
                }

                return $work();
            });
        } catch (Throwable $e) {
            $this->discard(...$staged);
            throw $e;
        } finally {
            if ($lock !== null) {
                DB::scalar('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
    }

    /** Bytes of stored files this account has uploaded (every version, including reused copies). */
    public function usageBytes(User $user): int
    {
        return (int) Attachment::query()->where('uploaded_by', $user->getKey())->sum('file_size');
    }

    /** Per-account upload allowance in bytes, or null when not enforced (config portal.quota). */
    public static function quotaBytes(): ?int
    {
        $kb = config('portal.quota.per_account_kb');

        return is_numeric($kb) && (int) $kb > 0 ? (int) $kb * 1024 : null;
    }

    private function assertWithinQuota(User $owner, int $newBytes): void
    {
        $quota = self::quotaBytes();
        $used = $this->usageBytes($owner);

        if ($quota !== null && $used + $newBytes > $quota) {
            throw new InvalidUploadException(sprintf(
                'This upload (%s) would go over your account\'s file storage allowance: %s of %s already used. Please contact the MPP if you need more space.',
                self::mb($newBytes), self::mb($used), self::mb($quota),
            ));
        }
    }

    /** Refuse new files when the server would drop below the configured free-space floor. */
    private function assertDiskHasRoomFor(int $bytes): void
    {
        $floorKb = config('portal.quota.min_free_disk_kb');
        if (! is_numeric($floorKb) || (int) $floorKb <= 0) {
            return;
        }

        $free = @disk_free_space($this->disk()->path(''));
        if ($free !== false && $free - $bytes < (int) $floorKb * 1024) {
            Log::warning('Upload refused: server storage below the configured free-space floor.', ['free_bytes' => $free]);

            throw new InvalidUploadException('The portal cannot accept files right now because server storage is nearly full. Please try again later or contact the MPP.');
        }
    }

    private static function mb(int $bytes): string
    {
        // Nothing used shows as 0 KB; any non-zero amount under 1 KB rounds up to 1 KB
        // (found 17 Nov 2026 on staging: an empty allowance was shown as "1 KB already used").
        return match (true) {
            $bytes <= 0 => '0 KB',
            $bytes < 1048576 => max(1, (int) round($bytes / 1024)).' KB',
            default => number_format($bytes / 1048576, 1).' MB',
        };
    }
}
