<?php

namespace App\Services;

use App\Exceptions\Domain\StaleRecordException;
use App\Models\TemplateDocument;
use App\Models\User;
use App\Services\Concerns\ChecksActor;
use App\Services\Files\AttachmentService;
use App\Services\Files\StagedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Official documents that students download (decision 29, 23 Nov 2026). Only MPP administrators
 * manage them. Each upload is checked as a real .docx from its contents (config
 * portal.uploads.template_document) before anything is locked. Nothing is ever deleted:
 * replacing a document keeps the old row as 'replaced'; hiding only withdraws it from students.
 * Every change is written to the audit log in the same transaction.
 */
class TemplateDocumentService
{
    use ChecksActor;

    public function __construct(private readonly AttachmentService $files)
    {
    }

    public function upload(User $admin, string $category, string $title, UploadedFile $file, int $sortOrder = 0): TemplateDocument
    {
        $this->assertCategory($category);
        $staged = [$this->files->stage($file, 'template_document')];

        return $this->files->withStaged($staged, function () use ($admin, $category, $title, $staged, $sortOrder) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $document = $this->createRow($admin, $category, $title, $staged[0], $sortOrder);

            AuditLogger::log($admin, 'template_document_uploaded', $document, ['category' => $category, 'to_status' => TemplateDocument::STATUS_ACTIVE]);

            return $document;
        });
    }

    /** Upload a new version. The old row becomes 'replaced' and stays on record. */
    public function replace(User $admin, int $documentId, UploadedFile $file): TemplateDocument
    {
        $staged = [$this->files->stage($file, 'template_document')];

        return $this->files->withStaged($staged, function () use ($admin, $documentId, $staged) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $old = TemplateDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();

            if ($old->status === TemplateDocument::STATUS_REPLACED) {
                throw new StaleRecordException;
            }

            $new = $this->createRow($admin, $old->category, $old->title, $staged[0], $old->sort_order, $old);
            // A hidden document stays hidden after a new version is uploaded; it is shown again on purpose.
            if ($old->status === TemplateDocument::STATUS_HIDDEN) {
                $new->forceFill(['status' => TemplateDocument::STATUS_HIDDEN])->save();
            }

            $from = $old->status;
            $old->forceFill(['status' => TemplateDocument::STATUS_REPLACED])->save();

            AuditLogger::log($admin, 'template_document_replaced', $new, [
                'category' => $new->category, 'from_status' => $from, 'to_status' => $new->status, 'previous_id' => $old->getKey(),
            ]);

            return $new;
        });
    }

    /** Withdraw a document from students, or offer it again. */
    public function setHidden(User $admin, int $documentId, bool $hidden): TemplateDocument
    {
        return DB::transaction(function () use ($admin, $documentId, $hidden) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $document = TemplateDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();

            $target = $hidden ? TemplateDocument::STATUS_HIDDEN : TemplateDocument::STATUS_ACTIVE;
            if ($document->status === TemplateDocument::STATUS_REPLACED) {
                throw new StaleRecordException;
            }
            if ($document->status === $target) {
                return $document;
            }

            $from = $document->status;
            $document->forceFill(['status' => $target])->save();

            AuditLogger::log($admin, $hidden ? 'template_document_hidden' : 'template_document_shown', $document, [
                'category' => $document->category, 'from_status' => $from, 'to_status' => $target,
            ]);

            return $document;
        });
    }

    private function createRow(User $admin, string $category, string $title, StagedFile $file, int $sortOrder, ?TemplateDocument $previous = null): TemplateDocument
    {
        $document = new TemplateDocument;
        $document->forceFill([
            'category' => $category,
            'title' => trim($title),
            'file_name' => $file->fileName,
            'storage_path' => $file->storagePath,
            'mime_type' => $file->mimeType,
            'file_size' => $file->fileSize,
            'sort_order' => $sortOrder,
            'status' => TemplateDocument::STATUS_ACTIVE,
            'previous_id' => $previous?->getKey(),
            'uploaded_by' => $admin->getKey(),
        ])->save();

        return $document;
    }

    private function assertCategory(string $category): void
    {
        if (! array_key_exists($category, TemplateDocument::CATEGORIES)) {
            throw new InvalidArgumentException('Unknown document group.');
        }
    }
}
