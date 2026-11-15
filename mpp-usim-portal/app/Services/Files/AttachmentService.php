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

                $staged[] = new StagedFile($path, $attachment->file_name, $attachment->mime_type, $attachment->file_size);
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
                && ! DB::table('letterhead_requests')->where('file_path', $file->storagePath)->exists()) {
                $this->disk()->delete($file->storagePath);
            }
        }
    }

    /**
     * Run $work inside a transaction; if it throws, delete the staged files.
     *
     * @template T
     *
     * @param  list<StagedFile>  $staged
     * @param  callable(): T  $work
     * @return T
     */
    public function withStaged(array $staged, callable $work): mixed
    {
        try {
            return DB::transaction($work);
        } catch (Throwable $e) {
            $this->discard(...$staged);
            throw $e;
        }
    }
}
