<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: letterhead_requests */
return new class extends Migration
{
    private const CHECKS = [
        'ck_letterhead_issuance' => "(status = 'issued' AND issued_by IS NOT NULL AND issued_at IS NOT NULL AND file_path IS NOT NULL AND CHAR_LENGTH(TRIM(file_path)) > 0)"
            ." OR (status <> 'issued' AND issued_by IS NULL AND issued_at IS NULL AND file_path IS NULL)",
    ];

    public function up(): void
    {
        Schema::create('letterhead_requests', function (Blueprint $table) {
            $table->id('request_id');
            $table->unsignedBigInteger('user_id');
            $table->text('purpose')->comment('Includes purpose and recipient as in proposal');
            $table->string('template_type', 100);
            $table->date('date_needed')->nullable();
            $table->enum('status', ['pending', 'issued', 'rejected'])->default('pending');
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->string('file_path', 512)->nullable()->comment('Canonical private path of the issued PDF; not a public URL');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['user_id', 'created_at'], 'ix_letterhead_owner');
            $table->index(['status', 'created_at'], 'ix_letterhead_queue');
            $table->index('issued_by', 'ix_letterhead_issuer');
            $table->foreign('user_id', 'fk_letterhead_user')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('issued_by', 'fk_letterhead_issuer')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('letterhead_requests', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000500_create_letterhead_requests_table', 'letterhead_requests');
        Schema::dropIfExists('letterhead_requests');
    }
};
