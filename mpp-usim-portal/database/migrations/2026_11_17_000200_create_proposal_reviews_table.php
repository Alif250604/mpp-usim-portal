<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: proposal_reviews (append-only decisions, one per submitted version) */
return new class extends Migration
{
    private const CHECKS = [
        'ck_reviews_version' => 'submission_version >= 1',
        'ck_reviews_comment' => "decision = 'approved' OR (comments IS NOT NULL AND CHAR_LENGTH(TRIM(comments)) > 0)",
    ];

    public function up(): void
    {
        Schema::create('proposal_reviews', function (Blueprint $table) {
            $table->id('review_id');
            $table->unsignedBigInteger('proposal_id');
            $table->unsignedBigInteger('reviewer_id');
            $table->unsignedInteger('submission_version');
            $table->enum('decision', ['approved', 'revision_requested', 'rejected']);
            $table->text('comments')->nullable();
            $table->json('submission_snapshot')->comment('Immutable reviewed fields and attachment IDs for this version');
            $table->dateTime('reviewed_at');
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['proposal_id', 'submission_version'], 'uq_review_per_version');
            $table->index(['reviewer_id', 'reviewed_at'], 'ix_reviews_reviewer');
            $table->foreign('proposal_id', 'fk_reviews_proposal')->references('proposal_id')->on('proposals')->restrictOnDelete();
            $table->foreign('reviewer_id', 'fk_reviews_reviewer')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('proposal_reviews', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000200_create_proposal_reviews_table', 'proposal_reviews');
        Schema::dropIfExists('proposal_reviews');
    }
};
