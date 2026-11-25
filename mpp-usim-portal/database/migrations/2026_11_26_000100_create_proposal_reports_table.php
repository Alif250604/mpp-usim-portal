<?php

use App\Support\Database\CheckConstraints;
use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Post-program report on an event proposal (decision 34, 26 Nov 2026).
 *
 * The organising student submits one report after an approved programme has taken place: a summary
 * of the programme and its outcomes, with the number of participants when known. The unique key on
 * proposal_id is the database guard against a second report from a double click or a retry.
 * A new table only: existing proposals are untouched and simply have no report yet.
 */
return new class extends Migration
{
    private const CHECKS = [
        'ck_proposal_reports_summary' => 'CHAR_LENGTH(TRIM(summary)) > 0',
        'ck_proposal_reports_outcomes' => 'CHAR_LENGTH(TRIM(outcomes)) > 0',
    ];

    public function up(): void
    {
        CheckConstraints::assertSupported();

        Schema::create('proposal_reports', function (Blueprint $table) {
            $table->id('report_id');
            $table->unsignedBigInteger('proposal_id')->unique('uq_proposal_reports_proposal')->comment('One report per proposal');
            $table->unsignedBigInteger('submitted_by')->comment('The organising student who submitted it');
            $table->text('summary')->comment('What took place');
            $table->text('outcomes')->comment('Results and outcomes of the programme');
            $table->unsignedInteger('participants')->nullable()->comment('Number of participants, when known');
            $table->dateTime('submitted_at');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('proposal_id', 'fk_proposal_reports_proposal')->references('proposal_id')->on('proposals')->restrictOnDelete();
            $table->foreign('submitted_by', 'fk_proposal_reports_submitter')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('proposal_reports', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        RollbackPreflight::refuseIfTablesHaveRows('2026_11_26_000100_create_proposal_reports_table', 'proposal_reports');

        Schema::dropIfExists('proposal_reports');
    }
};
