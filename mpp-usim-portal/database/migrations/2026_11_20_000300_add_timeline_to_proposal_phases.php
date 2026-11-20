<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proposal phases become submission windows (decided by the researcher, 20 Nov 2026).
 *
 * A phase has an opening date and a closing date (Malaysia time: it opens at the start of
 * starts_on and closes at the end of ends_on) and opens and closes by itself on those dates.
 * `mode` lets the MPP override that at will: 'auto' follows the dates, 'open' is open now,
 * 'closed' is closed now. The dates are NULL for the Phase 1-3 rows created earlier, which stay
 * closed until an administrator edits them. Nothing is guessed for existing rows.
 * Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_phases', function (Blueprint $table) {
            $table->date('starts_on')->nullable()->after('name')->comment('First day of the submission window (Malaysia time)');
            $table->date('ends_on')->nullable()->after('starts_on')->comment('Last day of the submission window, open until 11:59 PM');
            $table->enum('mode', ['auto', 'open', 'closed'])->default('auto')->after('ends_on')
                ->comment('auto follows the dates; open/closed are set by an MPP administrator');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_20_000300_add_timeline_to_proposal_phases', RollbackPreflight::blockers([
            'have a submission window or were opened or closed by hand (the settings would be lost)' => "SELECT COUNT(*) FROM proposal_phases WHERE starts_on IS NOT NULL OR ends_on IS NOT NULL OR mode <> 'auto'",
        ]));

        Schema::table('proposal_phases', function (Blueprint $table) {
            $table->dropColumn(['starts_on', 'ends_on', 'mode']);
        });
    }
};
