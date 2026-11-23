<?php

namespace App\Http\Controllers;

use App\Models\TemplateDocument;
use App\Models\User;
use App\Services\Files\AttachmentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads of the official forms and templates (decision 29, 23 Nov 2026), one file at a time
 * (the "Download all (.zip)" option was removed by decision 31). Signed-in students and MPP
 * administrators only; files are streamed from private storage, never public URLs. Students get
 * only documents that are currently offered; administrators can also open hidden and earlier
 * versions. These are blank forms, so a student download is not audited (management actions are).
 */
class TemplateDocumentDownloadController extends Controller
{
    public function __construct(private readonly AttachmentService $files)
    {
    }

    public function download(Request $request, TemplateDocument $document): StreamedResponse
    {
        abort_unless($document->isActive() || $request->user()->role === User::ROLE_ADMIN, 404);
        abort_unless($this->files->disk()->exists($document->storage_path), 404);

        return $this->files->disk()->download($document->storage_path, $document->file_name);
    }
}
