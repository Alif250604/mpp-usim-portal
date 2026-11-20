<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Event proposal phases (decided by the researcher, 20 Nov 2026).
 *
 * The MPP groups proposals into phases (Phase 1, Phase 2, Phase 3, and more when needed) and prints
 * a report per phase. proposal_phases is a small lookup table; Phase 1-3 are created here because the
 * MPP asked for them, and administrators add further phases in the portal. proposals.phase_id is
 * NULL until an administrator places the proposal in a phase, so existing proposals are not guessed.
 * Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposal_phases', function (Blueprint $table) {
            $table->id('phase_id');
            $table->string('name', 100)->unique('uq_proposal_phases_name');
            $table->unsignedBigInteger('created_by')->nullable()->comment('NULL for the three phases created by this migration');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->foreign('created_by', 'fk_proposal_phases_creator')->references('user_id')->on('users')->restrictOnDelete();
        });

        DB::table('proposal_phases')->insert([['name' => 'Phase 1'], ['name' => 'Phase 2'], ['name' => 'Phase 3']]);

        Schema::table('proposals', function (Blueprint $table) {
            $table->unsignedBigInteger('phase_id')->nullable()->after('status')->comment('Set by an MPP administrator; NULL = not yet in a phase');
            $table->index('phase_id', 'ix_proposals_phase');
            $table->foreign('phase_id', 'fk_proposals_phase')->references('phase_id')->on('proposal_phases')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_20_000200_create_proposal_phases', RollbackPreflight::blockers([
            'are placed in a phase (the grouping would be lost)' => 'SELECT COUNT(*) FROM proposals WHERE phase_id IS NOT NULL',
            'were added by an administrator (the phase would be lost)' => 'SELECT COUNT(*) FROM proposal_phases WHERE created_by IS NOT NULL',
        ]));

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropForeign('fk_proposals_phase');
            $table->dropIndex('ix_proposals_phase');
            $table->dropColumn('phase_id');
        });
        Schema::dropIfExists('proposal_phases');
    }
};
