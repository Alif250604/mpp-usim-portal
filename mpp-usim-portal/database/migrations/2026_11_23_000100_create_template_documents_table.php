<?php

use App\Support\Database\CheckConstraints;
use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official MPP/JkPA documents that students download in Word format (decision 29, 23 Nov 2026):
 * the proposal forms (MPP01-03), the proposal formats and guides (Kertas Kerja, Laporan Program,
 * Harga Siling, Takwim) and the two letterhead templates (general and sponsorship).
 *
 * MPP administrators upload, replace and hide documents in the portal. A replaced document is
 * never deleted: its row stays as status 'replaced' and the new row points back to it through
 * previous_id, so earlier versions remain on record. Files live in private storage like every
 * other upload. Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    private const CHECKS = [
        'ck_template_documents_size' => 'file_size > 0',
        'ck_template_documents_title' => "CHAR_LENGTH(TRIM(title)) > 0",
    ];

    public function up(): void
    {
        CheckConstraints::assertSupported();

        Schema::create('template_documents', function (Blueprint $table) {
            $table->id('document_id');
            $table->enum('category', ['proposal_form', 'proposal_guide', 'letterhead_general', 'letterhead_sponsorship'])
                ->comment('Where the document is offered: proposal pages or the letterhead request form');
            $table->string('title', 150)->comment('Name shown to students, e.g. "MPP01 Permohonan mengadakan program"');
            $table->string('file_name', 255)->comment('Download file name');
            $table->string('storage_path', 512)->unique('uq_template_documents_path')->comment('Private-disk path, server generated');
            $table->string('mime_type', 100);
            $table->unsignedInteger('file_size');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->enum('status', ['active', 'hidden', 'replaced'])->default('active')
                ->comment('active = offered; hidden = withdrawn by an administrator; replaced = an earlier version');
            $table->unsignedBigInteger('previous_id')->nullable()->comment('The version this one replaced');
            $table->unsignedBigInteger('uploaded_by');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['category', 'status', 'sort_order'], 'ix_template_documents_listing');
            $table->foreign('uploaded_by', 'fk_template_documents_uploader')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('previous_id', 'fk_template_documents_previous')->references('document_id')->on('template_documents')->restrictOnDelete();
        });

        CheckConstraints::addAll('template_documents', self::CHECKS);
    }

    public function down(): void
    {
        RollbackPreflight::refuseIfTablesHaveRows('2026_11_23_000100_create_template_documents_table', 'template_documents');

        Schema::dropIfExists('template_documents');
    }
};
