<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every proposal has a phase (decided by the researcher, 20 Nov 2026).
 *
 * "Not in a phase" is removed. Proposals that had no phase are moved to Phase 1 (the first phase
 * created, whatever it is called now), and proposals.phase_id becomes NOT NULL so a proposal can
 * never be left without one. Nothing else about those proposals changes: their last-updated time
 * is kept as it was. down() only makes the column nullable again; which proposals were moved is not
 * recorded, so the move itself cannot be undone. Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        $first = DB::table('proposal_phases')->orderBy('phase_id')->value('phase_id');
        if ($first === null) {
            throw new RuntimeException('There is no proposal phase to move proposals into.');
        }

        DB::table('proposals')->whereNull('phase_id')->update(['phase_id' => $first, 'updated_at' => DB::raw('updated_at')]);

        Schema::table('proposals', function (Blueprint $table) {
            $table->unsignedBigInteger('phase_id')->nullable(false)
                ->comment('Set when the proposal is first submitted; an administrator can move it to another phase')->change();
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->unsignedBigInteger('phase_id')->nullable()
                ->comment('Set by an MPP administrator; NULL = not yet in a phase')->change();
        });
    }
};
