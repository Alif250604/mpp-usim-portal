<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: proposals */
return new class extends Migration
{
    private const CHECKS = [
        'ck_proposals_budget' => 'budget >= 0',
        'ck_proposals_version' => 'submission_version >= 1',
        'ck_proposals_submission_times' => 'last_submitted_at >= submitted_at',
    ];

    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id('proposal_id');
            $table->unsignedBigInteger('user_id');
            $table->string('title', 255);
            $table->text('description');
            $table->string('category', 100);
            $table->decimal('budget', 12, 2)->default(0.00);
            $table->date('event_date');
            $table->string('venue', 255);
            $table->enum('status', ['pending', 'under_review', 'revision_requested', 'approved', 'rejected'])->default('pending');
            $table->unsignedInteger('submission_version')->default(1);
            $table->dateTime('submitted_at')->comment('First submission time; never overwritten on resubmission');
            $table->dateTime('last_submitted_at')->comment('Time of the current submission version');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['user_id', 'created_at'], 'ix_proposals_owner');
            $table->index(['status', 'last_submitted_at'], 'ix_proposals_queue');
            $table->foreign('user_id', 'fk_proposals_user')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('proposals', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000100_create_proposals_table', 'proposals');
        Schema::dropIfExists('proposals');
    }
};
