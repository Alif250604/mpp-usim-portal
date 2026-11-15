<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\LetterheadRequest;
use App\Services\AuditLogger;
use App\Services\Files\AttachmentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Protected downloads (thesis 4.3.3): files live in private storage and are
 * only streamed after policy authorisation. Downloads are audited.
 */
class DownloadController extends Controller
{
    public function __construct(private readonly AttachmentService $files)
    {
    }

    public function attachment(Request $request, Attachment $attachment): StreamedResponse
    {
        $this->authorize('download', $attachment);

        AuditLogger::log($request->user(), 'file_downloaded', $attachment, [
            'entity_type' => $attachment->entity_type->value,
            'entity_id' => $attachment->entity_id,
            'submission_version' => $attachment->submission_version,
        ]);

        abort_unless($this->files->disk()->exists($attachment->storage_path), 404);

        return $this->files->disk()->download($attachment->storage_path, $attachment->file_name);
    }

    public function issuedLetterhead(Request $request, LetterheadRequest $letterhead): StreamedResponse
    {
        $this->authorize('downloadIssued', $letterhead);

        AuditLogger::log($request->user(), 'letterhead_downloaded', $letterhead);

        abort_unless($this->files->disk()->exists($letterhead->file_path), 404);

        return $this->files->disk()->download($letterhead->file_path, 'MPP-letterhead-'.$letterhead->getKey().'.pdf');
    }
}
