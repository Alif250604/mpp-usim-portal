<?php

namespace App\Http\Controllers;

use App\Models\TemplateDocument;
use App\Models\User;
use App\Services\Files\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Downloads of the official forms and templates (decision 29, 23 Nov 2026). Signed-in students and
 * MPP administrators only; files are streamed from private storage, never public URLs. Students get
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

    /** Every offered proposal form and guide in one .zip file. */
    public function proposalZip(): BinaryFileResponse
    {
        $documents = TemplateDocument::query()->offered(...TemplateDocument::PROPOSAL_CATEGORIES)->get();
        abort_if($documents->isEmpty(), 404);

        $zipPath = tempnam(sys_get_temp_dir(), 'mppdocs');
        $zip = new ZipArchive;
        abort_unless($zip->open($zipPath, ZipArchive::OVERWRITE) === true, 500);

        $used = [];
        foreach ($documents as $document) {
            if (! $this->files->disk()->exists($document->storage_path)) {
                continue;
            }
            $folder = $document->category === 'proposal_form' ? 'Borang' : 'Format';
            $name = $this->uniqueName($folder.'/'.$document->file_name, $used);
            $zip->addFromString($name, $this->files->disk()->get($document->storage_path));
        }
        $zip->close();

        return response()->download($zipPath, 'MPP-proposal-forms-and-formats.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** Two documents may share a file name; keep both in the zip. */
    private function uniqueName(string $name, array &$used): string
    {
        $candidate = $name;
        $n = 2;
        while (isset($used[Str::lower($candidate)])) {
            $candidate = preg_replace('/(\.[^.\/]+)?$/', " ({$n})$1", $name, 1);
            $n++;
        }
        $used[Str::lower($candidate)] = true;

        return $candidate;
    }
}
