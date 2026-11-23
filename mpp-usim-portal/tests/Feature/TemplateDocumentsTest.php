<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\TemplateDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Official forms and templates in Word format (decision 29, 23 Nov 2026). */
class TemplateDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->student = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    /** A minimal but genuine Word document (detected from its contents, not its name). */
    private function fakeDocx(string $name = 'MPP01.docx', string $text = 'Borang MPP01'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    /** Seeds a document the way it now enters the portal (decision 31: no upload form), through the service. */
    private function uploadAsAdmin(string $category = 'proposal_form', string $title = 'MPP01 Permohonan mengadakan program', ?UploadedFile $file = null): TemplateDocument
    {
        return app(\App\Services\TemplateDocumentService::class)->upload($this->admin, $category, $title, $file ?? $this->fakeDocx(), 1);
    }

    public function test_a_seeded_word_document_is_stored_privately_and_audited(): void
    {
        $this->actingAs($this->admin)->get(route('admin.documents.index'))->assertOk()
            ->assertSee('Forms and templates')->assertSee('Proposal forms (Borang)')->assertSee('Letterhead template: sponsorship request');

        $doc = $this->uploadAsAdmin();

        $this->assertSame('active', $doc->status);
        $this->assertSame('MPP01.docx', $doc->file_name);
        Storage::disk('local')->assertExists($doc->storage_path);
        $this->assertStringStartsWith('template_document/', $doc->storage_path);

        $log = AuditLog::where('action_performed', 'template_document_uploaded')->sole();
        $this->assertSame($this->admin->user_id, $log->user_id);
        $this->assertSame('proposal_form', $log->details['category']);
        $this->assertArrayNotHasKey('storage_path', $log->details);
    }

    /** Decision 31: the "Upload a document" form and its server action are gone. */
    public function test_new_documents_cannot_be_uploaded_through_the_portal(): void
    {
        $this->actingAs($this->admin)->get(route('admin.documents.index'))->assertOk()
            ->assertDontSee('Upload a document')->assertDontSee('Offered on')->assertDontSee('Name students see')
            ->assertDontSee('name="category"', false)->assertDontSee('name="document"', false);

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.documents.store'));
        $this->post('/admin/documents', ['category' => 'proposal_form', 'title' => 'X', 'document' => $this->fakeDocx()])
            ->assertStatus(405);
        $this->assertDatabaseCount('template_documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('template_document'));
    }

    public function test_only_real_word_files_are_accepted_as_a_new_version(): void
    {
        $doc = $this->uploadAsAdmin();

        $this->actingAs($this->admin)->post(route('admin.documents.replace', $doc), ['replacement' => $this->fakePdf('MPP01.pdf')])
            ->assertSessionHasErrors('replacement_'.$doc->document_id);
        $this->post(route('admin.documents.replace', $doc), ['replacement' => $this->disguisedExecutable()])
            ->assertSessionHasErrors('replacement_'.$doc->document_id);

        $this->assertSame(1, TemplateDocument::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('template_document'));
    }

    public function test_students_and_owner_cannot_manage_documents(): void
    {
        $doc = $this->uploadAsAdmin();
        $this->actingAs($this->student)->get(route('admin.documents.index'))->assertForbidden();
        $this->post(route('admin.documents.replace', $doc), ['replacement' => $this->fakeDocx()])->assertForbidden();
        $this->post(route('admin.documents.visibility', $doc), ['hidden' => 1])->assertForbidden();

        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->get(route('admin.documents.index'))->assertForbidden();
        $this->assertSame(1, TemplateDocument::count());
        $this->assertSame('active', $doc->fresh()->status);
    }

    /** Decision 31: students download one file at a time (no zip); the panel is not on the administrator page. */
    public function test_students_see_and_download_proposal_documents_one_by_one(): void
    {
        $this->actingAs($this->student)->get(route('proposals.index'))->assertOk()->assertDontSee('Proposal forms and formats');

        $form = $this->uploadAsAdmin();
        $guide = $this->uploadAsAdmin('proposal_guide', 'Format kertas kerja JkPA', $this->fakeDocx('Format Kertas Kerja.docx'));

        $this->actingAs($this->student)->get(route('proposals.index'))->assertOk()
            ->assertSee('Proposal forms and formats')->assertSee('MPP01 Permohonan mengadakan program')->assertSee('Format kertas kerja JkPA')
            ->assertSee(route('documents.download', $form))->assertSee(route('documents.download', $guide))
            ->assertDontSee('Download all')->assertDontSee('.zip');

        $response = $this->get(route('documents.download', $guide))->assertOk();
        $this->assertStringContainsString('Format Kertas Kerja.docx', $response->headers->get('content-disposition'));

        $this->actingAs($this->admin)->get(route('admin.proposals.index'))->assertOk()
            ->assertDontSee('Proposal forms and formats')->assertDontSee('Format kertas kerja JkPA')->assertDontSee('Download all');
    }

    public function test_the_owner_cannot_download_documents(): void
    {
        $doc = $this->uploadAsAdmin();
        $this->actingAs(User::factory()->owner()->create())->get(route('documents.download', $doc))->assertForbidden();
    }

    /** Decision 31: the "Download all (.zip)" address no longer exists. */
    public function test_the_proposal_zip_download_is_gone(): void
    {
        $this->uploadAsAdmin();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('documents.proposal-zip'));
        $this->actingAs($this->student)->get('/documents/proposal-forms.zip')->assertNotFound();
    }

    public function test_replacing_keeps_the_earlier_version_and_students_get_the_new_one(): void
    {
        $old = $this->uploadAsAdmin(file: $this->fakeDocx('MPP01-2025.docx'));

        $this->actingAs($this->admin)->post(route('admin.documents.replace', $old), ['replacement' => $this->fakeDocx('MPP01-2026.docx')])
            ->assertRedirect(route('admin.documents.index'))->assertSessionHasNoErrors();

        $old->refresh();
        $new = TemplateDocument::where('previous_id', $old->document_id)->sole();
        $this->assertSame('replaced', $old->status);
        $this->assertSame('active', $new->status);
        $this->assertSame($old->title, $new->title);
        Storage::disk('local')->assertExists($old->storage_path);

        $this->actingAs($this->student)->get(route('proposals.index'))->assertSee(route('documents.download', $new))->assertDontSee(route('documents.download', $old));
        $this->get(route('documents.download', $old))->assertNotFound();
        $this->actingAs($this->admin)->get(route('documents.download', $old))->assertOk();
        $this->get(route('admin.documents.index'))->assertSee('Earlier versions (1)')->assertSee('MPP01-2025.docx');

        $this->assertSame(1, AuditLog::where('action_performed', 'template_document_replaced')->where('target_id', $new->document_id)->count());

        // A replaced version cannot be replaced again.
        $this->post(route('admin.documents.replace', $old), ['replacement' => $this->fakeDocx()])->assertSessionHas('warning');
        $this->assertSame(2, TemplateDocument::count());
    }

    public function test_hidden_documents_are_withdrawn_from_students_and_can_be_offered_again(): void
    {
        $doc = $this->uploadAsAdmin();

        $this->actingAs($this->admin)->post(route('admin.documents.visibility', $doc), ['hidden' => 1])->assertRedirect();
        $this->assertSame('hidden', $doc->fresh()->status);
        $this->actingAs($this->student)->get(route('documents.download', $doc))->assertNotFound();
        $this->get(route('proposals.index'))->assertDontSee('MPP01 Permohonan mengadakan program');

        $this->actingAs($this->admin)->post(route('admin.documents.visibility', $doc), ['hidden' => 0])->assertRedirect();
        $this->actingAs($this->student)->get(route('documents.download', $doc))->assertOk();

        $this->assertSame(['template_document_hidden', 'template_document_shown'],
            AuditLog::whereIn('action_performed', ['template_document_hidden', 'template_document_shown'])->orderBy('log_id')->pluck('action_performed')->all());
    }

    public function test_letterhead_form_offers_the_template_for_each_letter_type(): void
    {
        $this->actingAs($this->student)->get(route('letterheads.create'))->assertOk()->assertDontSee('Letter templates');

        $general = $this->uploadAsAdmin('letterhead_general', 'Template letterhead MPP', $this->fakeDocx('TEMPLATE LETTERHEAD MPP.docx'));
        $sponsor = $this->uploadAsAdmin('letterhead_sponsorship', 'Template surat penajaan', $this->fakeDocx('TEMPLATE SURAT PENAJAAN.docx'));

        $this->actingAs($this->student)->get(route('letterheads.create'))->assertOk()
            ->assertSee('Letter templates')->assertSee('Change only the parts highlighted in yellow')
            ->assertSee('General official letter')->assertSee('Sponsorship request')
            ->assertSee(route('documents.download', $general))->assertSee(route('documents.download', $sponsor));

        $this->actingAs($this->admin)->get(route('admin.letterheads.index'))->assertOk()->assertSee('Template surat penajaan');
    }

    public function test_template_files_are_never_removed_as_orphans(): void
    {
        $doc = $this->uploadAsAdmin();
        $this->actingAs($this->admin)->post(route('admin.documents.replace', $doc), ['replacement' => $this->fakeDocx('v2.docx')]);
        $disk = Storage::disk('local');
        $stray = 'template_document/2020/01/stray.docx';
        $disk->put($stray, 'x');
        foreach ($disk->allFiles('template_document') as $path) {
            touch($disk->path($path), now()->subDays(30)->getTimestamp());
        }

        $this->artisan('portal:prune-temporary')->assertSuccessful();

        $disk->assertExists($doc->storage_path);
        $disk->assertExists(TemplateDocument::where('previous_id', $doc->document_id)->value('storage_path'));
        $disk->assertMissing($stray);
    }
}
