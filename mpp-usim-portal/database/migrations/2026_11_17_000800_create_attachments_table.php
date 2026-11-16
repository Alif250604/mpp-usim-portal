<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * schema.mysql.sql: attachments. The (entity_type, entity_id) parent is
 * application-enforced (AttachmentService); it is not a physical FK.
 */
return new class extends Migration
{
    private const CHECKS = [
        'ck_attachment_file_size' => 'file_size > 0',
        'ck_attachment_version' => "(entity_type = 'proposal' AND submission_version IS NOT NULL AND submission_version >= 1)"
            ." OR (entity_type <> 'proposal' AND submission_version IS NULL)",
    ];

    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id('attachment_id');
            $table->unsignedBigInteger('uploaded_by');
            $table->enum('entity_type', ['proposal', 'e_aduan', 'letterhead_request']);
            $table->unsignedBigInteger('entity_id')->comment('Polymorphic parent ID; application-enforced relationship');
            $table->unsignedInteger('submission_version')->nullable()->comment('Required only for proposal attachments');
            $table->string('file_name', 255)->comment('Original display name, never used to form a storage path');
            $table->string('storage_path', 512);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('file_size')->comment('Bytes');
            $table->dateTime('uploaded_at');

            $table->unique('storage_path', 'uq_attachment_path');
            $table->index(['entity_type', 'entity_id', 'submission_version'], 'ix_attachment_parent');
            $table->index('uploaded_by', 'ix_attachment_uploader');
            $table->foreign('uploaded_by', 'fk_attachment_uploader')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('attachments', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000800_create_attachments_table', 'attachments');
        Schema::dropIfExists('attachments');
    }
};
