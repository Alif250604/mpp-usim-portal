<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: announcements */
return new class extends Migration
{
    private const CHECKS = [
        'ck_announcements_publication' => "status <> 'published' OR published_at IS NOT NULL",
        'ck_announcements_expiry' => 'expires_at IS NULL OR published_at IS NULL OR expires_at > published_at',
    ];

    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id('announcement_id');
            $table->unsignedBigInteger('published_by')->comment('Author, including while draft');
            $table->string('title', 255);
            $table->text('content');
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['status', 'published_at'], 'ix_announcements_feed');
            $table->index(['published_by', 'created_at'], 'ix_announcements_author');
            $table->foreign('published_by', 'fk_announcements_author')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('announcements', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000300_create_announcements_table', 'announcements');
        Schema::dropIfExists('announcements');
    }
};
